<?php
/**
 * 后台菜单与页面渲染入口。
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

namespace AuroraStar\FileManager\Admin;

use AuroraStar\FileManager\Capabilities;
use AuroraStar\FileManager\Settings;

if (!defined('ABSPATH')) {
    exit;
}

final class Menu
{
    public const SLUG = 'aurora-star-filemanager';

    /**
     * 菜单图标：内联 SVG，避免 dashicons 名称/样式差异导致不显示。
     */
    public static function icon(): string
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="#a7aaad" d="M2 5.5A1.5 1.5 0 0 1 3.5 4h4L9 6h7.5A1.5 1.5 0 0 1 18 7.5v7A1.5 1.5 0 0 1 16.5 16h-13A1.5 1.5 0 0 1 2 14.5v-9z"/></svg>';

        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }
    public static function register(): void
    {
        add_menu_page(
            'Aurora Star 文件管理器',
            '文件管理器',
            Capabilities::MANAGE,
            self::SLUG,
            [self::class, 'render_dashboard'],
            self::icon(),
            58
        );

        add_submenu_page(
            self::SLUG,
            '控制面板',
            '控制面板',
            Capabilities::MANAGE,
            self::SLUG,
            [self::class, 'render_dashboard']
        );

        add_submenu_page(
            self::SLUG,
            '文件浏览',
            '文件浏览',
            Capabilities::VIEW,
            self::SLUG . '-files',
            [self::class, 'render_files']
        );

        add_submenu_page(
            self::SLUG,
            '下载条目',
            '下载条目',
            Capabilities::PUBLISH,
            'edit.php?post_type=asfm_download'
        );

        add_submenu_page(
            self::SLUG,
            '权限设置',
            '权限设置',
            Capabilities::MANAGE,
            self::SLUG . '-permissions',
            [self::class, 'render_permissions']
        );

        add_submenu_page(
            self::SLUG,
            '类型规则',
            '类型规则',
            Capabilities::MANAGE,
            self::SLUG . '-types',
            [self::class, 'render_types']
        );

        add_submenu_page(
            self::SLUG,
            '分享管理',
            '分享管理',
            Capabilities::SHARE,
            self::SLUG . '-shares',
            [self::class, 'render_shares']
        );

        add_submenu_page(
            self::SLUG,
            '下载记录',
            '下载记录',
            Capabilities::VIEW_AUDIT,
            self::SLUG . '-downloads',
            [self::class, 'render_downloads']
        );

        add_submenu_page(
            self::SLUG,
            '审计日志',
            '审计日志',
            Capabilities::VIEW_AUDIT,
            self::SLUG . '-audit',
            [self::class, 'render_audit']
        );

        add_submenu_page(
            self::SLUG,
            '设置',
            '设置',
            Capabilities::MANAGE,
            Settings::PAGE,
            [self::class, 'render_settings']
        );
    }

    public static function render_dashboard(): void
    {
        self::render('dashboard');
    }

    public static function render_files(): void
    {
        self::render('files');
    }

    public static function render_permissions(): void
    {
        self::render('permissions');
    }

    public static function render_types(): void
    {
        self::render('types');
    }

    public static function render_shares(): void
    {
        self::render('shares');
    }

    public static function render_downloads(): void
    {
        self::render('downloads');
    }

    public static function render_audit(): void
    {
        self::render('audit');
    }

    public static function render_settings(): void
    {
        self::render('settings');
    }

    private static function render(string $view): void
    {
        $path = ASFM_DIR . 'includes/Admin/Views/' . $view . '.php';

        if (!is_readable($path)) {
            wp_die(esc_html(sprintf('视图不存在：%s', $view)));
        }

        require $path;
    }
}
