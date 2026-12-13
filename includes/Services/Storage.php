<?php
/**
 * 存储层：目录读取与写入。
 *
 * 读操作供文件浏览使用；写操作（临时目录、原子落盘、唯一命名）供上传使用。
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

namespace AuroraStar\FileManager\Services;

if (!defined('ABSPATH')) {
    exit;
}

final class Storage
{
    /** 根目录下需要隐藏的系统文件/目录 */
    private const SYSTEM_NAMES = ['.htaccess', 'index.php', '.trash', '.tmp', '.cache'];

    /**
     * 列出目录内容（不含系统文件与隐藏文件）。
     *
     * @return array<int, array<string, mixed>>
     */
    public static function list_dir(string $abs, string $virtual): array
    {
        $handle = @opendir($abs); // phpcs:ignore WordPress.PHP.NoSilencedErrors

        if ($handle === false) {
            return [];
        }

        $entries = [];

        while (($name = readdir($handle)) !== false) {
            if ($name === '.' || $name === '..' || self::is_system($name)) {
                continue;
            }

            $path = rtrim($abs, '/\\') . '/' . $name;

            if (is_link($path)) {
                continue;
            }

            $entry = self::describe($path, $name, rtrim($virtual, '/') . '/' . $name);

            if ($entry !== null) {
                $entries[] = $entry;
            }
        }

        closedir($handle);

        return $entries;
    }

    /**
     * 单个文件/目录的元数据。
     *
     * @return array<string, mixed>|null
     */
    public static function describe(string $abs, string $name, string $virtual): ?array
    {
        if (!file_exists($abs)) {
            return null;
        }

        $is_dir = is_dir($abs);
        $size   = $is_dir ? 0 : (int) filesize($abs);
        $mtime  = (int) filemtime($abs);
        $ext    = $is_dir ? '' : strtolower((string) pathinfo($name, PATHINFO_EXTENSION));

        return [
            'name'         => $name,
            'path'         => $virtual,
            'type'         => $is_dir ? 'dir' : 'file',
            'size'         => $size,
            'size_human'   => $is_dir ? '—' : self::format_bytes($size),
            'mtime'        => $mtime,
            'mtime_human'  => $mtime > 0 ? gmdate('Y-m-d H:i', $mtime + (int) (get_option('gmt_offset', 0) * HOUR_IN_SECONDS)) : '',
            'ext'          => $ext,
            'mime'         => $is_dir ? '' : self::mime_for_name($name),
            'is_image'     => $is_dir ? false : in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'bmp', 'ico', 'svg'], true),
        ];
    }

    /**
     * 是否存在子目录（用于目录树的展开箭头）。
     */
    public static function has_children(string $abs): bool
    {
        $handle = @opendir($abs); // phpcs:ignore WordPress.PHP.NoSilencedErrors

        if ($handle === false) {
            return false;
        }

        while (($name = readdir($handle)) !== false) {
            if ($name === '.' || $name === '..' || self::is_system($name)) {
                continue;
            }

            if (is_dir(rtrim($abs, '/\\') . '/' . $name) && !is_link(rtrim($abs, '/\\') . '/' . $name)) {
                closedir($handle);

                return true;
            }
        }

        closedir($handle);

        return false;
    }

    public static function is_system(string $name): bool
    {
        if (in_array($name, self::SYSTEM_NAMES, true)) {
            return true;
        }

        return str_starts_with($name, '.');
    }

    public static function format_bytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes . ' B';
        }

        $units = ['KB', 'MB', 'GB', 'TB'];
        $value = $bytes / 1024;
        $unit  = 0;

        while ($value >= 1024 && $unit < count($units) - 1) {
            $value /= 1024;
            $unit++;
        }

        return number_format($value, 1) . ' ' . $units[$unit];
    }

    /**
     * 扩展名 → MIME 的保守映射。
     *
     * 精确 MIME 由上传时的 finfo 校验负责，列表页只需要一个展示值。
     */
    public static function mime_for_name(string $name): string
    {
        $ext = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));

        $map = [
            'jpg'  => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png'  => 'image/png',
            'gif'  => 'image/gif',
            'webp' => 'image/webp',
            'avif' => 'image/avif',
            'svg'  => 'image/svg+xml',
            'pdf'  => 'application/pdf',
            'zip'  => 'application/zip',
            'rar'  => 'application/vnd.rar',
            '7z'   => 'application/x-7z-compressed',
            'gz'   => 'application/gzip',
            'mp4'  => 'video/mp4',
            'webm' => 'video/webm',
            'mp3'  => 'audio/mpeg',
            'wav'  => 'audio/wav',
            'ogg'  => 'audio/ogg',
            'txt'  => 'text/plain',
            'md'   => 'text/markdown',
            'csv'  => 'text/csv',
            'json' => 'application/json',
            'xml'  => 'application/xml',
            'html' => 'text/html',
            'css'  => 'text/css',
            'js'   => 'text/javascript',
            'exe'  => 'application/vnd.microsoft.portable-executable',
            'msi'  => 'application/x-msi',
            'dmg'  => 'application/x-apple-diskimage',
            'apk'  => 'application/vnd.android.package-archive',
        ];

        return $map[$ext] ?? 'application/octet-stream';
    }

    // ------------------------------------------------------------------
    // 写入
    // ------------------------------------------------------------------

    public static function temp_root(): string
    {
        return \AuroraStar\FileManager\Settings::storage_path() . '/.tmp';
    }

    public static function session_dir(string $upload_key): string
    {
        return self::temp_root() . '/' . $upload_key;
    }

    public static function ensure_dir(string $dir): bool
    {
        if (is_dir($dir)) {
            return true;
        }

        return wp_mkdir_p($dir) && is_dir($dir);
    }

    public static function random_name(string $ext): string
    {
        $name = bin2hex(random_bytes(16));

        return $ext !== '' ? $name . '.' . $ext : $name;
    }

    /**
     * 生成不冲突的展示用相对路径（/dir/name.ext）。
     */
    public static function unique_rel_path(string $root, string $dir, string $name): string
    {
        $dir      = rtrim($dir, '/');
        $info     = pathinfo($name);
        $base     = (string) ($info['filename'] ?? 'file');
        $ext      = isset($info['extension']) && $info['extension'] !== '' ? '.' . $info['extension'] : '';
        $candidate = $dir . '/' . $name;
        $counter   = 1;

        while (self::path_taken($root, $candidate)) {
            $candidate = $dir . '/' . $base . ' (' . $counter . ')' . $ext;
            $counter++;

            if ($counter > 1000) {
                $candidate = $dir . '/' . $base . '-' . bin2hex(random_bytes(4)) . $ext;
                break;
            }
        }

        return $candidate;
    }

    private static function path_taken(string $root, string $rel_path): bool
    {
        global $wpdb;

        if (file_exists(\AuroraStar\FileManager\Settings::storage_path() . '/' . $root . $rel_path)) {
            return true;
        }

        $table = \AuroraStar\FileManager\DB\Schema::table('files');
        $hash  = \AuroraStar\FileManager\DB\FilesRepo::path_hash($root, $rel_path);

        return (bool) $wpdb->get_var(
            $wpdb->prepare("SELECT id FROM {$table} WHERE path_hash = %s LIMIT 1", $hash)
        );
    }

    /**
     * 由根空间、展示路径与随机落盘名得到绝对路径。
     */
    public static function absolute_for(string $root, string $rel_path, string $stored_name): string|\WP_Error
    {
        $base = PathGuard::root_base($root);

        if (is_wp_error($base)) {
            return $base;
        }

        return rtrim((string) $base, '/\\') . rtrim(dirname($rel_path), '/') . '/' . $stored_name;
    }

    /**
     * 原子落盘：先写同目录临时文件，再 rename。
     */
    public static function move_into_place(string $source, string $destination): bool
    {
        $dir = dirname($destination);

        if (!self::ensure_dir($dir)) {
            return false;
        }

        if (@rename($source, $destination)) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
            return true;
        }

        if (@copy($source, $destination)) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
            @unlink($source); // phpcs:ignore WordPress.PHP.NoSilencedErrors

            return true;
        }

        return false;
    }

    public static function delete_tree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = rtrim($dir, '/\\') . '/' . $item;

            if (is_dir($path) && !is_link($path)) {
                self::delete_tree($path);
            } else {
                @unlink($path); // phpcs:ignore WordPress.PHP.NoSilencedErrors
            }
        }

        @rmdir($dir); // phpcs:ignore WordPress.PHP.NoSilencedErrors
    }

    /**
     * 递归复制目录。
     */
    public static function copy_tree(string $source, string $destination, int $depth = 0): bool
    {
        if ($depth > 10 || !is_dir($source)) {
            return false;
        }

        if (!self::ensure_dir($destination)) {
            return false;
        }

        $ok = true;

        foreach (scandir($source) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $from = rtrim($source, '/\\') . '/' . $item;
            $to   = rtrim($destination, '/\\') . '/' . $item;

            if (is_link($from)) {
                continue;
            }

            if (is_dir($from)) {
                $ok = $ok && self::copy_tree($from, $to, $depth + 1);
            } else {
                $ok = $ok && @copy($from, $to); // phpcs:ignore WordPress.PHP.NoSilencedErrors
            }
        }

        return $ok;
    }

    /**
     * 绝对路径转虚拟路径（委托 PathGuard）。
     */
    public static function relative(string $root, string $abs): string|\WP_Error
    {
        return PathGuard::relative($root, $abs);
    }
}
