<?php
/**
 * 前台下载站：模板、列表、单页、短代码、结构化数据。
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

namespace AuroraStar\FileManager\PublicSite;

use AuroraStar\FileManager\Cpt\DownloadPostType;
use AuroraStar\FileManager\CategoryOrder;
use AuroraStar\FileManager\Platforms;
use AuroraStar\FileManager\Settings;
use AuroraStar\FileManager\Services\Downloader;
use AuroraStar\FileManager\Services\Storage;

if (!defined('ABSPATH')) {
    exit;
}

final class Site
{
    public static function boot(): void
    {
        add_filter('template_include', [self::class, 'template']);
        add_action('wp_enqueue_scripts', [self::class, 'assets']);
        add_shortcode('asfm_downloads', [self::class, 'shortcode']);
        add_action('wp_head', [self::class, 'jsonld']);
        add_filter('comments_template', [self::class, 'comments_template']);
        add_filter('pre_get_document_title', [self::class, 'document_title']);
    }
    /**
     * 下载站名称（来自后台「下载站标题」设置）。
     */
    public static function title(): string
    {
        $title = trim((string) Settings::get('front_title', ''));

        return $title !== '' ? $title : '下载中心';
    }

    /**
     * 是否将下载中心作为站点首页展示。
     */
    public static function homepage_enabled(): bool
    {
        return (bool) Settings::get('homepage_downloads', false);
    }

    /**
     * 下载站相关页面的浏览器标题：页面名称 - 站点名称。
     *
     * 聚合页使用后台设置的下载站标题（默认「下载中心」），
     * 详情页使用软件名称，分类/标签页使用分类名称，后缀取后台「站点标题」。
     *
     * @param string $title 默认标题。
     */
    public static function document_title(string $title): string
    {
        $site_name = trim((string) get_bloginfo('name'));
        $suffix    = $site_name !== '' ? ' - ' . $site_name : '';

        if (is_post_type_archive(DownloadPostType::POST_TYPE) || (self::homepage_enabled() && is_front_page())) {
            return self::title() . $suffix;
        }

        if (is_tax(DownloadPostType::TAX_CAT) || is_tax(DownloadPostType::TAX_TAG)) {
            $term = get_queried_object();

            if (is_object($term) && isset($term->name)) {
                return (string) $term->name . $suffix;
            }

            return self::title() . $suffix;
        }

        if (is_singular(DownloadPostType::POST_TYPE)) {
            $name = get_the_title();

            return $name !== '' ? $name . $suffix : self::title() . $suffix;
        }

        return $title;
    }
    /**
     * 下载条目使用插件内的评论区模板。
     */
    public static function comments_template(string $template): string
    {
        if (is_singular(DownloadPostType::POST_TYPE)) {
            $custom = ASFM_DIR . 'templates/comments.php';

            if (is_readable($custom)) {
                return $custom;
            }
        }

        return $template;
    }


    /**
     * 主题可覆盖：主题目录下放同名模板即可。
     */
    public static function template(string $template): string
    {
        $candidates = [];

        if (self::homepage_enabled() && is_front_page()) {
            $candidates = ['archive-asfm_download.php'];
        } elseif (is_singular(DownloadPostType::POST_TYPE)) {
            $candidates = ['single-asfm_download.php'];
        } elseif (is_post_type_archive(DownloadPostType::POST_TYPE)) {
            $candidates = ['archive-asfm_download.php'];
        } elseif (is_tax(DownloadPostType::TAX_TAG) || is_tax(DownloadPostType::TAX_CAT)) {
            $candidates = ['taxonomy-asfm_download_tag.php', 'archive-asfm_download.php'];
        }

        foreach ($candidates as $name) {
            $found = locate_template($name);

            if ($found !== '') {
                return $found;
            }

            $plugin = ASFM_DIR . 'templates/' . $name;

            if (is_readable($plugin)) {
                return $plugin;
            }
        }

        return $template;
    }

    public static function assets(): void
    {
        if (!(self::homepage_enabled() && is_front_page())
            && !is_singular(DownloadPostType::POST_TYPE)
            && !is_post_type_archive(DownloadPostType::POST_TYPE)
            && !is_tax(DownloadPostType::TAX_TAG)
            && !is_tax(DownloadPostType::TAX_CAT)
            && !is_page()) {
            return;
        }

        wp_enqueue_style('asfm-frontend', ASFM_URL . 'assets/css/frontend.css', [], ASFM_VERSION);

        $is_download_single = is_singular(DownloadPostType::POST_TYPE);
        $is_download_home   = is_post_type_archive(DownloadPostType::POST_TYPE) || (self::homepage_enabled() && is_front_page());
        $load_single_script = $is_download_single && apply_filters('asfm_lightbox_enabled', true);

        if ($load_single_script || $is_download_home) {
            wp_enqueue_script(
                'asfm-frontend',
                ASFM_URL . 'assets/js/frontend.js',
                [],
                ASFM_VERSION,
                true
            );

            if ($is_download_single) {
                wp_localize_script(
                    'asfm-frontend',
                    'asfmFront',
                    ['restUrl' => esc_url_raw(rest_url('aurora-star-filemanager/v1'))]
                );
            }
        }
    }

    /**
     * [asfm_downloads tag="" cat="" platform="" per_page="12" orderby="date"]
     *
     * @param array<string, string>|string $atts 短代码属性。
     */
    public static function shortcode($atts = []): string
    {
        $atts = shortcode_atts(
            [
                'tag'       => '',
                'cat'       => '',
                'platform'  => '',
                'per_page'  => '12',
                'orderby'   => 'date',
                'search'    => '',
                'groupby'   => '',
            ],
            $atts,
            'asfm_downloads'
        );

        if ($atts['groupby'] === 'cat') {
            return self::categories_output($atts);
        }

        $paged = max(1, (int) get_query_var('paged'), (int) get_query_var('page'));

        $args = [
            'post_type'      => DownloadPostType::POST_TYPE,
            'post_status'    => 'publish',
            'posts_per_page' => max(1, min(60, (int) $atts['per_page'])),
            'paged'          => $paged,
            'orderby'        => $atts['orderby'] === 'downloads' ? 'meta_value_num' : 'date',
            'order'          => 'DESC',
            'meta_key'       => $atts['orderby'] === 'downloads' ? '_asfm_download_count' : '',
        ];

        $tax_query = [];

        if ($atts['tag'] !== '') {
            $tax_query[] = ['taxonomy' => DownloadPostType::TAX_TAG, 'field' => 'slug', 'terms' => array_map('sanitize_title', explode(',', $atts['tag']))];
        }

        if ($atts['cat'] !== '') {
            $tax_query[] = ['taxonomy' => DownloadPostType::TAX_CAT, 'field' => 'slug', 'terms' => array_map('sanitize_title', explode(',', $atts['cat']))];
        }

        if ($tax_query !== []) {
            $args['tax_query'] = $tax_query;
        }

        if ($atts['platform'] !== '') {
            $args['meta_query'] = [
                ['key' => '_asfm_platform', 'value' => sanitize_text_field($atts['platform']), 'compare' => 'LIKE'],
            ];
        }

        if ($atts['search'] !== '') {
            $args['s'] = sanitize_text_field($atts['search']);
        }

        $query = new \WP_Query($args);

        ob_start();
        echo '<div class="asfm-front">';

        if ($query->have_posts()) {
            echo '<div class="asfm-grid">';

            while ($query->have_posts()) {
                $query->the_post();
                self::card((int) get_the_ID());
            }

            echo '</div>';
            echo '<div class="asfm-front__pager">';
            echo wp_kses_post(
                paginate_links(
                    [
                        'total'   => (int) $query->max_num_pages,
                        'current' => $paged,
                        'type'    => 'plain',
                    ]
                )
            );
            echo '</div>';
        } else {
            echo '<p class="asfm-front__empty">暂无下载内容。</p>';
        }

        wp_reset_postdata();
        echo '</div>';

        return (string) ob_get_clean();
    }

    private static function categories_output(array $atts): string
    {
        $terms = CategoryOrder::top_terms(true);

        ob_start();
        echo '<div class="asfm-front asfm-front--home">';

        if ($terms === []) {
            echo '<p class="asfm-front__empty">还没有分类，先在「下载条目 → 下载分类」里建一个。</p>';
            echo '</div>';

            return (string) ob_get_clean();
        }

        $sections = [];
        $total_downloads = 0;

        foreach ($terms as $term) {
            $args = [
                'post_type'      => DownloadPostType::POST_TYPE,
                'post_status'    => 'publish',
                'posts_per_page' => 12,
                'tax_query'      => [
                    ['taxonomy' => DownloadPostType::TAX_CAT, 'field' => 'term_id', 'terms' => [(int) $term->term_id]],
                ],
            ];

            if ($atts['platform'] !== '') {
                $args['meta_query'] = [
                    ['key' => '_asfm_platform', 'value' => sanitize_text_field($atts['platform']), 'compare' => 'LIKE'],
                ];
            }

            if ($atts['search'] !== '') {
                $args['s'] = sanitize_text_field($atts['search']);
            }

            $query = new \WP_Query($args);

            if (!$query->have_posts()) {
                wp_reset_postdata();
                continue;
            }

            $children = get_terms(
                [
                    'taxonomy'   => DownloadPostType::TAX_CAT,
                    'parent'     => (int) $term->term_id,
                    'hide_empty' => false,
                ]
            );

            $sections[] = [
                'term'     => $term,
                'query'    => $query,
                'total'    => (int) $query->found_posts,
                'children' => $children,
            ];

            $total_downloads += (int) $query->found_posts;
        }

        if ($sections === []) {
            echo '<p class="asfm-front__empty">没有找到符合条件的下载，换个关键词或平台试试。</p>';
            echo '</div>';

            return (string) ob_get_clean();
        }

        echo '<nav class="asfm-home-cats" aria-label="大分类导航">';
        echo '<span class="asfm-home-cats__label">全部分类</span>';
        echo '<div class="asfm-home-cats__list">';

        foreach ($sections as $index => $section) {
            $term = $section['term'];
            $tone = ($index % 4) + 1;

            echo '<a class="asfm-home-cats__item' . ($index === 0 ? ' is-active' : '') . '" href="#' . esc_attr('asfm-cat-' . (int) $term->term_id) . '">';
            echo '<span class="asfm-cat-num asfm-cat-num--' . (int) $tone . '" aria-hidden="true">' . esc_html(sprintf('%02d', $index + 1)) . '</span>';
            echo '<span class="asfm-home-cats__name">' . esc_html((string) $term->name) . '</span>';
            echo '</a>';
        }

        echo '</div>';
        echo '<span class="asfm-home-cats__meta">' . esc_html(sprintf('共 %d 个大分类 · %s 个下载', count($sections), number_format_i18n($total_downloads))) . '</span>';
        echo '</nav>';

        foreach ($sections as $index => $section) {
            $term = $section['term'];
            $query = $section['query'];
            $children = $section['children'];
            $tone = ($index % 4) + 1;

            echo '<section class="asfm-cat asfm-cat--tone-' . (int) $tone . '" id="' . esc_attr('asfm-cat-' . (int) $term->term_id) . '">';
            echo '<header class="asfm-cat__head">';
            echo '<span class="asfm-cat__badge" aria-hidden="true">' . esc_html(sprintf('%02d', $index + 1)) . '</span>';
            echo '<div class="asfm-cat__intro">';
            echo '<h2 class="asfm-cat__title">' . esc_html((string) $term->name) . '</h2>';
            echo '<p class="asfm-cat__count">' . esc_html(sprintf('共 %s 个下载', number_format_i18n((int) $section['total']))) . '</p>';

            if (!empty($term->description)) {
                echo '<p class="asfm-cat__desc">' . esc_html((string) $term->description) . '</p>';
            }

            echo '</div>';
            echo '<div class="asfm-cat__tools">';

            if (!is_wp_error($children) && is_array($children) && $children !== []) {
                echo '<div class="asfm-subcats">';

                foreach ($children as $child) {
                    $link = get_term_link($child);

                    if (is_wp_error($link)) {
                        continue;
                    }

                    echo '<a class="asfm-subcat" href="' . esc_url($link) . '">' . esc_html((string) $child->name) . '</a>';
                }

                echo '</div>';
            }

            $all_link = get_term_link($term);

            if (!is_wp_error($all_link)) {
                echo '<a class="asfm-cat__more" href="' . esc_url($all_link) . '">查看全部 →</a>';
            }

            echo '</div>';
            echo '</header>';
            echo '<div class="asfm-grid">';

            while ($query->have_posts()) {
                $query->the_post();
                self::card((int) get_the_ID());
            }

            echo '</div></section>';
            wp_reset_postdata();
        }

        echo '</div>';

        return (string) ob_get_clean();
    }
    public static function card(int $post_id): void
    {
        $version   = (string) get_post_meta($post_id, '_asfm_version', true);
        $platforms = self::platforms($post_id);
        $size      = (int) get_post_meta($post_id, '_asfm_size', true);
        $count     = (int) get_post_meta($post_id, '_asfm_download_count', true);

        $desc = wp_strip_all_tags((string) get_the_excerpt($post_id));

        if (function_exists('mb_substr')) {
            if (mb_strlen($desc) > 25) {
                $desc = mb_substr($desc, 0, 25) . '…';
            }
        } elseif (strlen($desc) > 50) {
            $desc = substr($desc, 0, 50) . '…';
        }

        $child_cat = null;
        $cats      = get_the_terms($post_id, DownloadPostType::TAX_CAT);

        if (is_array($cats)) {
            foreach ($cats as $cat) {
                if ((int) $cat->parent !== 0) {
                    $child_cat = $cat;
                    break;
                }
            }
        }

        $tags = get_the_terms($post_id, DownloadPostType::TAX_TAG);
        $shots = self::screenshots($post_id);
        $bg    = (string) ($shots[0] ?? '');

        $bg_opacity = max(0, min(100, (int) Settings::get('card_bg_opacity', 40))) / 100;
        $bg_style   = 'background-image:url("' . esc_url($bg) . '");opacity:' . $bg_opacity;
        $mask_opacity = max(0, min(100, (int) Settings::get('card_mask_opacity', 80))) / 100;
        ?>
        <article class="asfm-card-front<?php echo $bg !== '' ? ' has-shot-bg' : ''; ?>">
            <?php if ($bg !== '') : ?>
                <span class="asfm-card-front__bg"
                      style="<?php echo esc_attr($bg_style); ?>"
                      aria-hidden="true"></span>
                <span class="asfm-card-front__mask"
                      style="<?php echo esc_attr('opacity:' . $mask_opacity); ?>"
                      aria-hidden="true"></span>
            <?php endif; ?>
            <div class="asfm-card-front__top">
                <span class="asfm-card-front__pills">
                    <?php foreach ($platforms as $platform) : ?>
                        <span class="asfm-pill"><?php echo esc_html($platform); ?></span>
                    <?php endforeach; ?>
                </span>
            </div>

            <h2 class="asfm-card-front__title">
                <a href="<?php echo esc_url((string) get_permalink($post_id)); ?>"><?php echo esc_html(get_the_title($post_id)); ?></a>
            </h2>

            <?php if ($desc !== '') : ?>
                <p class="asfm-card-front__desc"><?php echo esc_html($desc); ?></p>
            <?php endif; ?>

            <?php if ($child_cat !== null) : ?>
                <?php $cat_link = get_term_link($child_cat); ?>
                <?php if (!is_wp_error($cat_link)) : ?>
                    <p class="asfm-card-front__subcat">
                        <span>子分类</span>
                        <a href="<?php echo esc_url((string) $cat_link); ?>"><?php echo esc_html((string) $child_cat->name); ?></a>
                    </p>
                <?php endif; ?>
            <?php endif; ?>

            <?php if (is_array($tags) && $tags !== []) : ?>
                <div class="asfm-card-front__tags">
                    <span>标签</span>
                    <?php foreach ($tags as $tag) : ?>
                        <?php $tag_link = get_term_link($tag); ?>
                        <?php if (!is_wp_error($tag_link)) : ?>
                            <a class="asfm-tag-pill" href="<?php echo esc_url((string) $tag_link); ?>">#<?php echo esc_html((string) $tag->name); ?></a>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="asfm-card-front__stats">
                <?php if ($version !== '') : ?>
                    <div class="asfm-stat">
                        <span class="asfm-stat__label">版本</span>
                        <strong class="asfm-stat__value">v<?php echo esc_html($version); ?></strong>
                    </div>
                <?php endif; ?>

                <?php if ($size > 0) : ?>
                    <div class="asfm-stat">
                        <span class="asfm-stat__label">文件大小</span>
                        <strong class="asfm-stat__value"><?php echo esc_html(Storage::format_bytes($size)); ?></strong>
                    </div>
                <?php endif; ?>

                <div class="asfm-stat">
                    <span class="asfm-stat__label">下载次数</span>
                    <strong class="asfm-stat__value"><?php echo esc_html(number_format_i18n($count)); ?> 次</strong>
                </div>
            </div>

            <a class="asfm-btn asfm-btn--primary" href="<?php echo esc_url((string) get_permalink($post_id)); ?>">查看详情</a>
        </article>
        <?php
    }
    /**
     * @return string[]
     */
    public static function platforms(int $post_id): array
    {
        $platforms = get_post_meta($post_id, '_asfm_platform', true);

        if (!is_array($platforms)) {
            return [];
        }

        return array_map(static fn($key): string => Platforms::label((string) $key), $platforms);
    }

    /**
     * @return array<int, array<string, string>>
     */
    public static function mirrors(int $post_id): array
    {
        $mirrors = get_post_meta($post_id, '_asfm_mirrors', true);

        return is_array($mirrors) ? $mirrors : [];
    }

    /**
     * 主下载链接（匿名令牌，2 小时）。
     */
    /**
     * 截图 URL 列表（兼容附件 ID 与旧 URL）。
     *
     * @return string[]
     */
    public static function screenshots(int $post_id): array
    {
        $raw = get_post_meta($post_id, '_asfm_screenshots', true);

        if (!is_array($raw)) {
            return [];
        }

        $urls = [];

        foreach ($raw as $value) {
            if (is_numeric($value)) {
                $url = wp_get_attachment_image_url((int) $value, 'large');
            } else {
                $url = esc_url_raw((string) $value);
            }

            if (is_string($url) && preg_match('#^https?://#i', $url) === 1) {
                $urls[] = $url;
            }
        }

        return array_values(array_unique($urls));
    }


    public static function download_url(int $post_id): string
    {
        $file_id = (int) get_post_meta($post_id, '_asfm_file_id', true);

        if ($file_id <= 0) {
            return '';
        }

        $token = Downloader::create_token($file_id, 7200);

        if (is_wp_error($token)) {
            return '';
        }

        return admin_url('admin-post.php?action=asfm_download&token=' . rawurlencode($token));
    }

    public static function mirror_url(array $mirror): string
    {
        if (($mirror['kind'] ?? '') === 'internal') {
            $file_id = (int) ($mirror['file_id'] ?? 0);
            $token   = Downloader::create_token($file_id, 7200);

            return is_wp_error($token) ? '' : admin_url('admin-post.php?action=asfm_download&token=' . rawurlencode($token));
        }

        $url = (string) ($mirror['url'] ?? '');

        return preg_match('#^https?://#i', $url) === 1 ? $url : '';
    }

    public static function jsonld(): void
    {
        if (!is_singular(DownloadPostType::POST_TYPE)) {
            return;
        }

        $post_id = (int) get_the_ID();
        $size    = (int) get_post_meta($post_id, '_asfm_size', true);
        $version = (string) get_post_meta($post_id, '_asfm_version', true);
        $url     = self::download_url($post_id);
        $plats   = self::platforms($post_id);

        $data = [
            '@context'         => 'https://schema.org',
            '@type'            => 'SoftwareApplication',
            'name'             => get_the_title($post_id),
            'softwareVersion'  => $version,
            'operatingSystem'  => implode(', ', $plats),
            'fileSize'         => $size > 0 ? (string) $size : '',
            'downloadUrl'      => $url,
            'datePublished'    => get_the_date('c', $post_id),
        ];

        echo '<script type="application/ld+json">' . wp_json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . '</script>';
    }
}
