<?php
/**
 * 下载明细表写入。
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

namespace AuroraStar\FileManager\DB;

if (!defined('ABSPATH')) {
    exit;
}

final class DownloadRepo
{
    /**
     * @param array<string, mixed> $data 行数据。
     */
    public static function record(array $data): bool
    {
        global $wpdb;

        $defaults = [
            'created_at'  => gmdate('Y-m-d H:i:s'),
            'finished_at' => null,
            'user_id'     => 0,
            'file_id'     => 0,
            'download_id' => 0,
            'mirror_id'   => 0,
            'share_id'    => 0,
            'mode'        => 'single',
            'bytes_sent'  => 0,
            'http_status' => 200,
            'ip'          => '',
            'ua'          => '',
            'elapsed_ms'  => 0,
        ];

        return (bool) $wpdb->insert(Schema::table('downloads'), array_merge($defaults, $data));
    }
}
