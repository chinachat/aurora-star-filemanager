<?php
/**
 * 下载标签/分类归档模板。
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

$term = get_queried_object();
$slug = is_object($term) && isset($term->slug) ? (string) $term->slug : '';
$tax  = is_object($term) && isset($term->taxonomy) ? (string) $term->taxonomy : '';
$attr = $tax === 'asfm_download_cat' ? 'cat' : 'tag';

get_header();
?>
<main class="asfm-front asfm-front--archive">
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
