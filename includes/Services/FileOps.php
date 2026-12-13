<?php
/**
 * 文件操作：新建目录、重命名、移动、复制、回收站。
 *
 * 物理文件是真相：每次操作后重建索引与配额，M3 先保证正确性，
 * 文件量大时再换成增量更新。
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

namespace AuroraStar\FileManager\Services;

use AuroraStar\FileManager\DB\FilesRepo;
use AuroraStar\FileManager\Settings;

if (!defined('ABSPATH')) {
    exit;
}

final class FileOps
{
    public const TRASH_DIR = '.trash';

    /**
     * 新建目录。
     */
    public static function mkdir(string $root, string $dir, string $name): array|\WP_Error
    {
        $name_error = self::validate_name($name);

        if (is_wp_error($name_error)) {
            return $name_error;
        }

        $dir_norm = PathGuard::normalize($dir);

        if (is_wp_error($dir_norm)) {
            return $dir_norm;
        }

        $dest = PathGuard::resolve($root, rtrim($dir_norm, '/') . '/' . $name);

        if (is_wp_error($dest)) {
            return $dest;
        }

        if (file_exists($dest)) {
            return new \WP_Error('asfm_conflict', '同名文件或目录已存在。', ['status' => 409]);
        }

        if (!wp_mkdir_p($dest)) {
            return new \WP_Error('asfm_storage_error', '目录创建失败。', ['status' => 500]);
        }

        self::after_change($root);

        Audit::log('folder_create', ['root' => $root, 'rel_path' => rtrim($dir_norm, '/') . '/' . $name]);

        return ['name' => $name, 'path' => rtrim($dir_norm, '/') . '/' . $name, 'type' => 'dir'];
    }

    /**
     * 重命名（同一目录内）。
     */
    public static function rename(string $root, string $path, string $new_name): array|\WP_Error
    {
        $name_error = self::validate_name($new_name);

        if (is_wp_error($name_error)) {
            return $name_error;
        }

        $normalized = PathGuard::normalize($path);

        if (is_wp_error($normalized) || $normalized === '/') {
            return new \WP_Error('asfm_invalid_path', '不能重命名根目录。', ['status' => 400]);
        }

        $abs = PathGuard::resolve($root, $normalized);

        if (is_wp_error($abs)) {
            return $abs;
        }

        if (!file_exists($abs)) {
            return new \WP_Error('asfm_not_found', '文件不存在。', ['status' => 404]);
        }

        if (is_file($abs)) {
            $guard = TypeGuard::precheck_name($new_name);

            if (is_wp_error($guard)) {
                return $guard;
            }

            $new_name = $guard;
        }

        $target = dirname($abs) . '/' . $new_name;

        if ($target === $abs) {
            return ['name' => $new_name, 'path' => $normalized];
        }

        if (file_exists($target)) {
            return new \WP_Error('asfm_conflict', '目标名称已存在。', ['status' => 409]);
        }

        if (!@rename($abs, $target)) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
            return new \WP_Error('asfm_storage_error', '重命名失败。', ['status' => 500]);
        }

        self::after_change($root);

        Audit::log('rename', ['root' => $root, 'rel_path' => $normalized]);

        return ['name' => $new_name, 'path' => rtrim(dirname($normalized), '/') . '/' . $new_name];
    }

    /**
     * 移动多个条目到目标目录。
     *
     * @param string[] $paths 虚拟路径。
     */
    public static function move(string $root, array $paths, string $dest_dir): array|\WP_Error
    {
        $dest_norm = PathGuard::normalize($dest_dir);

        if (is_wp_error($dest_norm)) {
            return $dest_norm;
        }

        $dest_abs = PathGuard::resolve($root, $dest_norm);

        if (is_wp_error($dest_abs)) {
            return $dest_abs;
        }

        if (!is_dir($dest_abs)) {
            return new \WP_Error('asfm_not_found', '目标目录不存在。', ['status' => 404]);
        }

        $moved = [];

        foreach ($paths as $path) {
            $normalized = PathGuard::normalize((string) $path);

            if (is_wp_error($normalized) || $normalized === '/') {
                continue;
            }

            $abs = PathGuard::resolve($root, $normalized);

            if (is_wp_error($abs) || !file_exists($abs)) {
                continue;
            }

            if (is_dir($abs) && (rtrim($dest_abs, '/') . '/') === rtrim($abs, '/') . '/') {
                continue;
            }

            if (PathGuard::within($dest_abs, $abs)) {
                continue; // 不能把目录移进自己内部
            }

            $target = rtrim($dest_abs, '/\\') . '/' . basename($abs);

            if (file_exists($target)) {
                $target = rtrim($dest_abs, '/\\') . '/' . self::unique_basename($target);
            }

            if (@rename($abs, $target)) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
                $moved[] = Storage::relative($root, $target);
            }
        }

        self::after_change($root);

        Audit::log('move', ['root' => $root, 'meta' => ['count' => count($moved), 'dest' => $dest_norm]]);

        return ['moved' => $moved, 'count' => count($moved)];
    }

    /**
     * 复制多个条目到目标目录（目录递归）。
     *
     * @param string[] $paths 虚拟路径。
     */
    public static function copy(string $root, array $paths, string $dest_dir): array|\WP_Error
    {
        $dest_norm = PathGuard::normalize($dest_dir);

        if (is_wp_error($dest_norm)) {
            return $dest_norm;
        }

        $dest_abs = PathGuard::resolve($root, $dest_norm);

        if (is_wp_error($dest_abs) || !is_dir($dest_abs)) {
            return new \WP_Error('asfm_not_found', '目标目录不存在。', ['status' => 404]);
        }

        $copied = [];

        foreach ($paths as $path) {
            $normalized = PathGuard::normalize((string) $path);

            if (is_wp_error($normalized) || $normalized === '/') {
                continue;
            }

            $abs = PathGuard::resolve($root, $normalized);

            if (is_wp_error($abs) || !file_exists($abs)) {
                continue;
            }

            if (PathGuard::within($dest_abs, $abs)) {
                continue;
            }

            $target = rtrim($dest_abs, '/\\') . '/' . basename($abs);

            if (file_exists($target)) {
                $target = rtrim($dest_abs, '/\\') . '/' . self::unique_basename($target);
            }

            if (is_dir($abs)) {
                if (Storage::copy_tree($abs, $target, 0)) {
                    $copied[] = Storage::relative($root, $target);
                }
            } elseif (@copy($abs, $target)) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
                $copied[] = Storage::relative($root, $target);
            }
        }

        self::after_change($root);

        Audit::log('copy', ['root' => $root, 'meta' => ['count' => count($copied), 'dest' => $dest_norm]]);

        return ['copied' => $copied, 'count' => count($copied)];
    }

    /**
     * 移入回收站。
     *
     * @param string[] $paths 虚拟路径。
     */
    public static function trash(string $root, array $paths): array|\WP_Error
    {
        $base = PathGuard::root_base($root);

        if (is_wp_error($base)) {
            return $base;
        }

        $trash_root = rtrim((string) $base, '/\\') . '/' . self::TRASH_DIR;

        if (!Storage::ensure_dir($trash_root)) {
            return new \WP_Error('asfm_storage_error', '回收站不可用。', ['status' => 500]);
        }

        $trashed = [];

        foreach ($paths as $path) {
            $normalized = PathGuard::normalize((string) $path);

            if (is_wp_error($normalized) || $normalized === '/') {
                continue;
            }

            $abs = PathGuard::resolve($root, $normalized);

            if (is_wp_error($abs) || !file_exists($abs)) {
                continue;
            }

            $id  = bin2hex(random_bytes(16));
            $dir = $trash_root . '/' . $id;

            if (!Storage::ensure_dir($dir)) {
                continue;
            }

            $manifest = [
                'id'            => $id,
                'original_path' => $normalized,
                'original_name' => basename($normalized),
                'type'          => is_dir($abs) ? 'dir' : 'file',
                'size'          => is_dir($abs) ? 0 : (int) filesize($abs),
                'deleted_at'    => gmdate('Y-m-d H:i:s'),
                'deleted_by'    => get_current_user_id(),
            ];

            file_put_contents($dir . '/manifest.json', (string) wp_json_encode($manifest));

            if (@rename($abs, $dir . '/' . basename($abs))) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
                $trashed[] = $id;
            } else {
                Storage::delete_tree($dir);
            }
        }

        self::after_change($root);

        Audit::log('trash', ['root' => $root, 'meta' => ['count' => count($trashed)]]);

        return ['trashed' => $trashed, 'count' => count($trashed)];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function list_trash(string $root): array
    {
        $base = PathGuard::root_base($root);

        if (is_wp_error($base)) {
            return [];
        }

        $trash_root = rtrim((string) $base, '/\\') . '/' . self::TRASH_DIR;
        $items      = [];

        if (!is_dir($trash_root)) {
            return [];
        }

        foreach (scandir($trash_root) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $manifest = $trash_root . '/' . $entry . '/manifest.json';

            if (!is_file($manifest)) {
                continue;
            }

            $data = json_decode((string) file_get_contents($manifest), true);

            if (!is_array($data)) {
                continue;
            }

            $items[] = [
                'id'            => (string) ($data['id'] ?? $entry),
                'name'          => (string) ($data['original_name'] ?? ''),
                'path'          => (string) ($data['original_path'] ?? ''),
                'type'          => (string) ($data['type'] ?? 'file'),
                'size'          => (int) ($data['size'] ?? 0),
                'deleted_at'    => (string) ($data['deleted_at'] ?? ''),
            ];
        }

        usort($items, static fn(array $a, array $b): int => strcmp($b['deleted_at'], $a['deleted_at']));

        return $items;
    }

    /**
     * 从回收站还原。
     */
    public static function restore(string $root, string $id): array|\WP_Error
    {
        $base = PathGuard::root_base($root);

        if (is_wp_error($base)) {
            return $base;
        }

        $id = preg_replace('/[^a-f0-9]/', '', strtolower($id)) ?? '';

        if ($id === '') {
            return new \WP_Error('asfm_invalid_request', '无效的回收站条目。', ['status' => 400]);
        }

        $dir      = rtrim((string) $base, '/\\') . '/' . self::TRASH_DIR . '/' . $id;
        $manifest = $dir . '/manifest.json';

        if (!is_file($manifest)) {
            return new \WP_Error('asfm_not_found', '回收站条目不存在。', ['status' => 404]);
        }

        $data = json_decode((string) file_get_contents($manifest), true);

        if (!is_array($data)) {
            return new \WP_Error('asfm_not_found', '回收站条目损坏。', ['status' => 404]);
        }

        $original = (string) ($data['original_path'] ?? '/');
        $name     = (string) ($data['original_name'] ?? basename($original));
        $source   = $dir . '/' . $name;

        if (!file_exists($source)) {
            return new \WP_Error('asfm_not_found', '回收站中的文件已丢失。', ['status' => 404]);
        }

        $dest_norm = PathGuard::normalize($original);

        if (is_wp_error($dest_norm)) {
            $dest_norm = '/' . $name;
        }

        $dest_abs = PathGuard::resolve($root, $dest_norm);

        if (is_wp_error($dest_abs)) {
            $dest_abs = PathGuard::resolve($root, '/' . $name);
        }

        if (is_wp_error($dest_abs)) {
            return $dest_abs;
        }

        if (file_exists($dest_abs)) {
            $dest_abs = dirname($dest_abs) . '/' . self::unique_basename($dest_abs);
        }

        if (!wp_mkdir_p(dirname($dest_abs))) {
            return new \WP_Error('asfm_storage_error', '无法创建还原目录。', ['status' => 500]);
        }

        if (!@rename($source, $dest_abs)) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
            return new \WP_Error('asfm_storage_error', '还原失败。', ['status' => 500]);
        }

        Storage::delete_tree($dir);
        self::after_change($root);

        Audit::log('restore', ['root' => $root, 'rel_path' => $original]);

        $rel = Storage::relative($root, $dest_abs);

        return ['id' => $id, 'path' => is_wp_error($rel) ? '/' : $rel];
    }

    /**
     * 彻底删除回收站条目。
     */
    public static function purge(string $root, string $id): bool|\WP_Error
    {
        $base = PathGuard::root_base($root);

        if (is_wp_error($base)) {
            return $base;
        }

        $id = preg_replace('/[^a-f0-9]/', '', strtolower($id)) ?? '';

        if ($id === '') {
            return new \WP_Error('asfm_invalid_request', '无效的回收站条目。', ['status' => 400]);
        }

        $dir = rtrim((string) $base, '/\\') . '/' . self::TRASH_DIR . '/' . $id;

        if (!is_dir($dir)) {
            return new \WP_Error('asfm_not_found', '回收站条目不存在。', ['status' => 404]);
        }

        Storage::delete_tree($dir);
        Quota::resync($root);

        Audit::log('purge', ['root' => $root, 'meta' => ['trash_id' => $id]]);

        return true;
    }

    public static function validate_name(string $name): bool|\WP_Error
    {
        $name = trim($name);

        if ($name === '' || $name === '.' || $name === '..') {
            return new \WP_Error('asfm_invalid_name', '名称不能为空。', ['status' => 400]);
        }

        if (str_contains($name, '/') || str_contains($name, '\\')) {
            return new \WP_Error('asfm_invalid_name', '名称不能包含斜杠。', ['status' => 400]);
        }

        if (preg_match('/[\x00-\x1F\x7F]/', $name) === 1) {
            return new \WP_Error('asfm_invalid_name', '名称包含非法字符。', ['status' => 400]);
        }

        if (str_starts_with($name, '.')) {
            return new \WP_Error('asfm_invalid_name', '名称不能以点开头。', ['status' => 400]);
        }

        if (strlen($name) > 200) {
            return new \WP_Error('asfm_invalid_name', '名称过长。', ['status' => 400]);
        }

        return true;
    }

    private static function unique_basename(string $abs): string
    {
        $info = pathinfo($abs);
        $base = (string) ($info['filename'] ?? 'file');
        $ext  = isset($info['extension']) && $info['extension'] !== '' ? '.' . $info['extension'] : '';
        $i    = 1;

        do {
            $candidate = $base . ' (' . $i . ')' . $ext;
            $i++;
        } while (file_exists(dirname($abs) . '/' . $candidate) && $i < 1000);

        return $candidate;
    }

    /**
     * 操作后重建索引并校准配额。失败不影响主流程。
     */
    private static function after_change(string $root): void
    {
        $result = Indexer::rebuild($root);

        if (!is_wp_error($result)) {
            Quota::resync($root);
        }
    }
}
