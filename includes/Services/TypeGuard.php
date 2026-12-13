<?php
/**
 * 上传类型校验（七步流水线）。
 *
 * 1 文件名清洗 → 2 扩展名 → 3 策略/硬禁/安装包 → 4 大小
 * → 5 finfo 真实 MIME → 6 wp_check_filetype_and_ext 交叉验证
 * → 7 图片 / PE 头 / SVG 处理。
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

namespace AuroraStar\FileManager\Services;

use AuroraStar\FileManager\Settings;

if (!defined('ABSPATH')) {
    exit;
}

final class TypeGuard
{
    public const INSTALLER_EXTS = ['exe', 'msi', 'msix', 'appx', 'dmg', 'pkg', 'deb', 'rpm', 'apk', 'ipa'];

    public const IMAGE_EXTS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'bmp', 'ico'];

    /**
     * 清理文件名：去掉路径、控制字符、首尾点与空格，限制长度。
     */
    public static function sanitize_filename(string $name): string
    {
        $name = str_replace(['\\', '/', "\0"], '', $name);
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '';
        $name = trim($name);
        $name = trim($name, '.');

        if ($name === '' || $name === '.' || $name === '..') {
            return 'file';
        }

        if (function_exists('mb_substr')) {
            if (mb_strlen($name) > 200) {
                $info = pathinfo($name);
                $ext  = isset($info['extension']) ? '.' . $info['extension'] : '';
                $base = mb_substr((string) $info['filename'], 0, 200 - mb_strlen($ext));
                $name = $base . $ext;
            }
        } elseif (strlen($name) > 200) {
            $name = substr($name, 0, 200);
        }

        return $name;
    }

    public static function extension(string $name): string
    {
        return strtolower((string) pathinfo($name, PATHINFO_EXTENSION));
    }

    public static function is_installer(string $ext): bool
    {
        return in_array(strtolower($ext), self::INSTALLER_EXTS, true);
    }

    public static function is_image(string $ext): bool
    {
        return in_array(strtolower($ext), self::IMAGE_EXTS, true);
    }

    /**
     * init 阶段只做"名字 + 大小"预检，避免把整个文件传完才拒绝。
     */
    public static function precheck_name(string $name): string|\WP_Error
    {
        $name = self::sanitize_filename($name);
        $ext  = self::extension($name);
        $all  = Settings::all();

        if ($ext !== '' && in_array($ext, self::split($all['blocked_ext']), true) && !self::is_installer($ext)) {
            return new \WP_Error('asfm_type_blocked', '该扩展名被禁止。', ['status' => 422]);
        }

        if ($ext === 'svg' && empty($all['allow_svg'])) {
            return new \WP_Error('asfm_type_blocked', 'SVG 默认禁止。', ['status' => 422]);
        }

        if (self::is_installer($ext) && empty($all['allow_installers'])) {
            return new \WP_Error('asfm_type_blocked', '安装包上传已关闭。', ['status' => 422]);
        }

        if (!self::is_installer($ext)) {
            if ($ext === '') {
                if (($all['allowed_ext_mode'] ?? 'whitelist') === 'whitelist') {
                    return new \WP_Error('asfm_type_blocked', '无法识别文件类型。', ['status' => 422]);
                }
            } elseif (($all['allowed_ext_mode'] ?? 'whitelist') === 'whitelist'
                && !in_array($ext, self::split($all['allowed_ext']), true)) {
                return new \WP_Error('asfm_type_blocked', '扩展名不在允许列表。', ['status' => 422]);
            } elseif (($all['allowed_ext_mode'] ?? 'whitelist') === 'images' && !self::is_image($ext)) {
                return new \WP_Error('asfm_type_blocked', '只允许上传图片。', ['status' => 422]);
            }
        }

        return $name;
    }

    /**
     * complete 阶段对真实文件的完整校验。
     *
     * @return array{name:string,ext:string,mime:string,installer:bool,size:int}|\WP_Error
     */
    public static function validate(string $path, string $original_name, int $size): array|\WP_Error
    {
        $name = self::precheck_name($original_name);

        if (is_wp_error($name)) {
            return $name;
        }

        if ($size <= 0 || !is_file($path)) {
            return new \WP_Error('asfm_empty_file', '文件为空或不存在。', ['status' => 422]);
        }

        $all = Settings::all();
        $ext = self::extension($name);
        $max = (self::is_installer($ext) ? (int) $all['installer_max_mb'] : (int) $all['max_file_size_mb']) * MB_IN_BYTES;

        if ($max > 0 && $size > $max) {
            return new \WP_Error('asfm_too_large', '超出单文件大小上限。', ['status' => 413]);
        }

        $mime = self::detect_mime($path);

        if ($mime === '') {
            return new \WP_Error('asfm_mime_mismatch', '无法识别文件类型。', ['status' => 422]);
        }

        if (!self::mime_matches($ext, $mime)) {
            return new \WP_Error('asfm_mime_mismatch', '文件内容与扩展名不符。', ['status' => 422]);
        }

        if (function_exists('wp_check_filetype_and_ext')) {
            $checked = wp_check_filetype_and_ext($path, $name);

            if (!empty($checked['ext']) && !empty($checked['type'])
                && !self::mime_matches($ext, (string) $checked['type'])) {
                return new \WP_Error('asfm_mime_mismatch', '文件类型交叉校验失败。', ['status' => 422]);
            }
        }

        if (self::is_installer($ext) && $ext === 'exe' && !self::is_valid_pe($path)) {
            return new \WP_Error('asfm_installer_invalid', '不是有效的 Windows 可执行文件。', ['status' => 422]);
        }

        if ($ext === 'svg') {
            if (empty($all['allow_svg'])) {
                return new \WP_Error('asfm_type_blocked', 'SVG 默认禁止。', ['status' => 422]);
            }

            $svg_error = self::sanitize_svg($path);

            if (is_wp_error($svg_error)) {
                return $svg_error;
            }
        }

        if (self::is_image($ext) && !empty($all['image_reencode'])) {
            $reencoded = self::reencode_image($path, $ext);

            if (is_wp_error($reencoded)) {
                return $reencoded;
            }

            $size = (int) filesize($path);
        }

        return [
            'name'      => $name,
            'ext'       => $ext,
            'mime'      => $mime,
            'installer' => self::is_installer($ext),
            'size'      => $size,
        ];
    }

    public static function detect_mime(string $path): string
    {
        if (class_exists('finfo')) {
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mime  = $finfo->file($path);

            if (is_string($mime)) {
                return strtolower($mime);
            }
        }

        if (function_exists('mime_content_type')) {
            $mime = mime_content_type($path);

            return is_string($mime) ? strtolower($mime) : '';
        }

        return '';
    }

    /**
     * 扩展名对应的可接受 MIME。
     */
    public static function mime_matches(string $ext, string $mime): bool
    {
        $ext  = strtolower($ext);
        $mime = strtolower(trim(explode(';', $mime)[0]));

        if ($mime === 'application/octet-stream') {
            return true;
        }

        $map = [
            'jpg'   => ['image/jpeg'],
            'jpeg'  => ['image/jpeg'],
            'png'   => ['image/png'],
            'gif'   => ['image/gif'],
            'webp'  => ['image/webp'],
            'avif'  => ['image/avif'],
            'bmp'   => ['image/bmp', 'image/x-ms-bmp'],
            'ico'   => ['image/x-icon', 'image/vnd.microsoft.icon'],
            'svg'   => ['image/svg+xml', 'text/xml', 'application/xml'],
            'pdf'   => ['application/pdf'],
            'zip'   => ['application/zip', 'application/x-zip-compressed'],
            'rar'   => ['application/vnd.rar', 'application/x-rar', 'application/x-rar-compressed'],
            '7z'    => ['application/x-7z-compressed'],
            'gz'    => ['application/gzip', 'application/x-gzip'],
            'mp4'   => ['video/mp4'],
            'webm'  => ['video/webm'],
            'mov'   => ['video/quicktime'],
            'mp3'   => ['audio/mpeg'],
            'wav'   => ['audio/wav', 'audio/x-wav'],
            'ogg'   => ['audio/ogg', 'application/ogg'],
            'm4a'   => ['audio/x-m4a', 'audio/mp4'],
            'txt'   => ['text/plain'],
            'md'    => ['text/plain', 'text/markdown'],
            'csv'   => ['text/csv', 'text/plain'],
            'json'  => ['application/json', 'text/plain'],
            'xml'   => ['application/xml', 'text/xml', 'text/plain'],
            'html'  => ['text/html', 'text/plain'],
            'css'   => ['text/css', 'text/plain'],
            'js'    => ['text/javascript', 'application/javascript', 'text/plain'],
            'doc'   => ['application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
            'docx'  => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
            'xls'   => ['application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
            'xlsx'  => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
            'ppt'   => ['application/vnd.ms-powerpoint', 'application/vnd.openxmlformats-officedocument.presentationml.presentation'],
            'pptx'  => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip'],
            'exe'   => ['application/x-dosexec', 'application/x-msdownload', 'application/vnd.microsoft.portable-executable', 'application/octet-stream'],
            'msi'   => ['application/x-msi', 'application/x-ole-storage', 'application/octet-stream'],
            'dmg'   => ['application/x-apple-diskimage', 'application/octet-stream'],
            'apk'   => ['application/vnd.android.package-archive', 'application/zip'],
            'woff'  => ['font/woff', 'application/font-woff'],
            'woff2' => ['font/woff2'],
            'ttf'   => ['font/ttf', 'application/x-font-ttf'],
            'otf'   => ['font/otf', 'application/x-font-otf'],
        ];

        if (!isset($map[$ext])) {
            return true; // 未收录的扩展名交给白名单/黑名单决定。
        }

        return in_array($mime, $map[$ext], true);
    }

    /**
     * 校验 PE 头：MZ + e_lfanew → "PE\0\0"。
     */
    public static function is_valid_pe(string $path): bool
    {
        $handle = @fopen($path, 'rb'); // phpcs:ignore WordPress.PHP.NoSilencedErrors

        if ($handle === false) {
            return false;
        }

        $magic = fread($handle, 2);

        if ($magic !== 'MZ') {
            fclose($handle);

            return false;
        }

        fseek($handle, 0x3C);
        $offset_bytes = fread($handle, 4);

        if ($offset_bytes === false || strlen($offset_bytes) !== 4) {
            fclose($handle);

            return false;
        }

        $offset = unpack('V', $offset_bytes)[1] ?? 0;

        if ($offset <= 0 || $offset > 1024 * 1024) {
            fclose($handle);

            return false;
        }

        fseek($handle, $offset);
        $signature = fread($handle, 4);
        fclose($handle);

        return $signature === "PE\0\0";
    }

    /**
     * 图片重编码：丢弃 EXIF 与尾部附加数据。
     */
    public static function reencode_image(string $path, string $ext): bool|\WP_Error
    {
        if (!function_exists('wp_get_image_editor')) {
            return true;
        }

        $editor = wp_get_image_editor($path);

        if (is_wp_error($editor)) {
            return new \WP_Error('asfm_image_invalid', '图片无法解码。', ['status' => 422]);
        }

        $target = $path . '.re.' . $ext;

        if ($ext === 'jpeg') {
            $target = $path . '.re.jpg';
        }

        $saved = $editor->save($target);

        if (is_wp_error($saved)) {
            @unlink($target); // phpcs:ignore WordPress.PHP.NoSilencedErrors

            return new \WP_Error('asfm_image_invalid', '图片重编码失败。', ['status' => 422]);
        }

        if (!@rename($target, $path)) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
            @unlink($target); // phpcs:ignore WordPress.PHP.NoSilencedErrors

            return new \WP_Error('asfm_image_invalid', '图片写入失败。', ['status' => 500]);
        }

        return true;
    }

    /**
     * 基础 SVG 净化：移除脚本、事件属性、外部引用。
     */
    public static function sanitize_svg(string $path): bool|\WP_Error
    {
        $contents = (string) file_get_contents($path);

        if (preg_match('/<script|javascript:|<foreignObject|on[a-z]+\s*=/i', $contents) === 1) {
            $clean = preg_replace('/<script\b[^>]*>.*?<\/script>/is', '', $contents) ?? '';
            $clean = preg_replace('/\son[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $clean) ?? '';
            $clean = preg_replace('/javascript:/i', '', $clean) ?? '';

            if (preg_match('/<script|javascript:|<foreignObject|on[a-z]+\s*=/i', $clean) === 1) {
                return new \WP_Error('asfm_type_blocked', 'SVG 含有不安全内容。', ['status' => 422]);
            }

            file_put_contents($path, $clean);
        }

        return true;
    }

    /**
     * @return string[]
     */
    private static function split(string $list): array
    {
        return array_values(array_filter(preg_split('/[\s,;]+/', strtolower($list)) ?: []));
    }
}
