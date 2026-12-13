<?php
/**
 * 下载条目：自定义文章类型与分类法。
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

namespace AuroraStar\FileManager\Cpt;

if (!defined('ABSPATH')) {
    exit;
}

final class DownloadPostType
{
    public const POST_TYPE = 'asfm_download';
    public const TAX_CAT   = 'asfm_download_cat';
    public const TAX_TAG   = 'asfm_download_tag';

    public static function register(): void
    {
        $labels = [
            'name'               => '下载条目',
            'singular_name'      => '下载条目',
            'add_new'            => '新建下载',
            'add_new_item'       => '新建下载条目',
            'edit_item'          => '编辑下载条目',
            'new_item'           => '新下载条目',
            'view_item'          => '查看下载页',
            'search_items'       => '搜索下载条目',
            'not_found'          => '还没有下载条目',
            'not_found_in_trash' => '回收站里没有下载条目',
            'all_items'          => '全部下载条目',
            'menu_name'          => '下载条目',
        ];

        register_post_type(
            self::POST_TYPE,
            [
                'labels'             => $labels,
                'public'             => true,
                'has_archive'        => 'downloads',
                'rewrite'            => ['slug' => 'download', 'with_front' => false],
                'menu_icon'          => 'dashicons-download',
                'supports'           => ['title', 'editor', 'excerpt', 'thumbnail', 'revisions', 'comments'],
                'show_in_rest'       => true,
                'rest_base'          => 'downloads',
                'capability_type'    => 'post',
                'map_meta_cap'       => true,
                'menu_position'      => 59,
            ]
        );
    }

    public static function register_taxonomies(): void
    {
        register_taxonomy(
            self::TAX_TAG,
            [self::POST_TYPE],
            [
                'labels'            => [
                    'name'          => '下载标签',
                    'singular_name' => '下载标签',
                    'search_items'  => '搜索标签',
                    'all_items'     => '全部标签',
                    'edit_item'     => '编辑标签',
                    'add_new_item'  => '新建标签',
                ],
                'public'            => true,
                'hierarchical'      => false,
                'show_admin_column' => true,
                'show_in_rest'      => true,
                'rewrite'           => ['slug' => 'download-tag', 'with_front' => false],
            ]
        );

        register_taxonomy(
            self::TAX_CAT,
            [self::POST_TYPE],
            [
                'labels'            => [
                    'name'          => '下载分类',
                    'singular_name' => '下载分类',
                    'search_items'  => '搜索分类',
                    'all_items'     => '全部分类',
                    'edit_item'     => '编辑分类',
                    'add_new_item'  => '新建分类',
                ],
                'public'            => true,
                'hierarchical'      => true,
                'show_admin_column' => true,
                'show_in_rest'      => true,
                'rewrite'           => ['slug' => 'download-category', 'with_front' => false],
            ]
        );
    }

    public static function register_admin_hooks(): void
    {
        add_filter('manage_' . self::POST_TYPE . '_posts_columns', [self::class, 'columns']);
        add_action('manage_' . self::POST_TYPE . '_posts_custom_column', [self::class, 'render_column'], 10, 2);
    }

    /**
     * @param array<string, string> $columns 原列。
     * @return array<string, string>
     */
    public static function columns(array $columns): array
    {
        $new = [];

        foreach ($columns as $key => $label) {
            if ($key === 'date') {
                $new['asfm_size']      = '文件大小';
                $new['asfm_version']   = '版本';
                $new['asfm_platform']  = '平台';
                $new['asfm_downloads'] = '下载次数';
            }

            $new[$key] = $label;
        }

        return $new;
    }

    public static function render_column(string $column, int $post_id): void
    {
        switch ($column) {
            case 'asfm_size':
                $bytes = (int) get_post_meta($post_id, '_asfm_size', true);
                echo $bytes > 0 ? esc_html(self::format_bytes($bytes)) : '—';
                break;

            case 'asfm_version':
                echo esc_html((string) (get_post_meta($post_id, '_asfm_version', true) ?: '—'));
                break;

            case 'asfm_platform':
                $platforms = get_post_meta($post_id, '_asfm_platform', true);
                $platforms = is_array($platforms) ? $platforms : [];
                echo $platforms === [] ? '—' : esc_html(implode(' / ', array_map('sanitize_text_field', $platforms)));
                break;

            case 'asfm_downloads':
                echo esc_html(number_format_i18n((int) get_post_meta($post_id, '_asfm_download_count', true)));
                break;
        }
    }

    public static function format_bytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes . ' B';
        }

        $units = ['KB', 'MB', 'GB', 'TB'];
        $value = $bytes / 1024;
        $unit  = 0;

        while ($value >= 1024 && $unit < count($units) - 1) {
            $value /= 1024;
            $unit++;
        }

        return number_format($value, 1) . ' ' . $units[$unit];
    }
}
