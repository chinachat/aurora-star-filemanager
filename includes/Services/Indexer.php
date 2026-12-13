<?php
/**
 * 索引器：把沙箱内的文件写入索引表。
 *
 * 用于"重建索引"与首次搜索；上传 / 重命名等增量写入在 M2–M3 补充。
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

namespace AuroraStar\FileManager\Services;

use AuroraStar\FileManager\DB\FilesRepo;

if (!defined('ABSPATH')) {
    exit;
}

final class Indexer
{
    public const MAX_FILES = 5000;
    public const MAX_DEPTH = 10;

    /**
     * 重建某个根空间的索引，返回写入条数。
     */
    public static function rebuild(string $root): int|\WP_Error
    {
        $base = PathGuard::root_base($root);

        if (is_wp_error($base)) {
            return $base;
        }

        FilesRepo::delete_root($root);

        $rows  = [];
        $count = 0;

        self::walk($root, $base, '', 0, $rows, $count);

        if ($rows !== []) {
            FilesRepo::upsert_many($rows);
        }

        return $count;
    }

    /**
     * @param array<int, array<string, mixed>> $rows 收集行。
     * @param int                              $count 已收集数量。
     */
    private static function walk(string $root, string $dir, string $relative, int $depth, array &$rows, int &$count): void
    {
        if ($depth > self::MAX_DEPTH || $count >= self::MAX_FILES) {
            return;
        }

        $handle = @opendir($dir); // phpcs:ignore WordPress.PHP.NoSilencedErrors

        if ($handle === false) {
            return;
        }

        $now = gmdate('Y-m-d H:i:s');

        while (($name = readdir($handle)) !== false) {
            if ($count >= self::MAX_FILES) {
                break;
            }

            if ($name === '.' || $name === '..' || Storage::is_system($name)) {
                continue;
            }

            $path = rtrim($dir, '/\\') . '/' . $name;

            if (is_link($path)) {
                continue;
            }

            $virtual = $relative . '/' . $name;

            if (is_dir($path)) {
                self::walk($root, $path, $virtual, $depth + 1, $rows, $count);
                continue;
            }

            $size = (int) @filesize($path); // phpcs:ignore WordPress.PHP.NoSilencedErrors
            $ext  = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));

            $rows[] = [
                'owner_id'      => get_current_user_id(),
                'root'          => $root,
                'rel_path'      => $virtual,
                'path_hash'     => FilesRepo::path_hash($root, $virtual),
                'stored_name'   => $name,
                'original_name' => $name,
                'ext'           => $ext,
                'mime'          => Storage::mime_for_name($name),
                'size'          => $size,
                'sha256'        => '',
                'is_dir'        => 0,
                'created_at'    => $now,
                'updated_at'    => $now,
            ];

            $count++;
        }

        closedir($handle);
    }
}
