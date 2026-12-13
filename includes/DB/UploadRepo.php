<?php
/**
 * 上传会话表读写。
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

namespace AuroraStar\FileManager\DB;

if (!defined('ABSPATH')) {
    exit;
}

final class UploadRepo
{
    /**
     * @param array<string, mixed> $data 会话数据。
     */
    public static function create(array $data): bool
    {
        global $wpdb;

        return (bool) $wpdb->insert(Schema::table('uploads'), $data);
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function find(string $key, int $user_id): ?array
    {
        global $wpdb;

        $table = Schema::table('uploads');
        $row   = $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM {$table} WHERE upload_key = %s AND user_id = %d", $key, $user_id),
            ARRAY_A
        );

        return is_array($row) ? $row : null;
    }

    /**
     * @param int[] $received 已接收分片。
     */
    public static function update_received(string $key, array $received): void
    {
        global $wpdb;

        $wpdb->update(
            Schema::table('uploads'),
            ['received' => wp_json_encode(array_values(array_unique($received)))],
            ['upload_key' => $key]
        );
    }

    public static function delete(string $key): void
    {
        global $wpdb;

        $wpdb->delete(Schema::table('uploads'), ['upload_key' => $key]);
    }

    public static function count_open(int $user_id): int
    {
        global $wpdb;

        $table = Schema::table('uploads');

        return (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$table} WHERE user_id = %d AND status = 'open' AND expires_at > %s",
                $user_id,
                gmdate('Y-m-d H:i:s')
            )
        );
    }

    public static function cleanup_expired(): void
    {
        global $wpdb;

        $table = Schema::table('uploads');
        $wpdb->query(
            $wpdb->prepare("DELETE FROM {$table} WHERE expires_at < %s", gmdate('Y-m-d H:i:s'))
        );
    }
}
