<?php
/**
 * 下载站归档模板（下载中心首页）。
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

use AuroraStar\FileManager\Platforms;
use AuroraStar\FileManager\PublicSite\Site;
use AuroraStar\FileManager\Settings;

if (!defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.Security.NonceVerification.Recommended
$platform = isset($_GET['platform']) ? sanitize_text_field((string) wp_unslash($_GET['platform'])) : '';
$search   = isset($_GET['s']) ? sanitize_text_field((string) wp_unslash($_GET['s'])) : '';
// phpcs:enable

$front       = Settings::all();
$subtitle    = (string) ($front['front_subtitle'] ?? '');
$archive_url = (string) get_post_type_archive_link('asfm_download');
$search_args = $search !== '' ? ['s' => $search] : [];
$all_url     = add_query_arg($search_args, $archive_url);
$platforms   = Platforms::map();
$home_width  = min(1920, max(640, (int) ($front['front_max_width'] ?? 1200)));

get_header();
?>
<main class="asfm-front asfm-front--archive asfm-home" style="<?php echo esc_attr('--asfm-home-content-width:' . $home_width . 'px;'); ?>">
    <section class="asfm-home-hero">
        <div class="asfm-home-hero__inner">
            <p class="asfm-home-hero__eyebrow">AURORA STAR · DOWNLOADS</p>
            <h1><?php echo esc_html(Site::title()); ?></h1>

            <?php if ($subtitle !== '') : ?>
                <p class="asfm-home-hero__subtitle"><?php echo esc_html($subtitle); ?></p>
            <?php endif; ?>

            <form class="asfm-home-search" method="get" action="<?php echo esc_url($archive_url); ?>">
                <label class="screen-reader-text" for="asfm-home-search-input">搜索下载</label>
                <input id="asfm-home-search-input" type="search" name="s" value="<?php echo esc_attr($search); ?>" placeholder="搜索软件、驱动、素材…">
                <?php if ($platform !== '') : ?>
                    <input type="hidden" name="platform" value="<?php echo esc_attr($platform); ?>">
                <?php endif; ?>
                <button type="submit">搜索</button>
            </form>

            <div class="asfm-platform-tabs" role="group" aria-label="按平台筛选">
                <a class="asfm-platform-tab<?php echo $platform === '' ? ' is-active' : ''; ?>" href="<?php echo esc_url($all_url); ?>">全部平台</a>

                <?php foreach ($platforms as $value => $label) : ?>
                    <?php $tab_url = add_query_arg(array_merge($search_args, ['platform' => $value]), $archive_url); ?>
                    <a class="asfm-platform-tab<?php echo $platform === $value ? ' is-active' : ''; ?>" href="<?php echo esc_url($tab_url); ?>"><?php echo esc_html($label); ?></a>
                <?php endforeach; ?>
            </div>

            <span class="asfm-home-hero__art" aria-hidden="true">↓</span>
        </div>
    </section>

    <div class="asfm-home-content">
        <?php
        echo do_shortcode(
            sprintf(
                '[asfm_downloads groupby="cat" platform="%s" search="%s"]',
                esc_attr($platform),
                esc_attr($search)
            )
        );
        ?>
    </div>
</main>
<?php
get_footer();
