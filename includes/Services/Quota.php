<?php
/**
 * 配额：按用户 + 根空间统计已用容量与文件数。
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

namespace AuroraStar\FileManager\Services;

use AuroraStar\FileManager\Capabilities;
use AuroraStar\FileManager\DB\Schema;
use AuroraStar\FileManager\Settings;

if (!defined('ABSPATH')) {
    exit;
}

final class Quota
{
    /**
     * @return array{bytes:int,count:int}
     */
    public static function used(string $root): array
    {
        global $wpdb;

        $table = Schema::table('quota');
        $user  = get_current_user_id();

        $row = $wpdb->get_row(
            $wpdb->prepare("SELECT used_bytes, file_count FROM {$table} WHERE user_id = %d AND root = %s", $user, $root),
            ARRAY_A
        );

        if (is_array($row)) {
            return ['bytes' => (int) $row['used_bytes'], 'count' => (int) $row['file_count']];
        }

        $files = Schema::table('files');
        $agg   = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT COALESCE(SUM(size),0) AS bytes, COUNT(*) AS count FROM {$files}
                 WHERE owner_id = %d AND root = %s AND is_dir = 0 AND deleted_at IS NULL",
                $user,
                $root
            ),
            ARRAY_A
        );

        return [
            'bytes' => (int) ($agg['bytes'] ?? 0),
            'count' => (int) ($agg['count'] ?? 0),
        ];
    }

    /**
     * 上传前检查，返回 null 表示通过。
     */
    public static function check(string $root, int $size, bool $installer = false): ?\WP_Error
    {
        $all = Settings::all();

        if ($size <= 0) {
            return new \WP_Error('asfm_empty_file', '文件为空。', ['status' => 422]);
        }

        $single_mb = $installer ? (int) $all['installer_max_mb'] : (int) $all['max_file_size_mb'];

        if ($single_mb > 0 && $size > $single_mb * MB_IN_BYTES) {
            return new \WP_Error('asfm_too_large', '超出单文件上限。', ['status' => 413]);
        }

        $used     = self::used($root);
        $quota_mb = (int) $all['quota_mb'];

        if ($quota_mb > 0 && ($used['bytes'] + $size) > $quota_mb * MB_IN_BYTES) {
            return new \WP_Error('asfm_quota_exceeded', '超出用户容量配额。', ['status' => 413]);
        }

        $quota_files = (int) $all['quota_files'];

        if ($quota_files > 0 && ($used['count'] + 1) > $quota_files) {
            return new \WP_Error('asfm_quota_exceeded', '超出文件数配额。', ['status' => 413]);
        }

        return null;
    }

    /**
     * 成功落盘后累加配额。
     */
    public static function add(string $root, int $size): void
    {
        global $wpdb;

        $table = Schema::table('quota');
        $user  = get_current_user_id();
        $now   = gmdate('Y-m-d H:i:s');

        $wpdb->query(
            $wpdb->prepare(
                "INSERT INTO {$table} (user_id, root, used_bytes, file_count, updated_at)
                 VALUES (%d, %s, %d, 1, %s)
                 ON DUPLICATE KEY UPDATE used_bytes = used_bytes + VALUES(used_bytes),
                 file_count = file_count + 1, updated_at = VALUES(updated_at)",
                $user,
                $root,
                $size,
                $now
            )
        );
    }

    /**
     * 预留：删除文件时回退配额。
     */
    public static function subtract(string $root, int $size): void
    {
        global $wpdb;

        $table = Schema::table('quota');
        $user  = get_current_user_id();

        $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$table} SET used_bytes = GREATEST(used_bytes - %d, 0),
                 file_count = GREATEST(file_count - 1, 0) WHERE user_id = %d AND root = %s",
                $size,
                $user,
                $root
            )
        );
    }

    /**
     * 当前用户能否上传（综合插件开关、只读模式与能力）。
     */
    public static function can_upload(): bool
    {
        $all = Settings::all();

        if (empty($all['enabled']) || !empty($all['read_only'])) {
            return false;
        }

        return current_user_can(Capabilities::UPLOAD);
    }

    /**
     * 以索引表为准重算配额（文件操作后调用）。
     */
    public static function resync(string $root): void
    {
        global $wpdb;

        $files = Schema::table('files');
        $table = Schema::table('quota');
        $user  = get_current_user_id();

        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT COALESCE(SUM(size),0) AS bytes, COUNT(*) AS count FROM {$files}
                 WHERE owner_id = %d AND root = %s AND is_dir = 0 AND deleted_at IS NULL",
                $user,
                $root
            ),
            ARRAY_A
        );

        $bytes = (int) ($row['bytes'] ?? 0);
        $count = (int) ($row['count'] ?? 0);
        $now   = gmdate('Y-m-d H:i:s');

        $wpdb->query(
            $wpdb->prepare(
                "INSERT INTO {$table} (user_id, root, used_bytes, file_count, updated_at)
                 VALUES (%d, %s, %d, %d, %s)
                 ON DUPLICATE KEY UPDATE used_bytes = VALUES(used_bytes),
                 file_count = VALUES(file_count), updated_at = VALUES(updated_at)",
                $user,
                $root,
                $bytes,
                $count,
                $now
            )
        );
    }
}
