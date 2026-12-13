<?php
/**
 * 分享链接：后台创建 / 撤回，公开下载入口。
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

namespace AuroraStar\FileManager\Rest;

use AuroraStar\FileManager\Admin\Menu;
use AuroraStar\FileManager\Capabilities;
use AuroraStar\FileManager\Services\Audit;
use AuroraStar\FileManager\Services\Downloader;
use AuroraStar\FileManager\Services\Share;
use AuroraStar\FileManager\Services\Token;

if (!defined('ABSPATH')) {
    exit;
}

final class ShareController
{
    public static function handle_create(): void
    {
        if (!current_user_can(Capabilities::SHARE)) {
            wp_die('无权限。', '分享', ['response' => 403]);
        }

        check_admin_referer('asfm_create_share');

        $file_id = isset($_POST['file_id']) ? absint($_POST['file_id']) : 0;
        $days    = isset($_POST['days']) ? max(0, absint($_POST['days'])) : 7;
        $max     = isset($_POST['max']) ? max(0, absint($_POST['max'])) : 0;

        $result = Share::create($file_id, $days, $max);

        if (is_wp_error($result)) {
            self::redirect(['error' => rawurlencode($result->get_error_message())]);
        }

        set_transient('asfm_share_link_' . (int) $result['id'], $result['url'], 300);

        Audit::log('share_create', ['file_id' => $file_id, 'status' => 'ok']);

        self::redirect(['created' => (string) $result['id']]);
    }

    public static function handle_revoke(): void
    {
        if (!current_user_can(Capabilities::SHARE)) {
            wp_die('无权限。', '分享', ['response' => 403]);
        }

        check_admin_referer('asfm_revoke_share');

        $id = isset($_GET['id']) ? absint($_GET['id']) : 0;

        if ($id > 0) {
            Share::revoke($id);
            Audit::log('share_revoke', ['status' => 'ok', 'meta' => ['share_id' => $id]]);
        }

        self::redirect(['revoked' => '1']);
    }

    /**
     * 公开下载入口（登录与未登录都注册）。
     */
    public static function handle_download(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- token 即凭证。
        $token = isset($_GET['token']) ? sanitize_text_field((string) wp_unslash($_GET['token'])) : '';

        $resolved = Share::resolve($token);

        if (is_wp_error($resolved)) {
            $data = $resolved->get_error_data();

            wp_die(
                esc_html($resolved->get_error_message()),
                '分享下载',
                ['response' => is_array($data) && isset($data['status']) ? (int) $data['status'] : 404]
            );
        }

        Share::touch((int) $resolved['share']['id']);
        Audit::log('share_download', ['file_id' => (int) $resolved['file']['id'], 'status' => 'ok']);

        $signed = Token::sign(
            ['uid' => 0, 'fid' => (int) $resolved['file']['id'], 'typ' => 'download'],
            300
        );

        Downloader::serve($signed);
    }

    /**
     * @param array<string, string> $args 查询参数。
     */
    private static function redirect(array $args): void
    {
        $url = add_query_arg(
            array_merge(['page' => Menu::SLUG . '-shares'], $args),
            admin_url('admin.php')
        );

        wp_safe_redirect($url);
        exit;
    }
}
