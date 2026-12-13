<?php
/**
 * 路径沙箱。
 *
 * 所有来自请求的路径都必须经过这里：规范化 → 拼根目录 → 逐段检查符号链接
 * → realpath 前缀校验。任何一步失败都返回 WP_Error，调用方不得自行拼接路径。
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

namespace AuroraStar\FileManager\Services;

use AuroraStar\FileManager\Capabilities;
use AuroraStar\FileManager\Settings;

if (!defined('ABSPATH')) {
    exit;
}

final class PathGuard
{
    public const ROOT_SHARED   = 'shared';
    public const ROOT_PERSONAL = 'personal';

    public const MAX_PATH_LENGTH = 1024;

    /**
     * @return string[]
     */
    public static function roots(): array
    {
        return [self::ROOT_SHARED, self::ROOT_PERSONAL];
    }

    public static function is_root(string $root): bool
    {
        return in_array($root, self::roots(), true);
    }

    /**
     * 把请求里的虚拟路径规范化成以 / 开头的形式。
     *
     * 拒绝：空字节、控制字符、反斜杠、. 与 .. 段、超长路径。
     */
    public static function normalize(string $path): string|\WP_Error
    {
        $path = trim($path);

        if ($path === '') {
            return '/';
        }

        if (strlen($path) > self::MAX_PATH_LENGTH) {
            return self::error('asfm_invalid_path', '路径过长。');
        }

        if (str_contains($path, "\0") || preg_match('/[\x00-\x1F\x7F]/', $path) === 1) {
            return self::error('asfm_invalid_path', '路径包含非法字符。');
        }

        if (str_contains($path, '\\')) {
            return self::error('asfm_invalid_path', '路径不能包含反斜杠。');
        }

        $parts = [];

        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..') {
                return self::error('asfm_invalid_path', '路径不能包含上级目录。');
            }

            // 隐藏文件（.htaccess / .env / .trash 等）一律不可直接访问。
            if (str_starts_with($segment, '.')) {
                return self::error('asfm_invalid_path', '不允许访问隐藏文件。');
            }

            if (strlen($segment) > 255) {
                return self::error('asfm_invalid_path', '文件名过长。');
            }

            $parts[] = $segment;
        }

        $normalized = '/' . implode('/', $parts);

        if (strlen($normalized) > self::MAX_PATH_LENGTH) {
            return self::error('asfm_invalid_path', '路径过长。');
        }

        return $normalized;
    }

    /**
     * 根空间对应的绝对目录（会自动创建）。
     */
    public static function root_base(string $root): string|\WP_Error
    {
        if (!self::is_root($root)) {
            return self::error('asfm_invalid_root', '未知的存储空间。');
        }

        $base = Settings::storage_path();

        if ($root === self::ROOT_SHARED) {
            $base .= '/shared';
        } else {
            $user_id = get_current_user_id();

            if ($user_id <= 0) {
                return self::error('asfm_no_user', '个人空间需要登录。');
            }

            $base .= '/users/' . $user_id;
        }

        if (!is_dir($base) && !wp_mkdir_p($base)) {
            return self::error('asfm_storage_error', '无法创建存储目录。');
        }

        $real = realpath($base);

        if ($real === false) {
            return self::error('asfm_storage_error', '存储目录不可用。');
        }

        return $real;
    }

    /**
     * 把虚拟路径解析成绝对路径，并确保它仍在根目录内。
     */
    public static function resolve(string $root, string $path): string|\WP_Error
    {
        $normalized = self::normalize($path);

        if (is_wp_error($normalized)) {
            return $normalized;
        }

        $base = self::root_base($root);

        if (is_wp_error($base)) {
            return $base;
        }

        $segments = array_values(array_filter(explode('/', $normalized), static fn(string $s): bool => $s !== ''));

        // 逐段检查符号链接，避免中间目录指向沙箱外。
        $cursor = $base;

        foreach ($segments as $segment) {
            $cursor .= '/' . $segment;

            if (is_link($cursor)) {
                return self::error('asfm_invalid_path', '不允许访问符号链接。');
            }
        }

        $candidate = $base . $normalized;

        if (file_exists($candidate)) {
            $real = realpath($candidate);

            if ($real === false || !self::within($real, $base)) {
                return self::error('asfm_invalid_path', '路径越界。');
            }

            return $real;
        }

        // 目标不存在（上传 / 新建目录）：要求父目录存在且仍在沙箱内。
        $parent = realpath(dirname($candidate));

        if ($parent === false || !self::within($parent, $base)) {
            return self::error('asfm_invalid_path', '上级目录不存在或越界。');
        }

        return $candidate;
    }

    /**
     * 绝对路径转回虚拟路径（以 / 开头）。
     */
    public static function relative(string $root, string $abs): string|\WP_Error
    {
        $base = self::root_base($root);

        if (is_wp_error($base)) {
            return $base;
        }

        if (!self::within($abs, $base)) {
            return self::error('asfm_invalid_path', '路径不在沙箱内。');
        }

        $relative = substr($abs, strlen($base));

        if ($relative === false || $relative === '') {
            return '/';
        }

        return '/' . ltrim(str_replace('\\', '/', $relative), '/');
    }

    public static function within(string $path, string $base): bool
    {
        $path = rtrim(str_replace('\\', '/', $path), '/');
        $base = rtrim(str_replace('\\', '/', $base), '/');

        if (strcasecmp($path, $base) === 0) {
            return true;
        }

        if (DIRECTORY_SEPARATOR === '\\') {
            return str_starts_with(strtolower($path), strtolower($base) . '/');
        }

        return str_starts_with($path, $base . '/');
    }

    /**
     * 当前用户是否可以访问某个根空间。
     */
    public static function can_access_root(string $root): bool
    {
        if (!self::is_root($root)) {
            return false;
        }

        if ($root === self::ROOT_PERSONAL && get_current_user_id() <= 0) {
            return false;
        }

        return current_user_can(Capabilities::VIEW);
    }

    public static function error(string $code, string $message): \WP_Error
    {
        return new \WP_Error($code, $message, ['status' => 400]);
    }
}
