<?php
/**
 * 文件索引读写。
 *
 * 物理文件始终是真相；此表用于搜索、统计与后续的分享 / 下载关联。
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

namespace AuroraStar\FileManager\DB;

if (!defined('ABSPATH')) {
    exit;
}

final class FilesRepo
{
    public static function path_hash(string $root, string $rel_path): string
    {
        return hash('sha256', $root . '|' . $rel_path);
    }

    /**
     * 批量写入 / 更新索引。
     *
     * @param array<int, array<string, mixed>> $rows 行数据。
     */
    public static function upsert_many(array $rows): int
    {
        global $wpdb;

        if ($rows === []) {
            return 0;
        }

        $table   = Schema::table('files');
        $columns = [
            'owner_id',
            'root',
            'rel_path',
            'path_hash',
            'stored_name',
            'original_name',
            'ext',
            'mime',
            'size',
            'sha256',
            'is_dir',
            'created_at',
            'updated_at',
        ];

        $written = 0;

        foreach (array_chunk($rows, 100) as $chunk) {
            $placeholders = [];
            $values       = [];

            foreach ($chunk as $row) {
                $placeholders[] = '(' . implode(',', array_fill(0, count($columns), '%s')) . ')';

                foreach ($columns as $column) {
                    $values[] = $row[$column] ?? '';
                }
            }

            $sql = 'INSERT INTO ' . $table . ' (' . implode(',', $columns) . ') VALUES '
                . implode(',', $placeholders)
                . ' ON DUPLICATE KEY UPDATE size=VALUES(size), mime=VALUES(mime),'
                . ' original_name=VALUES(original_name), ext=VALUES(ext), updated_at=VALUES(updated_at)';

            $prepared = $wpdb->prepare($sql, $values); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

            if ($prepared !== false && $wpdb->query($prepared) !== false) {
                $written += count($chunk);
            }
        }

        return $written;
    }

    /**
     * 按文件名搜索（依赖索引）。
     *
     * @return array<int, array<string, mixed>>
     */
    public static function search(string $root, string $query, int $limit = 50): array
    {
        global $wpdb;

        $table = Schema::table('files');
        $like  = '%' . $wpdb->esc_like($query) . '%';

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT rel_path, original_name, ext, mime, size, updated_at
                 FROM {$table}
                 WHERE root = %s AND deleted_at IS NULL AND original_name LIKE %s
                 ORDER BY updated_at DESC
                 LIMIT %d",
                $root,
                $like,
                max(1, $limit)
            ),
            ARRAY_A
        );

        return is_array($rows) ? $rows : [];
    }

    public static function count(string $root = ''): int
    {
        global $wpdb;

        $table = Schema::table('files');

        if ($root === '') {
            return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table} WHERE deleted_at IS NULL");
        }

        return (int) $wpdb->get_var(
            $wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE root = %s AND deleted_at IS NULL", $root)
        );
    }

    public static function delete_root(string $root): void
    {
        global $wpdb;

        $table = Schema::table('files');
        $wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE root = %s", $root));
    }

    /**
     * 按 ID 取文件。
     *
     * @return array<string, mixed>|null
     */
    public static function find(int $id): ?array
    {
        global $wpdb;

        $table = Schema::table('files');
        $row   = $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM {$table} WHERE id = %d AND deleted_at IS NULL", $id),
            ARRAY_A
        );

        return is_array($row) ? $row : null;
    }

    /**
     * 写入一条文件索引，返回自增 ID。
     *
     * @param array<string, mixed> $row 行数据。
     */
    public static function insert(array $row): int
    {
        global $wpdb;

        $ok = $wpdb->insert(Schema::table('files'), $row);

        return $ok ? (int) $wpdb->insert_id : 0;
    }

    public static function exists_path(string $root, string $rel_path): bool
    {
        global $wpdb;

        $table = Schema::table('files');
        $hash  = self::path_hash($root, $rel_path);

        return (bool) $wpdb->get_var(
            $wpdb->prepare("SELECT id FROM {$table} WHERE path_hash = %s LIMIT 1", $hash)
        );
    }

    /**
     * 按展示路径取文件。
     *
     * @return array<string, mixed>|null
     */
    public static function find_by_path(string $root, string $rel_path): ?array
    {
        global $wpdb;

        $table = Schema::table('files');
        $hash  = self::path_hash($root, $rel_path);
        $row   = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$table} WHERE path_hash = %s AND deleted_at IS NULL",
                $hash
            ),
            ARRAY_A
        );

        return is_array($row) ? $row : null;
    }
    /**
     * 最近的已索引文件（供文件选择器）。
     *
     * @return array<int, array<string, mixed>>
     */
    public static function list_recent(int $limit = 200): array
    {
        global $wpdb;

        $table = Schema::table('files');

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, original_name, rel_path, size FROM {$table}
                 WHERE is_dir = 0 AND deleted_at IS NULL ORDER BY id DESC LIMIT %d",
                max(1, $limit)
            ),
            ARRAY_A
        );

        return is_array($rows) ? $rows : [];
    }
}