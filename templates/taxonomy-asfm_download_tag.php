<?php
/**
 * 下载标签/分类归档模板（含面包屑）。
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

use AuroraStar\FileManager\Cpt\DownloadPostType;
use AuroraStar\FileManager\PublicSite\Site;

if (!defined('ABSPATH')) {
    exit;
}

$term = get_queried_object();
$slug = is_object($term) && isset($term->slug) ? (string) $term->slug : '';
$tax  = is_object($term) && isset($term->taxonomy) ? (string) $term->taxonomy : '';
$attr = $tax === DownloadPostType::TAX_CAT ? 'cat' : 'tag';

$crumbs = [
    [
        'label' => Site::title(),
        'url'   => (string) get_post_type_archive_link(DownloadPostType::POST_TYPE),
    ],
];

if (is_object($term) && $tax === DownloadPostType::TAX_CAT) {
    $ancestors = array_reverse(get_ancestors((int) $term->term_id, DownloadPostType::TAX_CAT, 'taxonomy'));

    foreach ($ancestors as $ancestor_id) {
        $ancestor = get_term((int) $ancestor_id, DownloadPostType::TAX_CAT);

        if (!is_object($ancestor) || is_wp_error($ancestor)) {
            continue;
        }

        $link = get_term_link($ancestor);

        if (is_wp_error($link)) {
            continue;
        }

        $crumbs[] = [
            'label' => (string) $ancestor->name,
            'url'   => (string) $link,
        ];
    }
}

$crumbs[] = [
    'label' => is_object($term) && isset($term->name) ? (string) $term->name : '下载标签',
    'url'   => '',
];

get_header();
?>
<main class="asfm-front asfm-front--archive">
    <nav class="asfm-crumbs" aria-label="面包屑">
        <?php foreach ($crumbs as $index => $crumb) : ?>
            <?php if ($index > 0) : ?><span class="asfm-crumbs__sep">/</span><?php endif; ?>
            <?php if ($crumb['url'] !== '' && $index < count($crumbs) - 1) : ?>
                <a href="<?php echo esc_url($crumb['url']); ?>"><?php echo esc_html($crumb['label']); ?></a>
            <?php else : ?>
                <span class="asfm-crumbs__current"><?php echo esc_html($crumb['label']); ?></span>
            <?php endif; ?>
        <?php endforeach; ?>
    </nav>

    <header class="asfm-front__head">
        <h1><?php echo esc_html(is_object($term) && isset($term->name) ? (string) $term->name : '下载标签'); ?></h1>
        <?php if (is_object($term) && !empty($term->description)) : ?>
            <p><?php echo esc_html((string) $term->description); ?></p>
        <?php endif; ?>
    </header>

    <?php echo do_shortcode(sprintf('[asfm_downloads %s="%s"]', $attr, esc_attr($slug))); ?>
</main>
<?php
get_footer();
