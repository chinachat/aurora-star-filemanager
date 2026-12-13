<?php
/**
 * 下载：令牌签发、Range 解析、流式输出与记录。
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

namespace AuroraStar\FileManager\Services;

use AuroraStar\FileManager\DB\DownloadRepo;
use AuroraStar\FileManager\DB\FilesRepo;
use AuroraStar\FileManager\Settings;

if (!defined('ABSPATH')) {
    exit;
}

final class Downloader
{
    public const TTL = 300;

    /**
     * 为文件签发下载令牌。
     */
    public static function create_token(int $file_id, int $ttl = self::TTL): string|\WP_Error
    {
        $file = FilesRepo::find($file_id);

        if ($file === null) {
            return new \WP_Error('asfm_not_found', '文件不存在。', ['status' => 404]);
        }

        return Token::sign(
            [
                'uid' => get_current_user_id(),
                'fid' => $file_id,
                'typ' => 'download',
            ],
            $ttl
        );
    }

    /**
     * 批量签发，返回前端可直接使用的链接。
     *
     * @param int[] $ids 文件 ID。
     * @return array<int, array<string, mixed>>|\WP_Error
     */
    public static function tokens(array $ids)
    {
        $out = [];

        foreach (array_unique(array_map('intval', $ids)) as $id) {
            $file = FilesRepo::find($id);

            if ($file === null) {
                continue;
            }

            $token = self::create_token($id);

            if (is_wp_error($token)) {
                return $token;
            }

            $out[] = [
                'id'         => $id,
                'name'       => (string) $file['original_name'],
                'size'       => (int) $file['size'],
                'url'        => admin_url('admin-post.php?action=asfm_download&token=' . rawurlencode($token)),
                'expires_in' => self::TTL,
            ];
        }

        if ($out === []) {
            return new \WP_Error('asfm_not_found', '没有可下载的文件。', ['status' => 404]);
        }

        return $out;
    }

    /**
     * 按展示路径批量签发（供文件浏览界面使用）。
     *
     * @param string[] $paths 虚拟路径。
     * @return array<int, array<string, mixed>>|\WP_Error
     */
    public static function tokens_for_paths(string $root, array $paths)
    {
        $ids = [];

        foreach ($paths as $path) {
            $file = \AuroraStar\FileManager\DB\FilesRepo::find_by_path($root, (string) $path);

            if ($file !== null) {
                $ids[] = (int) $file['id'];
            }
        }

        if ($ids === []) {
            return new \WP_Error('asfm_not_found', '没有可下载的文件。', ['status' => 404]);
        }

        return self::tokens($ids);
    }

    /**
     * @return array{file:array<string,mixed>,abs:string,payload:array<string,mixed>}|\WP_Error
     */
    public static function resolve(string $token)
    {
        $payload = Token::verify($token);

        if (is_wp_error($payload)) {
            return $payload;
        }

        if (($payload['typ'] ?? '') !== 'download') {
            return new \WP_Error('asfm_token_invalid', '令牌类型不正确。', ['status' => 403]);
        }

        $file = FilesRepo::find((int) ($payload['fid'] ?? 0));

        if ($file === null) {
            return new \WP_Error('asfm_not_found', '文件不存在或已删除。', ['status' => 404]);
        }

        $abs = Storage::absolute_for((string) $file['root'], (string) $file['rel_path'], (string) $file['stored_name']);

        if (is_wp_error($abs)) {
            return $abs;
        }

        if (!is_file($abs)) {
            return new \WP_Error('asfm_not_found', '物理文件缺失。', ['status' => 404]);
        }

        return ['file' => $file, 'abs' => $abs, 'payload' => $payload];
    }

    /**
     * 解析单段 Range。
     *
     * @return array{0:int,1:int}|false|null null=无 Range，false=非法
     */
    public static function parse_range(?string $header, int $size)
    {
        if ($header === null || trim($header) === '') {
            return null;
        }

        if (preg_match('/^bytes=(\d*)-(\d*)$/i', trim($header), $matches) !== 1) {
            return false;
        }

        $start_raw = $matches[1];
        $end_raw   = $matches[2];

        if ($start_raw === '' && $end_raw === '') {
            return false;
        }

        if ($start_raw === '') {
            $suffix = (int) $end_raw;

            if ($suffix <= 0) {
                return false;
            }

            $start = max(0, $size - $suffix);
            $end   = $size - 1;
        } else {
            $start = (int) $start_raw;
            $end   = $end_raw === '' ? $size - 1 : (int) $end_raw;
        }

        if ($start >= $size || $start < 0 || $end < $start) {
            return false;
        }

        return [$start, min($end, $size - 1)];
    }

    /**
     * 流式输出并退出。
     */
    public static function serve(string $token): void
    {
        $resolved = self::resolve($token);

        if (is_wp_error($resolved)) {
            $data = $resolved->get_error_data();
            $code = is_array($data) && isset($data['status']) ? (int) $data['status'] : 403;

            wp_die(
                esc_html($resolved->get_error_message()),
                '下载失败',
                ['response' => $code]
            );
        }

        $file    = $resolved['file'];
        $abs     = $resolved['abs'];
        $size    = (int) $file['size'];
        $name    = (string) $file['original_name'];
        $started = microtime(true);

        $start = 0;
        $end   = $size - 1;
        $status = 200;

        $range_header = isset($_SERVER['HTTP_RANGE']) ? (string) $_SERVER['HTTP_RANGE'] : null;
        $range        = self::parse_range($range_header, $size);

        if ($range === false) {
            header('Content-Range: bytes */' . $size);
            wp_die('请求的下载范围不合法。', '下载失败', ['response' => 416]);
        }

        if (is_array($range)) {
            [$start, $end] = $range;
            $status        = 206;
        }

        $length = $end - $start + 1;
        $ascii  = preg_replace('/[^\x20-\x7E]/', '_', $name) ?: 'download.bin';

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        status_header($status);
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($name));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        header('Accept-Ranges: bytes');
        header('Content-Length: ' . $length);
        header('ETag: "' . substr((string) $file['sha256'], 0, 16) . '-' . $size . '"');

        if ($status === 206) {
            header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
        }

        $is_head = isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'HEAD';

        if ($is_head) {
            DownloadRepo::record([
                'user_id'     => (int) ($resolved['payload']['uid'] ?? 0),
                'file_id'     => (int) $file['id'],
                'bytes_sent'  => 0,
                'http_status' => $status,
                'range_start' => $start,
                'range_end'   => $end,
                'ip'          => self::ip(),
                'ua'          => self::ua(),
                'elapsed_ms'  => (int) ((microtime(true) - $started) * 1000),
            ]);
            exit;
        }

        $handle = fopen($abs, 'rb');

        if ($handle === false) {
            wp_die('文件读取失败。', '下载失败', ['response' => 500]);
        }

        fseek($handle, $start);

        $sent     = 0;
        $rate     = (int) Settings::get('user_rate_mbps', 0) * MB_IN_BYTES;
        $limit    = min($length, 1024 * 1024);
        $tick     = microtime(true);

        while ($sent < $length && !feof($handle)) {
            $read = (int) min($limit, $length - $sent);
            $data = fread($handle, $read);

            if ($data === false || $data === '') {
                break;
            }

            echo $data; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            $sent += strlen($data);
            @flush(); // phpcs:ignore WordPress.PHP.NoSilencedErrors

            if (connection_aborted() !== 0) {
                break;
            }

            if ($rate > 0) {
                $target = $sent / $rate;
                $spent  = microtime(true) - $tick;

                if ($spent < $target) {
                    usleep((int) (($target - $spent) * 1000000));
                }
            }
        }

        fclose($handle);

        self::bump_count((int) $file['id']);

        DownloadRepo::record([
            'user_id'     => (int) ($resolved['payload']['uid'] ?? 0),
            'file_id'     => (int) $file['id'],
            'bytes_sent'  => $sent,
            'http_status' => $status,
            'range_start' => $start,
            'range_end'   => $end,
            'ip'          => self::ip(),
            'ua'          => self::ua(),
            'elapsed_ms'  => (int) ((microtime(true) - $started) * 1000),
        ]);

        exit;
    }

    /**
     * 累加下载条目的下载次数（按 file_id 关联的 asfm_download 文章）。
     */
    private static function bump_count(int $file_id): void
    {
        global $wpdb;

        if ($file_id <= 0 || !function_exists('update_post_meta')) {
            return;
        }

        $post_ids = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_asfm_file_id' AND meta_value = %d",
                $file_id
            )
        );

        foreach ((array) $post_ids as $post_id) {
            $current = (int) get_post_meta((int) $post_id, '_asfm_download_count', true);
            update_post_meta((int) $post_id, '_asfm_download_count', $current + 1);
        }
    }
    private static function ip(): string
    {
        return isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field((string) $_SERVER['REMOTE_ADDR']) : '';
    }

    private static function ua(): string
    {
        return isset($_SERVER['HTTP_USER_AGENT'])
            ? substr(sanitize_text_field((string) $_SERVER['HTTP_USER_AGENT']), 0, 250)
            : '';
    }
}
