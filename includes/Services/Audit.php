<?php
/**
 * 审计日志。
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

namespace AuroraStar\FileManager\Services;

use AuroraStar\FileManager\DB\Schema;

if (!defined('ABSPATH')) {
    exit;
}

final class Audit
{
    /**
     * @param array<string, mixed> $context root / rel_path / file_id / status / meta
     */
    public static function log(string $action, array $context = []): void
    {
        global $wpdb;

        $meta = $context['meta'] ?? null;

        $wpdb->insert(
            Schema::table('audit'),
            [
                'created_at' => gmdate('Y-m-d H:i:s'),
                'user_id'    => get_current_user_id(),
                'action'     => substr($action, 0, 48),
                'root'       => (string) ($context['root'] ?? ''),
                'rel_path'   => substr((string) ($context['rel_path'] ?? ''), 0, 1024),
                'file_id'    => (int) ($context['file_id'] ?? 0),
                'status'     => (string) ($context['status'] ?? 'ok'),
                'ip'         => isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field((string) $_SERVER['REMOTE_ADDR']) : '',
                'ua'         => isset($_SERVER['HTTP_USER_AGENT']) ? substr(sanitize_text_field((string) $_SERVER['HTTP_USER_AGENT']), 0, 250) : '',
                'meta'       => $meta !== null ? (string) wp_json_encode($meta) : null,
            ]
        );
    }
}
