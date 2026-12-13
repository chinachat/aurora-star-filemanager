<?php
/**
 * 评分接口：匿名评分，按 IP + 文章限制 12 小时一次。
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

namespace AuroraStar\FileManager\Rest;

use AuroraStar\FileManager\Cpt\DownloadPostType;

if (!defined('ABSPATH')) {
    exit;
}

final class RatingController extends RestController
{
    public static function register_routes(): void
    {
        register_rest_route(
            self::NS,
            '/downloads/(?P<id>\d+)/rate',
            [
                'methods'             => 'POST',
                'callback'            => [self::class, 'rate'],
                'permission_callback' => '__return_true',
                'args'                => [
                    'id'     => ['type' => 'integer', 'required' => true],
                    'rating' => ['type' => 'integer', 'required' => true],
                ],
            ]
        );
    }

    public static function rate(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $post_id = (int) $request->get_param('id');
        $rating  = (int) $request->get_param('rating');
        $post    = get_post($post_id);

        if (!$post || $post->post_type !== DownloadPostType::POST_TYPE || $post->post_status !== 'publish') {
            return self::error('asfm_not_found', '下载条目不存在。', 404);
        }

        if ($rating < 1 || $rating > 5) {
            return self::error('asfm_invalid_request', '评分必须是 1–5。', 400);
        }

        $ip  = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '';
        $key = 'asfm_rate_' . md5($ip . '|' . $post_id);

        if (get_transient($key)) {
            return self::error('asfm_rate_limited', '你已经评过分了，稍后再来。', 429);
        }

        $sum   = (int) get_post_meta($post_id, '_asfm_rating_sum', true);
        $count = (int) get_post_meta($post_id, '_asfm_rating_count', true);

        $sum += $rating;
        $count++;

        update_post_meta($post_id, '_asfm_rating_sum', $sum);
        update_post_meta($post_id, '_asfm_rating_count', $count);
        set_transient($key, 1, 12 * HOUR_IN_SECONDS);

        return rest_ensure_response(
            [
                'rating'  => $rating,
                'average' => round($sum / max(1, $count), 1),
                'count'   => $count,
            ]
        );
    }
}
