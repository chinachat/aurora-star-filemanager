<?php
/**
 * 单一下载条目模板（主题可覆盖）。
 *
 * 版式：面包屑 → 主卡片（截图 / 核心信息）→ 下载地址 → 介绍与评分 → 评论。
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

    $post_id      = (int) get_the_ID();
    $version      = (string) get_post_meta($post_id, '_asfm_version', true);
    $platforms    = Site::platforms($post_id);
    $size         = (int) get_post_meta($post_id, '_asfm_size', true);
    $sha256       = (string) get_post_meta($post_id, '_asfm_sha256', true);
    $count        = (int) get_post_meta($post_id, '_asfm_download_count', true);
    $url          = Site::download_url($post_id);
    $mirrors      = Site::mirrors($post_id);
    $main_label   = (string) (get_post_meta($post_id, '_asfm_main_label', true) ?: '本地下载');
    $shots        = Site::screenshots($post_id);
    $shots_count  = count($shots);
    $tagline      = wp_strip_all_tags((string) get_the_excerpt($post_id));
    $rating_sum   = (int) get_post_meta($post_id, '_asfm_rating_sum', true);
    $rating_cnt   = (int) get_post_meta($post_id, '_asfm_rating_count', true);
    $rating_avg   = $rating_cnt > 0 ? round($rating_sum / $rating_cnt, 1) : 0;
    $tag_terms    = get_the_terms($post_id, DownloadPostType::TAX_TAG);
    $has_download = ($url !== '' || $mirrors !== []);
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
            ['label' => Site::title(), 'url' => (string) get_post_type_archive_link(DownloadPostType::POST_TYPE)],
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

        <article class="asfm-detail-page">
            <section class="asfm-hero asfm-panel">
                <div class="asfm-hero__media">
                    <?php if ($shots_count > 0) : ?>
                        <section class="asfm-shots" data-asfm-slider aria-label="软件截图">
                            <div class="asfm-shots__stage">
                                <div class="asfm-shots__viewport">
                                    <div class="asfm-shots__track">
                                        <?php foreach ($shots as $shot) : ?>
                                            <?php
                                            $link_classes = (array) apply_filters('asfm_screenshot_link_classes', ['asfm-shot']);
                                            ?>
                                            <a class="<?php echo esc_attr(implode(' ', array_map('sanitize_html_class', $link_classes))); ?>"
                                               href="<?php echo esc_url($shot); ?>"
                                               data-asfm-lightbox data-full="<?php echo esc_url($shot); ?>">
                                                <img src="<?php echo esc_url($shot); ?>" alt="<?php echo esc_attr(get_the_title($post_id)); ?>" loading="lazy" decoding="async">
                                            </a>
                                        <?php endforeach; ?>
                                    </div>
                                </div>

                                <?php if ($shots_count > 1) : ?>
                                    <div class="asfm-shots__nav">
                                        <button type="button" class="asfm-shots__prev" aria-label="上一张截图">‹</button>
                                        <button type="button" class="asfm-shots__next" aria-label="下一张截图">›</button>
                                    </div>
                                    <span class="asfm-shots__counter" data-asfm-counter aria-hidden="true">1 / <?php echo esc_html((string) $shots_count); ?></span>
                                <?php endif; ?>
                            </div>

                            <?php if ($shots_count > 1) : ?>
                                <div class="asfm-shots__thumbs" role="tablist" aria-label="软件截图缩略图">
                                    <?php foreach ($shots as $index => $shot) : ?>
                                        <button type="button"
                                                class="asfm-shots__thumb<?php echo $index === 0 ? ' is-active' : ''; ?>"
                                                data-asfm-thumb="<?php echo esc_attr((string) $index); ?>"
                                                aria-label="查看第 <?php echo esc_html((string) ($index + 1)); ?> 张截图"
                                                aria-current="<?php echo $index === 0 ? 'true' : 'false'; ?>">
                                            <img src="<?php echo esc_url($shot); ?>" alt="" loading="lazy" decoding="async">
                                        </button>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </section>
                    <?php else : ?>
                        <div class="asfm-shots__empty">
                            <span class="asfm-shots__empty-icon" aria-hidden="true">▣</span>
                            <span>暂无软件截图</span>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="asfm-hero__info">
                    <?php if ($platforms !== [] || $crumb_term !== null) : ?>
                        <div class="asfm-hero__badges">
                            <?php foreach ($platforms as $platform) : ?>
                                <span class="asfm-hero__badge asfm-hero__badge--platform"><?php echo esc_html($platform); ?></span>
                            <?php endforeach; ?>

                            <?php if ($crumb_term !== null) : ?>
                                <?php $badge_link = get_term_link($crumb_term); ?>
                                <?php if (!is_wp_error($badge_link)) : ?>
                                    <a class="asfm-hero__badge asfm-hero__badge--cat" href="<?php echo esc_url((string) $badge_link); ?>"><?php echo esc_html((string) $crumb_term->name); ?></a>
                                <?php else : ?>
                                    <span class="asfm-hero__badge asfm-hero__badge--cat"><?php echo esc_html((string) $crumb_term->name); ?></span>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <h1 class="asfm-hero__title"><?php the_title(); ?></h1>

                    <?php if ($tagline !== '') : ?>
                        <p class="asfm-hero__tagline"><?php echo esc_html($tagline); ?></p>
                    <?php endif; ?>

                    <div class="asfm-hero__rating">
                        <span class="asfm-hero__stars<?php echo $rating_cnt > 0 ? '' : ' is-empty'; ?>" aria-hidden="true">★★★★★</span>
                        <span class="asfm-hero__rating-text" data-asfm-rating-summary><?php echo $rating_cnt > 0 ? esc_html($rating_avg . ' 分 · ' . $rating_cnt . ' 人评分') : esc_html('还没有评分'); ?></span>
                    </div>

                    <ul class="asfm-detail__facts">
                        <?php if ($version !== '') : ?>
                            <li><span class="asfm-fact__label">版本</span><strong>v<?php echo esc_html($version); ?></strong></li>
                        <?php endif; ?>
                        <?php if ($size > 0) : ?>
                            <li><span class="asfm-fact__label">文件大小</span><strong><?php echo esc_html(Storage::format_bytes($size)); ?></strong></li>
                        <?php endif; ?>
                        <li><span class="asfm-fact__label">下载次数</span><strong><?php echo esc_html(number_format_i18n($count)); ?> 次</strong></li>
                        <li><span class="asfm-fact__label">更新时间</span><strong><?php echo esc_html(get_the_modified_date()); ?></strong></li>
                    </ul>

                    <?php if ($has_download) : ?>
                        <div class="asfm-hero__actions">
                            <a class="asfm-btn asfm-btn--primary asfm-btn--lg asfm-hero__cta"
                               href="<?php echo esc_url($url !== '' ? $url : '#asfm-download'); ?>"
                               rel="nofollow">立即下载</a>
                            <span class="asfm-hero__cta-note">安全下载<?php if ($size > 0) : ?> <span class="asfm-dot">·</span> <?php echo esc_html(Storage::format_bytes($size)); ?><?php endif; ?></span>
                        </div>
                    <?php endif; ?>
                </div>
            </section>

            <section class="asfm-downloadbox asfm-panel" id="asfm-download">
                <div class="asfm-panel__head">
                    <h2 class="asfm-panel__title">下载地址</h2>
                    <span class="asfm-panel__meta">已下载 <?php echo esc_html(number_format_i18n($count)); ?> 次</span>
                </div>

                <ul class="asfm-dl-list">
                    <?php if ($url !== '') : ?>
                        <li class="asfm-dl-list__item asfm-dl-list__item--main">
                            <a class="asfm-btn asfm-btn--primary" href="<?php echo esc_url($url); ?>" rel="nofollow">
                                <?php echo esc_html($main_label); ?>
                            </a>
                            <span class="asfm-dl-meta">推荐 · 已下载 <?php echo esc_html(number_format_i18n($count)); ?> 次</span>
                        </li>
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
                                    <button type="button" class="asfm-copy-code" data-copy-code="<?php echo esc_attr((string) $mirror['code']); ?>">复制</button>
                                </span>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>

                    <?php if (!$has_download) : ?>
                        <li class="asfm-dl-list__item"><span class="asfm-muted">暂无可下载文件</span></li>
                    <?php endif; ?>
                </ul>

                <?php if ($sha256 !== '') : ?>
                    <div class="asfm-hashbar">
                        <span class="asfm-hashbar__label">SHA256</span>
                        <code><?php echo esc_html($sha256); ?></code>
                        <button type="button" class="asfm-copy" data-copy="<?php echo esc_attr($sha256); ?>">复制校验值</button>
                    </div>
                <?php endif; ?>
            </section>

            <div class="asfm-detail-grid">
                <section class="asfm-detail__body asfm-panel">
                    <h2 class="asfm-panel__title">软件介绍</h2>
                    <div class="asfm-detail__content"><?php the_content(); ?></div>

                    <?php if (is_array($tag_terms) && $tag_terms !== []) : ?>
                        <footer class="asfm-detail__tags">
                            <span class="asfm-detail__tags-label">标签</span>
                            <?php foreach ($tag_terms as $tag_term) : ?>
                                <?php $tag_link = get_term_link($tag_term); ?>
                                <?php if (!is_wp_error($tag_link)) : ?>
                                    <a class="asfm-tag-pill" href="<?php echo esc_url((string) $tag_link); ?>">#<?php echo esc_html((string) $tag_term->name); ?></a>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </footer>
                    <?php endif; ?>
                </section>

                <aside class="asfm-detail-side">
                    <section class="asfm-rating asfm-panel" data-post-id="<?php echo esc_attr((string) $post_id); ?>">
                        <h2 class="asfm-panel__title">用户评分</h2>

                        <div class="asfm-rating__score">
                            <strong class="asfm-rating__average" data-asfm-rating-average><?php echo $rating_cnt > 0 ? esc_html((string) $rating_avg) : esc_html('—'); ?></strong>
                            <div class="asfm-rating__summary">
                                <span class="asfm-rating__summary-stars<?php echo $rating_cnt > 0 ? '' : ' is-empty'; ?>" data-asfm-rating-stars aria-hidden="true">★★★★★</span>
                                <p class="asfm-rating__text" data-avg="<?php echo esc_attr((string) $rating_avg); ?>" data-count="<?php echo esc_attr((string) $rating_cnt); ?>">
                                    <?php echo $rating_cnt > 0 ? esc_html($rating_avg . ' 分 · ' . $rating_cnt . ' 人评分') : esc_html('还没有评分'); ?>
                                </p>
                            </div>
                        </div>

                        <div class="asfm-rating__interactive">
                            <p class="asfm-rating__hint">点击星星，为这款软件评分</p>
                            <div class="asfm-stars" role="group" aria-label="评分">
                                <?php for ($star = 1; $star <= 5; $star++) : ?>
                                    <button type="button" class="asfm-star" data-value="<?php echo esc_attr((string) $star); ?>" aria-label="<?php echo esc_attr((string) $star); ?> 星">★</button>
                                <?php endfor; ?>
                            </div>
                        </div>
                    </section>

                    <div class="asfm-tips">
                        <p class="asfm-tips__title"><span class="asfm-tips__icon" aria-hidden="true">i</span>温馨提示</p>
                        <ul class="asfm-tips__list">
                            <li>下载前请核对版本号与文件大小</li>
                            <li>安装前建议校验文件 SHA256</li>
                            <li>网盘提取码可一键复制</li>
                        </ul>
                    </div>
                </aside>
            </div>
        </article>

        <?php comments_template(); ?>
    </main>
    <?php
endwhile;

get_footer();
