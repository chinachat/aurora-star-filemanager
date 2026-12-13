<?php
/**
 * REST 控制器基类。
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

namespace AuroraStar\FileManager\Rest;

use AuroraStar\FileManager\Capabilities;

if (!defined('ABSPATH')) {
    exit;
}

abstract class RestController
{
    public const NS = 'aurora-star-filemanager/v1';

    public static function can_view(): bool
    {
        return current_user_can(Capabilities::VIEW);
    }

    public static function can_upload(): bool
    {
        return current_user_can(Capabilities::UPLOAD);
    }

    public static function can_download(): bool
    {
        return current_user_can(Capabilities::DOWNLOAD);
    }

    public static function can_manage(): bool
    {
        return current_user_can(Capabilities::MANAGE);
    }

    public static function can_publish(): bool
    {
        return current_user_can(Capabilities::PUBLISH);
    }

    /**
     * 统一错误响应。
     */
    protected static function error(string $code, string $message, int $status = 400): \WP_Error
    {
        return new \WP_Error($code, $message, ['status' => $status]);
    }
}
