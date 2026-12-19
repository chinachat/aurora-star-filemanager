<?php
/**
 * 后台资源加载。
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

namespace AuroraStar\FileManager\Admin;

use AuroraStar\FileManager\Admin\Menu;
use AuroraStar\FileManager\Settings;

if (!defined('ABSPATH')) {
    exit;
}

final class Assets
{
    /**
     * @param string $hook 当前后台页面 hook。
     */
    public static function enqueue(string $hook): void
    {
        if (!self::is_plugin_screen($hook)) {
            return;
        }

        wp_enqueue_style(
            'asfm-admin',
            ASFM_URL . 'assets/css/admin.css',
            [],
            ASFM_VERSION
        );

        wp_enqueue_script(
            'asfm-admin',
            ASFM_URL . 'assets/js/app.js',
            [],
            ASFM_VERSION,
            true
        );

        if (strpos($hook, Menu::SLUG . '-files') !== false) {
            wp_enqueue_script(
                'asfm-files',
                ASFM_URL . 'assets/js/files.js',
                ['asfm-admin'],
                ASFM_VERSION,
                true
            );
        }

        $screen = function_exists('get_current_screen') ? get_current_screen() : null;

        if ($screen !== null && $screen->post_type === 'asfm_download') {
            wp_enqueue_media();
            wp_enqueue_script(
                'asfm-admin-meta',
                ASFM_URL . 'assets/js/admin-meta.js',
                ['jquery', 'media-upload'],
                ASFM_VERSION,
                true
            );
        }

        wp_localize_script(
            'asfm-admin',
            'asfmData',
            [
                'restUrl' => esc_url_raw(rest_url('aurora-star-filemanager/v1')),
                'nonce'   => wp_create_nonce('wp_rest'),
                'version' => ASFM_VERSION,
                'i18n'    => [
                    'confirm' => '确定执行该操作？',
                    'error'   => '操作失败，请稍后重试。',
                ],
            ]
        );

        if (function_exists('wp_set_script_translations')) {
            wp_set_script_translations('asfm-admin', 'aurora-star-filemanager', ASFM_DIR . 'languages');
        }
    }

    private static function is_plugin_screen(string $hook): bool
    {
        if (strpos($hook, Menu::SLUG) !== false) {
            return true;
        }

        if (strpos($hook, 'asfm_download') !== false) {
            return true;
        }

        if (function_exists('get_current_screen')) {
            $screen = get_current_screen();

            if ($screen !== null && in_array($screen->post_type, ['asfm_download'], true)) {
                return true;
            }
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- 仅用于判断是否加载资源。
        $page = isset($_GET['page']) ? (string) $_GET['page'] : '';

        // 设置页的页面 slug 是 asfm-settings，不含顶级菜单 slug；
        // 而中文顶级菜单标题生成的自定义菜单 hook 前缀也不含插件 slug，需要单独识别。
        return $page === Settings::PAGE || strpos($page, Menu::SLUG) === 0;
    }
}
