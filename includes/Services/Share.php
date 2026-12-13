<?php
/**
 * 分享链接：创建、解析、撤回。
 *
 * 库中只存 token 的哈希；链接在创建时返回一次。
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

namespace AuroraStar\FileManager\Services;

use AuroraStar\FileManager\DB\FilesRepo;
use AuroraStar\FileManager\DB\Schema;

if (!defined('ABSPATH')) {
    exit;
}

final class Share
{
    /**
     * @return array{id:int,token:string,url:string,expires_at:string,max_downloads:int}|\WP_Error
     */
    public static function create(int $file_id, int $days = 7, int $max_downloads = 0)
    {
        $file = FilesRepo::find($file_id);

        if ($file === null) {
            return new \WP_Error('asfm_not_found', '文件不存在。', ['status' => 404]);
        }

        $token = bin2hex(random_bytes(24));
        $now   = gmdate('Y-m-d H:i:s');
        $exp   = $days > 0 ? gmdate('Y-m-d H:i:s', time() + $days * DAY_IN_SECONDS) : '';

        global $wpdb;

        $ok = $wpdb->insert(
            Schema::table('shares'),
            [
                'token_hash'     => hash('sha256', $token),
                'file_id'        => $file_id,
                'owner_id'       => get_current_user_id(),
                'password_hash'  => '',
                'expires_at'     => $exp !== '' ? $exp : null,
                'max_downloads'  => max(0, $max_downloads),
                'download_count' => 0,
                'created_at'     => $now,
            ]
        );

        if (!$ok) {
            return new \WP_Error('asfm_storage_error', '分享创建失败。', ['status' => 500]);
        }

        $id = (int) $wpdb->insert_id;

        return [
            'id'            => $id,
            'token'         => $token,
            'url'           => self::url($token),
            'expires_at'    => $exp,
            'max_downloads' => max(0, $max_downloads),
        ];
    }

    public static function url(string $token): string
    {
        return admin_url('admin-post.php?action=asfm_share_download&token=' . rawurlencode($token));
    }

    /**
     * @return array{share:array<string,mixed>,file:array<string,mixed>}|\WP_Error
     */
    public static function resolve(string $token)
    {
        global $wpdb;

        if ($token === '' || strlen($token) < 32) {
            return new \WP_Error('asfm_share_invalid', '分享链接无效。', ['status' => 404]);
        }

        $table = Schema::table('shares');
        $row   = $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM {$table} WHERE token_hash = %s", hash('sha256', $token)),
            ARRAY_A
        );

        if (!is_array($row)) {
            return new \WP_Error('asfm_share_invalid', '分享链接无效。', ['status' => 404]);
        }

        if (!empty($row['revoked_at'])) {
            return new \WP_Error('asfm_share_revoked', '分享已撤回。', ['status' => 410]);
        }

        if (!empty($row['expires_at']) && strtotime((string) $row['expires_at']) < time()) {
            return new \WP_Error('asfm_share_expired', '分享已过期。', ['status' => 410]);
        }

        $max = (int) ($row['max_downloads'] ?? 0);

        if ($max > 0 && (int) $row['download_count'] >= $max) {
            return new \WP_Error('asfm_share_limit', '分享下载次数已用完。', ['status' => 410]);
        }

        $file = FilesRepo::find((int) $row['file_id']);

        if ($file === null) {
            return new \WP_Error('asfm_not_found', '文件已不存在。', ['status' => 404]);
        }

        return ['share' => $row, 'file' => $file];
    }

    public static function touch(int $share_id): void
    {
        global $wpdb;

        $table = Schema::table('shares');

        $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$table} SET download_count = download_count + 1, last_access_at = %s WHERE id = %d",
                gmdate('Y-m-d H:i:s'),
                $share_id
            )
        );
    }

    public static function revoke(int $share_id): bool
    {
        global $wpdb;

        return (bool) $wpdb->update(
            Schema::table('shares'),
            ['revoked_at' => gmdate('Y-m-d H:i:s')],
            ['id' => $share_id]
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function list_all(int $limit = 100): array
    {
        global $wpdb;

        $shares = Schema::table('shares');
        $files  = Schema::table('files');

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT s.*, f.original_name FROM {$shares} s
                 LEFT JOIN {$files} f ON f.id = s.file_id
                 ORDER BY s.id DESC LIMIT %d",
                max(1, $limit)
            ),
            ARRAY_A
        );

        return is_array($rows) ? $rows : [];
    }
}
