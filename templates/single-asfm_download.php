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
        <?php
        $crumb_terms = get_the_terms($post_id, DownloadPostType::TAX_CAT);
        $crumb_term  = null;

        if (is_array($crumb_terms)) {
            foreach ($crumb_terms as $term_item) {
                if ($crumb_term === null || count(get_ancestors((int) $term_item->term_id, DownloadPostType::TAX_CAT, 'taxonomy')) > count(get_ancestors((int) $crumb_term->term_id, DownloadPostType::TAX_CAT, 'taxonomy'))) {
                    $crumb_term = $term_item;
                }
            }
        }

        $crumbs = [
            ['label' => '下载中心', 'url' => (string) get_post_type_archive_link(DownloadPostType::POST_TYPE)],
        ];

        if ($crumb_term !== null) {
            $ancestors = array_reverse(get_ancestors((int) $crumb_term->term_id, DownloadPostType::TAX_CAT, 'taxonomy'));

            foreach ($ancestors as $ancestor_id) {
                $ancestor = get_term((int) $ancestor_id, DownloadPostType::TAX_CAT);

                if (is_object($ancestor) && !is_wp_error($ancestor)) {
                    $ancestor_link = get_term_link($ancestor);

                    if (!is_wp_error($ancestor_link)) {
                        $crumbs[] = ['label' => (string) $ancestor->name, 'url' => (string) $ancestor_link];
                    }
                }
            }

            $term_link = get_term_link($crumb_term);

            if (!is_wp_error($term_link)) {
                $crumbs[] = ['label' => (string) $crumb_term->name, 'url' => (string) $term_link];
            }
        }

        $crumbs[] = ['label' => get_the_title($post_id), 'url' => ''];
        ?>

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
        <article class="asfm-detail">
            <header class="asfm-detail__head">
                <h1><?php the_title(); ?></h1>
                                <ul class="asfm-detail__facts">
                    <?php if ($version !== '') : ?>
                        <li><span class="asfm-fact__label">版本</span><strong>v<?php echo esc_html($version); ?></strong></li>
                    <?php endif; ?>
                    <?php if ($size > 0) : ?>
                        <li><span class="asfm-fact__label">文件大小</span><strong><?php echo esc_html(Storage::format_bytes($size)); ?></strong></li>
                    <?php endif; ?>
                    <?php if ($platforms !== []) : ?>
                        <li>
                            <span class="asfm-fact__label">运行平台</span>
                            <span class="asfm-fact__pills">
                                <?php foreach ($platforms as $platform) : ?>
                                    <span class="asfm-pill"><?php echo esc_html($platform); ?></span>
                                <?php endforeach; ?>
                            </span>
                        </li>
                    <?php endif; ?>
                    <li><span class="asfm-fact__label">下载次数</span><strong><?php echo esc_html(number_format_i18n($count)); ?> 次</strong></li>
                    <li><span class="asfm-fact__label">更新时间</span><strong><?php echo esc_html(get_the_modified_date()); ?></strong></li>
                </ul>
            </header>

                            <section class="asfm-shots" data-asfm-slider>
                    <h2 class="asfm-detail__section-title">文件截图</h2>

                    <div class="asfm-shots__viewport">
                        <div class="asfm-shots__track">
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
                    </div>

                    <div class="asfm-shots__nav">
                        <button type="button" class="asfm-shots__prev" aria-label="上一张截图">‹</button>
                        <button type="button" class="asfm-shots__next" aria-label="下一张截图">›</button>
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

                <ul class="asfm-dl-list">
                    <?php if ($url !== '') : ?>
                        <li class="asfm-dl-list__item">
                            <a class="asfm-btn asfm-btn--primary" href="<?php echo esc_url($url); ?>" rel="nofollow">
                                <?php echo esc_html($main_label); ?>
                            </a>
                            <span class="asfm-dl-meta">已下载 <?php echo esc_html(number_format_i18n($count)); ?> 次</span>
                        </li>
                    <?php else : ?>
                        <li class="asfm-dl-list__item"><span class="asfm-muted">暂无可下载文件</span></li>
                    <?php endif; ?>

                    <?php foreach ($mirrors as $mirror) : ?>
                        <?php $mirror_url = Site::mirror_url($mirror); ?>
                        <li class="asfm-dl-list__item">
                            <?php if ($mirror_url !== '') : ?>
                                <a class="asfm-btn" href="<?php echo esc_url($mirror_url); ?>"
                                   <?php echo (($mirror['kind'] ?? '') === 'external') ? 'target="_blank" rel="nofollow noopener"' : ''; ?>>
                                    <?php echo esc_html((string) ($mirror['label'] ?? '下载线路')); ?>
                                </a>
                            <?php endif; ?>

                            <?php if (!empty($mirror['code'])) : ?>
                                <span class="asfm-dl-meta">提取码：<code><?php echo esc_html((string) $mirror['code']); ?></code>
                                    <button type="button" class="asfm-copy-code" data-copy-code="<?php echo esc_attr((string) $mirror['code']); ?>">（点击复制）</button>
                                </span>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>

                <?php if ($sha256 !== '') : ?>
                    <p class="asfm-hash">SHA256：<code><?php echo esc_html($sha256); ?></code>
                        <button type="button" class="asfm-copy" data-copy="<?php echo esc_attr($sha256); ?>">复制</button>
                    </p>
                <?php endif; ?>
            </section>
            <section class="asfm-rating" data-post-id="<?php echo esc_attr((string) $post_id); ?>">
                <h2 class="asfm-detail__section-title">评分</h2>
                <div class="asfm-stars" role="group" aria-label="评分">
                    <?php for ($star = 1; $star <= 5; $star++) : ?>
                        <button type="button" class="asfm-star" data-value="<?php echo esc_attr((string) $star); ?>" aria-label="<?php echo esc_attr((string) $star); ?> 星">★</button>
                    <?php endfor; ?>
                </div>
                <?php
                $rating_sum = (int) get_post_meta($post_id, '_asfm_rating_sum', true);
                $rating_cnt = (int) get_post_meta($post_id, '_asfm_rating_count', true);
                $rating_avg = $rating_cnt > 0 ? round($rating_sum / $rating_cnt, 1) : 0;
                ?>
                <p class="asfm-rating__text" data-avg="<?php echo esc_attr((string) $rating_avg); ?>" data-count="<?php echo esc_attr((string) $rating_cnt); ?>">
                    <?php
                    echo $rating_cnt > 0
                        ? esc_html($rating_avg . ' 分 · ' . $rating_cnt . ' 人评分')
                        : '还没有评分';
                    ?>
                </p>
            </section>
        </article>

        <?php comments_template(); ?>
    </main>
    <?php
endwhile;

get_footer();
