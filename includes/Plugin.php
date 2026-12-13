<?php
/**
 * 插件主类：注册钩子。
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

namespace AuroraStar\FileManager;

use AuroraStar\FileManager\Admin\Assets;
use AuroraStar\FileManager\Admin\Menu;
use AuroraStar\FileManager\Cpt\DownloadPostType;
use AuroraStar\FileManager\Cpt\MetaBox;
use AuroraStar\FileManager\Cpt\PlatformCategories;
use AuroraStar\FileManager\PublicSite\Site;
use AuroraStar\FileManager\Rest\DownloadController;
use AuroraStar\FileManager\Rest\RatingController;
use AuroraStar\FileManager\Rest\FileOpsController;
use AuroraStar\FileManager\Rest\FilesController;
use AuroraStar\FileManager\Rest\ShareController;
use AuroraStar\FileManager\Rest\UploadController;

if (!defined('ABSPATH')) {
    exit;
}

final class Plugin
{
    private static ?self $instance = null;

    public static function instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    private function __construct()
    {
    }

    public function boot(): void
    {
        add_action('init', [$this, 'load_textdomain']);
        add_action('init', [DownloadPostType::class, 'register'], 5);
        add_action('init', [DownloadPostType::class, 'register_taxonomies'], 5);
        add_action('init', [$this, 'maybe_flush_rewrite']);
        add_filter('comments_open', [$this, 'comments_open'], 10, 2);
        add_action('rest_api_init', [FilesController::class, 'register_routes']);
        add_action('rest_api_init', [FileOpsController::class, 'register_routes']);
        add_action('rest_api_init', [UploadController::class, 'register_routes']);
        add_action('rest_api_init', [DownloadController::class, 'register_routes']);
        add_action('rest_api_init', [RatingController::class, 'register_routes']);
        add_action('admin_post_asfm_download', [DownloadController::class, 'stream']);
        add_action('admin_post_nopriv_asfm_download', [DownloadController::class, 'stream']);
        add_action('admin_post_asfm_create_share', [ShareController::class, 'handle_create']);
        add_action('admin_post_asfm_revoke_share', [ShareController::class, 'handle_revoke']);
        add_action('admin_post_asfm_share_download', [ShareController::class, 'handle_download']);
        add_action('admin_post_nopriv_asfm_share_download', [ShareController::class, 'handle_download']);

        Site::boot();

        if (is_admin()) {
            add_action('admin_menu', [Menu::class, 'register']);
            add_action('admin_init', [Settings::class, 'register']);
            add_action('admin_enqueue_scripts', [Assets::class, 'enqueue']);
            add_action('admin_notices', [$this, 'admin_notices']);
            add_filter('plugin_action_links_' . ASFM_BASENAME, [$this, 'action_links']);

            DownloadPostType::register_admin_hooks();
            MetaBox::register();
            add_action('save_post_' . DownloadPostType::POST_TYPE, [PlatformCategories::class, 'sync'], 20);
        }
    }

    public function comments_open($open, $post_id)
    {
        if (get_post_type((int) $post_id) === DownloadPostType::POST_TYPE) {
            return true;
        }

        return $open;
    }

    public function load_textdomain(): void
    {
        load_plugin_textdomain('aurora-star-filemanager', false, dirname(ASFM_BASENAME) . '/languages');
    }

    public function maybe_flush_rewrite(): void
    {
        if (!get_transient('asfm_flush_rewrite')) {
            return;
        }

        delete_transient('asfm_flush_rewrite');
        flush_rewrite_rules(false);
    }

    /**
     * 数据表缺失或缺依赖时给出提示。
     */
    public function admin_notices(): void
    {
        if (!current_user_can(Capabilities::MANAGE)) {
            return;
        }

        $missing = DB\Schema::missing();

        if ($missing === []) {
            return;
        }

        printf(
            '<div class="notice notice-error"><p>%s</p></div>',
            esc_html(
                sprintf(
                    'Aurora Star 文件管理器：数据表缺失（%s）。请停用后重新启用插件，或重新运行升级。',
                    implode(', ', $missing)
                )
            )
        );
    }

    /**
     * @param string[] $links 插件列表操作链接。
     * @return string[]
     */
    public function action_links(array $links): array
    {
        $url = admin_url('admin.php?page=' . Settings::PAGE);

        array_unshift(
            $links,
            sprintf('<a href="%s">%s</a>', esc_url($url), esc_html__('设置', 'aurora-star-filemanager'))
        );

        return $links;
    }
}
