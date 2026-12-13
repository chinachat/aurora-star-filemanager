<?php
/**
 * 上传接口。
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

namespace AuroraStar\FileManager\Rest;

use AuroraStar\FileManager\Services\Uploader;

if (!defined('ABSPATH')) {
    exit;
}

final class UploadController extends RestController
{
    public static function register_routes(): void
    {
        register_rest_route(
            self::NS,
            '/uploads/init',
            [
                'methods'             => 'POST',
                'callback'            => [self::class, 'init_upload'],
                'permission_callback' => [self::class, 'can_upload'],
            ]
        );

        register_rest_route(
            self::NS,
            '/uploads/(?P<key>[a-f0-9]{32})/chunks/(?P<index>\d+)',
            [
                'methods'             => 'PUT',
                'callback'            => [self::class, 'put_chunk'],
                'permission_callback' => [self::class, 'can_upload'],
            ]
        );

        register_rest_route(
            self::NS,
            '/uploads/(?P<key>[a-f0-9]{32})/complete',
            [
                'methods'             => 'POST',
                'callback'            => [self::class, 'complete'],
                'permission_callback' => [self::class, 'can_upload'],
            ]
        );

        register_rest_route(
            self::NS,
            '/uploads/(?P<key>[a-f0-9]{32})',
            [
                [
                    'methods'             => 'GET',
                    'callback'            => [self::class, 'status'],
                    'permission_callback' => [self::class, 'can_upload'],
                ],
                [
                    'methods'             => 'DELETE',
                    'callback'            => [self::class, 'abort'],
                    'permission_callback' => [self::class, 'can_upload'],
                ],
            ]
        );
    }

    public static function init_upload(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $root = (string) $request->get_param('root');
        $dir  = (string) $request->get_param('path');
        $name = (string) $request->get_param('name');
        $size = (int) $request->get_param('size');

        $result = Uploader::init($root, $dir, $name, $size);

        if (is_wp_error($result)) {
            return $result;
        }

        return rest_ensure_response($result);
    }

    public static function put_chunk(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $key   = (string) $request->get_param('key');
        $index = (int) $request->get_param('index');
        $body  = (string) $request->get_body();
        $sha   = (string) $request->get_header('x-chunk-sha256');

        $result = Uploader::chunk($key, $index, $body, $sha);

        if (is_wp_error($result)) {
            return $result;
        }

        return rest_ensure_response($result);
    }

    public static function complete(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $result = Uploader::complete((string) $request->get_param('key'));

        if (is_wp_error($result)) {
            return $result;
        }

        return rest_ensure_response($result);
    }

    public static function status(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $result = Uploader::status((string) $request->get_param('key'));

        if (is_wp_error($result)) {
            return $result;
        }

        return rest_ensure_response($result);
    }

    public static function abort(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        Uploader::abort((string) $request->get_param('key'));

        return rest_ensure_response(['aborted' => true]);
    }
}
