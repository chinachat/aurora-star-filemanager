<?php
/**
 * 文件操作接口：新建目录、重命名、移动、复制、回收站。
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

namespace AuroraStar\FileManager\Rest;

use AuroraStar\FileManager\Services\FileOps;
use AuroraStar\FileManager\Services\Quota;

if (!defined('ABSPATH')) {
    exit;
}

final class FileOpsController extends RestController
{
    public static function register_routes(): void
    {
        $write = [self::class, 'can_write'];

        register_rest_route(
            self::NS,
            '/files/folder',
            [
                'methods'             => 'POST',
                'callback'            => [self::class, 'folder'],
                'permission_callback' => $write,
            ]
        );

        register_rest_route(
            self::NS,
            '/files/rename',
            [
                'methods'             => 'POST',
                'callback'            => [self::class, 'rename'],
                'permission_callback' => $write,
            ]
        );

        register_rest_route(
            self::NS,
            '/files/move',
            [
                'methods'             => 'POST',
                'callback'            => [self::class, 'move'],
                'permission_callback' => $write,
            ]
        );

        register_rest_route(
            self::NS,
            '/files/copy',
            [
                'methods'             => 'POST',
                'callback'            => [self::class, 'copy'],
                'permission_callback' => $write,
            ]
        );

        register_rest_route(
            self::NS,
            '/files/trash',
            [
                [
                    'methods'             => 'GET',
                    'callback'            => [self::class, 'trash_list'],
                    'permission_callback' => [self::class, 'can_view'],
                ],
                [
                    'methods'             => 'POST',
                    'callback'            => [self::class, 'trash'],
                    'permission_callback' => $write,
                ],
            ]
        );

        register_rest_route(
            self::NS,
            '/files/restore',
            [
                'methods'             => 'POST',
                'callback'            => [self::class, 'restore'],
                'permission_callback' => $write,
            ]
        );

        register_rest_route(
            self::NS,
            '/files/trash/(?P<id>[a-f0-9]{32})',
            [
                'methods'             => 'DELETE',
                'callback'            => [self::class, 'purge'],
                'permission_callback' => $write,
            ]
        );
        register_rest_route(
            self::NS,
            '/files/publish',
            [
                'methods'             => 'POST',
                'callback'            => [self::class, 'publish'],
                'permission_callback' => [self::class, 'can_publish'],
            ]
        );
    }

    public static function can_write(): bool
    {
        return Quota::can_upload();
    }

    /**
     * 从文件路径创建下载条目。
     */
    public static function publish(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $paths = $request->get_param('paths');

        if (!is_array($paths) || $paths === []) {
            return self::error('asfm_invalid_request', '缺少文件路径。', 400);
        }

        $result = \AuroraStar\FileManager\Services\Publisher::from_paths(
            (string) $request->get_param('root'),
            $paths
        );

        return is_wp_error($result) ? $result : rest_ensure_response($result);
    }

    public static function folder(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $result = FileOps::mkdir(
            (string) $request->get_param('root'),
            (string) $request->get_param('path'),
            (string) $request->get_param('name')
        );

        return is_wp_error($result) ? $result : rest_ensure_response($result);
    }

    public static function rename(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $result = FileOps::rename(
            (string) $request->get_param('root'),
            (string) $request->get_param('path'),
            (string) $request->get_param('name')
        );

        return is_wp_error($result) ? $result : rest_ensure_response($result);
    }

    public static function move(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $result = FileOps::move(
            (string) $request->get_param('root'),
            (array) $request->get_param('paths'),
            (string) $request->get_param('dest')
        );

        return is_wp_error($result) ? $result : rest_ensure_response($result);
    }

    public static function copy(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $result = FileOps::copy(
            (string) $request->get_param('root'),
            (array) $request->get_param('paths'),
            (string) $request->get_param('dest')
        );

        return is_wp_error($result) ? $result : rest_ensure_response($result);
    }

    public static function trash(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $result = FileOps::trash(
            (string) $request->get_param('root'),
            (array) $request->get_param('paths')
        );

        return is_wp_error($result) ? $result : rest_ensure_response($result);
    }

    public static function trash_list(\WP_REST_Request $request): \WP_REST_Response
    {
        return rest_ensure_response(
            ['items' => FileOps::list_trash((string) $request->get_param('root'))]
        );
    }

    public static function restore(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $result = FileOps::restore(
            (string) $request->get_param('root'),
            (string) $request->get_param('id')
        );

        return is_wp_error($result) ? $result : rest_ensure_response($result);
    }

    public static function purge(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $result = FileOps::purge(
            (string) $request->get_param('root'),
            (string) $request->get_param('id')
        );

        return is_wp_error($result) ? $result : rest_ensure_response(['purged' => true]);
    }
}
