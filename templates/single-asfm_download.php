<?php
/**
 * 单一下载条目模板（主题可覆盖）。
 *
 * 结构：标题 → 下载说明 → 文件截图 → 下载区（底部）。
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

use AuroraStar\FileManager\Cpt\DownloadPostType;
use AuroraStar\FileManager\PublicSite\Site;
use AuroraStar\FileManager\Services\Storage;

if (!defined('ABSPATH')) {
    exit;
}

get_header();

while (have_posts()) :
    the_post();

    $post_id   = (int) get_the_ID();
    $version   = (string) get_post_meta($post_id, '_asfm_version', true);
    $platforms = Site::platforms($post_id);
    $size      = (int) get_post_meta($post_id, '_asfm_size', true);
    $sha256    = (string) get_post_meta($post_id, '_asfm_sha256', true);
    $count     = (int) get_post_meta($post_id, '_asfm_download_count', true);
    $url       = Site::download_url($post_id);
    $mirrors   = Site::mirrors($post_id);
    $main_label = (string) (get_post_meta($post_id, '_asfm_main_label', true) ?: '本地下载');
    $shots     = Site::screenshots($post_id);
    $tags      = get_the_term_list($post_id, DownloadPostType::TAX_TAG, '', ' ');
    ?>
    <main class="asfm-front asfm-front--single">
        <article class="asfm-detail">
            <header class="asfm-detail__head">
                <h1><?php the_title(); ?></h1>
                <p class="asfm-detail__meta">
                    <?php if ($version !== '') : ?><span>v<?php echo esc_html($version); ?></span><?php endif; ?>
                    <?php foreach ($platforms as $platform) : ?>
                        <span class="asfm-pill"><?php echo esc_html($platform); ?></span>
                    <?php endforeach; ?>
                    <?php if ($size > 0) : ?><span><?php echo esc_html(Storage::format_bytes($size)); ?></span><?php endif; ?>
                    <span><?php echo esc_html(number_format_i18n($count)); ?> 次下载</span>
                    <span><?php echo esc_html(get_the_date()); ?></span>
                </p>
            </header>

            <section class="asfm-shots">
                    <h2 class="asfm-detail__section-title">文件截图</h2>
                    <div class="asfm-shots__grid">
                        <?php foreach ($shots as $shot) : ?>
                            <?php
                            $link_classes = (array) apply_filters('asfm_screenshot_link_classes', ['asfm-shot']);
                            ?>
                            <a class="<?php echo esc_attr(implode(' ', array_map('sanitize_html_class', $link_classes))); ?>"
                               href="<?php echo esc_url($shot); ?>"
                               data-asfm-lightbox data-full="<?php echo esc_url($shot); ?>">
                                <img src="<?php echo esc_url($shot); ?>" alt="<?php echo esc_attr(get_the_title($post_id)); ?>" loading="lazy">
                            </a>
                        <?php endforeach; ?>
                    </div>
                </section>

            <section class="asfm-detail__body">
                <h2 class="asfm-detail__section-title">下载说明</h2>
                <?php the_content(); ?>
            </section>

            <?php if ($shots !== []) : ?>
                
            <?php endif; ?>

            <?php if (is_string($tags) && $tags !== '') : ?>
                <footer class="asfm-detail__tags">标签：<?php echo wp_kses_post($tags); ?></footer>
            <?php endif; ?>

            <section class="asfm-downloadbox">
                <h2 class="asfm-detail__section-title">下载地址</h2>

                <div class="asfm-detail__actions">
                    <?php if ($url !== '') : ?>
                        <span class="asfm-dl-label"><?php echo esc_html($main_label); ?></span>
                        <a class="asfm-btn asfm-btn--primary asfm-btn--lg" href="<?php echo esc_url($url); ?>" rel="nofollow">下载</a>
                    <?php else : ?>
                        <span class="asfm-muted">暂无可下载文件</span>
                    <?php endif; ?>

                    <?php if ($sha256 !== '') : ?>
                        <span class="asfm-hash">SHA256：<code><?php echo esc_html($sha256); ?></code>
                            <button type="button" class="asfm-copy" data-copy="<?php echo esc_attr($sha256); ?>">复制</button>
                        </span>
                    <?php endif; ?>
                </div>

                <?php if ($mirrors !== []) : ?>
                    <div class="asfm-mirrors">
                        <h3>其他下载线路</h3>
                        <ul>
                            <?php foreach ($mirrors as $mirror) : ?>
                                <?php $mirror_url = Site::mirror_url($mirror); ?>
                                <li>
                                    <span class="asfm-mirrors__label"><?php echo esc_html((string) ($mirror['label'] ?? '线路')); ?></span>
                                    <?php if ($mirror_url !== '') : ?>
                                        <a class="asfm-btn asfm-btn--small" href="<?php echo esc_url($mirror_url); ?>"
                                           <?php echo (($mirror['kind'] ?? '') === 'external') ? 'target="_blank" rel="nofollow noopener"' : ''; ?>>
                                            下载
                                        </a>
                                    <?php endif; ?>
                                    <?php if (!empty($mirror['code'])) : ?>
                                        <span class="asfm-code">提取码：<code><?php echo esc_html((string) $mirror['code']); ?></code></span>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>
            </section>
        </article>
    </main>
    <?php
endwhile;

get_footer();
