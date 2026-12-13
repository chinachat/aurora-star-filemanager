<?php
/**
 * 下载接口：签发令牌 + admin-post 流式下载。
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

namespace AuroraStar\FileManager\Rest;

use AuroraStar\FileManager\Services\Downloader;

if (!defined('ABSPATH')) {
    exit;
}

final class DownloadController extends RestController
{
    public static function register_routes(): void
    {
        register_rest_route(
            self::NS,
            '/downloads/token',
            [
                'methods'             => 'POST',
                'callback'            => [self::class, 'token'],
                'permission_callback' => [self::class, 'can_download'],
                'args'                => [
                    'ids' => [
                        'type'    => 'array',
                        'default' => [],
                        'items'   => ['type' => 'integer'],
                    ],
                ],
            ]
        );
    }

    public static function token(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $ids = $request->get_param('ids');

        if (!is_array($ids) || $ids === []) {
            return self::error('asfm_invalid_request', '缺少文件 ID。', 400);
        }

        $tokens = Downloader::tokens($ids);

        if (is_wp_error($tokens)) {
            return $tokens;
        }

        return rest_ensure_response(['tokens' => $tokens]);
    }

    /**
     * admin-post 下载入口。
     */
    public static function stream(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- 令牌本身即凭证。
        $token = isset($_GET['token']) ? sanitize_text_field((string) wp_unslash($_GET['token'])) : '';

        if ($token === '') {
            wp_die('缺少下载令牌。', '下载失败', ['response' => 403]);
        }

        Downloader::serve($token);
    }
}
