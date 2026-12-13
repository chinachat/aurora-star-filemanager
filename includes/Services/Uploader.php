<?php
/**
 * 分片上传：初始化、分片落盘、合并校验、原子入库。
 *
 * 临时文件位于 {sandbox}/.tmp/{upload_key}/，完成后清理。
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

namespace AuroraStar\FileManager\Services;

use AuroraStar\FileManager\DB\FilesRepo;
use AuroraStar\FileManager\DB\UploadRepo;
use AuroraStar\FileManager\Settings;

if (!defined('ABSPATH')) {
    exit;
}

final class Uploader
{
    private const SESSION_TTL = DAY_IN_SECONDS;

    /**
     * @return array<string, mixed>|\WP_Error
     */
    public static function init(string $root, string $dir, string $name, int $size)
    {
        if (!Quota::can_upload()) {
            return new \WP_Error('asfm_forbidden', '当前不可上传。', ['status' => 403]);
        }

        $name = TypeGuard::sanitize_filename($name);
        $pre  = TypeGuard::precheck_name($name);

        if (is_wp_error($pre)) {
            return $pre;
        }

        $ext = TypeGuard::extension($name);

        if ($size <= 0) {
            return new \WP_Error('asfm_empty_file', '文件为空。', ['status' => 422]);
        }

        $quota_error = Quota::check($root, $size, TypeGuard::is_installer($ext));

        if ($quota_error !== null) {
            return $quota_error;
        }

        $normalized = PathGuard::normalize($dir);

        if (is_wp_error($normalized)) {
            return $normalized;
        }

        $abs = PathGuard::resolve($root, $normalized);

        if (is_wp_error($abs)) {
            return $abs;
        }

        if (!is_dir($abs) || !is_writable($abs)) {
            return new \WP_Error('asfm_not_writable', '目标目录不可写。', ['status' => 500]);
        }

        $max_sessions = max(1, (int) Settings::get('max_sessions', 3));

        UploadRepo::cleanup_expired();

        if (UploadRepo::count_open(get_current_user_id()) >= $max_sessions) {
            return new \WP_Error('asfm_too_many_sessions', '并发上传会话过多，请先完成或取消。', ['status' => 429]);
        }

        $chunk_size = self::chunk_size();
        $chunks     = (int) ceil($size / $chunk_size);
        $key        = bin2hex(random_bytes(16));
        $session    = Storage::session_dir($key);

        if (!Storage::ensure_dir($session)) {
            return new \WP_Error('asfm_storage_error', '无法创建临时目录。', ['status' => 500]);
        }

        $now = gmdate('Y-m-d H:i:s');

        $ok = UploadRepo::create([
            'upload_key'    => $key,
            'user_id'       => get_current_user_id(),
            'root'          => $root,
            'target_dir'    => $normalized,
            'original_name' => $name,
            'declared_size' => $size,
            'chunk_size'    => $chunk_size,
            'chunk_total'   => $chunks,
            'received'      => '[]',
            'status'        => 'open',
            'created_at'    => $now,
            'expires_at'    => gmdate('Y-m-d H:i:s', time() + self::SESSION_TTL),
        ]);

        if (!$ok) {
            Storage::delete_tree($session);

            return new \WP_Error('asfm_storage_error', '无法创建上传会话。', ['status' => 500]);
        }

        return [
            'key'        => $key,
            'chunk_size' => $chunk_size,
            'chunks'     => $chunks,
            'name'       => $name,
            'expires_in' => self::SESSION_TTL,
        ];
    }

    /**
     * @return array<string, mixed>|\WP_Error
     */
    public static function status(string $key)
    {
        $session = UploadRepo::find($key, get_current_user_id());

        if ($session === null) {
            return new \WP_Error('asfm_upload_not_found', '上传会话不存在。', ['status' => 404]);
        }

        $received = json_decode((string) $session['received'], true);

        return [
            'key'        => $key,
            'received'   => is_array($received) ? array_values(array_map('intval', $received)) : [],
            'chunks'     => (int) $session['chunk_total'],
            'name'       => (string) $session['original_name'],
            'size'       => (int) $session['declared_size'],
            'expires_at' => (string) $session['expires_at'],
        ];
    }

    /**
     * @return array<string, mixed>|\WP_Error
     */
    public static function chunk(string $key, int $index, string $data, string $sha256 = '')
    {
        $session = UploadRepo::find($key, get_current_user_id());

        if ($session === null) {
            return new \WP_Error('asfm_upload_not_found', '上传会话不存在。', ['status' => 404]);
        }

        if (($session['status'] ?? '') !== 'open') {
            return new \WP_Error('asfm_upload_closed', '上传会话已结束。', ['status' => 409]);
        }

        if (strtotime((string) $session['expires_at']) < time()) {
            return new \WP_Error('asfm_upload_expired', '上传会话已过期。', ['status' => 410]);
        }

        $chunk_size  = (int) $session['chunk_size'];
        $chunk_total = (int) $session['chunk_total'];
        $length      = strlen($data);

        if ($index < 0 || $index >= $chunk_total) {
            return new \WP_Error('asfm_chunk_invalid', '分片序号越界。', ['status' => 400]);
        }

        if ($length === 0) {
            return new \WP_Error('asfm_chunk_invalid', '分片为空。', ['status' => 400]);
        }

        if ($length > $chunk_size) {
            return new \WP_Error('asfm_chunk_invalid', '分片超过约定大小。', ['status' => 413]);
        }

        if ($index < $chunk_total - 1 && $length !== $chunk_size) {
            return new \WP_Error('asfm_chunk_invalid', '非末尾分片长度不正确。', ['status' => 400]);
        }

        if ($sha256 !== '' && !hash_equals(strtolower($sha256), hash('sha256', $data))) {
            return new \WP_Error('asfm_chunk_hash', '分片校验失败。', ['status' => 422]);
        }

        $dir = Storage::session_dir($key);

        if (!Storage::ensure_dir($dir)) {
            return new \WP_Error('asfm_storage_error', '临时目录不可用。', ['status' => 500]);
        }

        $target = $dir . '/' . $index . '.part';

        if (file_put_contents($target, $data, LOCK_EX) === false) {
            return new \WP_Error('asfm_storage_error', '分片写入失败。', ['status' => 500]);
        }

        $received   = json_decode((string) $session['received'], true);
        $received   = is_array($received) ? array_map('intval', $received) : [];
        $received[] = $index;
        $received   = array_values(array_unique($received));

        UploadRepo::update_received($key, $received);

        return [
            'key'      => $key,
            'index'    => $index,
            'received' => count($received),
            'chunks'   => $chunk_total,
        ];
    }

    /**
     * @return array<string, mixed>|\WP_Error
     */
    public static function complete(string $key)
    {
        $session = UploadRepo::find($key, get_current_user_id());

        if ($session === null) {
            return new \WP_Error('asfm_upload_not_found', '上传会话不存在。', ['status' => 404]);
        }

        if (($session['status'] ?? '') !== 'open') {
            return new \WP_Error('asfm_upload_closed', '上传会话已结束。', ['status' => 409]);
        }

        $chunk_total = (int) $session['chunk_total'];
        $received    = json_decode((string) $session['received'], true);
        $received    = is_array($received) ? array_map('intval', $received) : [];

        if (count(array_unique($received)) !== $chunk_total) {
            return new \WP_Error(
                'asfm_upload_incomplete',
                sprintf('分片不完整（%d/%d）。', count(array_unique($received)), $chunk_total),
                ['status' => 409]
            );
        }

        $dir    = Storage::session_dir($key);
        $merged = $dir . '/merged.bin';
        $out    = fopen($merged, 'wb');

        if ($out === false) {
            return new \WP_Error('asfm_storage_error', '无法创建合并文件。', ['status' => 500]);
        }

        for ($i = 0; $i < $chunk_total; $i++) {
            $part = $dir . '/' . $i . '.part';

            if (!is_file($part)) {
                fclose($out);
                self::discard($key, $dir);

                return new \WP_Error('asfm_upload_incomplete', '缺少分片 ' . $i, ['status' => 409]);
            }

            $in = fopen($part, 'rb');

            if ($in === false) {
                fclose($out);
                self::discard($key, $dir);

                return new \WP_Error('asfm_storage_error', '分片读取失败。', ['status' => 500]);
            }

            stream_copy_to_stream($in, $out);
            fclose($in);
        }

        fclose($out);

        $size = (int) filesize($merged);

        if ($size <= 0) {
            self::discard($key, $dir);

            return new \WP_Error('asfm_empty_file', '合并后的文件为空。', ['status' => 422]);
        }

        $checked = TypeGuard::validate($merged, (string) $session['original_name'], $size);

        if (is_wp_error($checked)) {
            self::discard($key, $dir);

            return $checked;
        }

        $size = (int) filesize($merged);
        $root = (string) $session['root'];
        $name = (string) $checked['name'];
        $ext  = (string) $checked['ext'];
        $mime = (string) $checked['mime'];

        $quota_error = Quota::check($root, $size, (bool) $checked['installer']);

        if ($quota_error !== null) {
            self::discard($key, $dir);

            return $quota_error;
        }

        $target_dir = (string) $session['target_dir'];
        $abs_dir    = PathGuard::resolve($root, $target_dir);

        if (is_wp_error($abs_dir)) {
            self::discard($key, $dir);

            return $abs_dir;
        }

        $rel_path = Storage::unique_rel_path($root, $target_dir, $name);

        // 默认保留源文件名；如需随机名可用过滤器关闭。
        $stored = apply_filters('asfm_store_original_name', true)
            ? basename($rel_path)
            : Storage::random_name($ext);

        $final = rtrim((string) $abs_dir, '/\\') . '/' . $stored;

        if (!Storage::move_into_place($merged, $final)) {
            self::discard($key, $dir);

            return new \WP_Error('asfm_storage_error', '文件落盘失败。', ['status' => 500]);
        }

        $now = gmdate('Y-m-d H:i:s');
        $id  = FilesRepo::insert([
            'owner_id'      => get_current_user_id(),
            'root'          => $root,
            'rel_path'      => $rel_path,
            'path_hash'     => FilesRepo::path_hash($root, $rel_path),
            'stored_name'   => $stored,
            'original_name' => $name,
            'ext'           => $ext,
            'mime'          => $mime,
            'size'          => $size,
            'sha256'        => (string) hash_file('sha256', $final),
            'is_dir'        => 0,
            'created_at'    => $now,
            'updated_at'    => $now,
        ]);

        if ($id <= 0) {
            @unlink($final); // phpcs:ignore WordPress.PHP.NoSilencedErrors
            self::discard($key, $dir);

            return new \WP_Error('asfm_storage_error', '索引写入失败。', ['status' => 500]);
        }

        Quota::add($root, $size);
        self::discard($key, $dir);

        Audit::log('upload', ['root' => $root, 'rel_path' => $rel_path, 'file_id' => $id]);

        return [
            'id'           => $id,
            'name'         => $name,
            'path'         => $rel_path,
            'size'         => $size,
            'size_human'   => Storage::format_bytes($size),
            'mime'         => $mime,
            'sha256'       => (string) hash_file('sha256', $final),
            'installer'    => (bool) $checked['installer'],
        ];
    }

    public static function abort(string $key): bool
    {
        UploadRepo::delete($key);
        Storage::delete_tree(Storage::session_dir($key));

        return true;
    }

    private static function chunk_size(): int
    {
        $size = (int) Settings::get('chunk_size_kb', 2048) * 1024;

        return max(256 * 1024, min(8 * MB_IN_BYTES, $size));
    }

    private static function discard(string $key, string $dir): void
    {
        UploadRepo::delete($key);
        Storage::delete_tree($dir);
    }
}
