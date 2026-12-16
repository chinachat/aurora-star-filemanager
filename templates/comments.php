<?php
/**
 * 下载详情页评论区模板。
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

if (post_password_required()) {
    return;
}

$post_id       = (int) get_the_ID();
$comment_count = (int) get_comments_number($post_id);

if (!function_exists('asfm_render_download_comment')) {
    /**
     * 下载页的单条评论。
     *
     * @param WP_Comment $comment 评论。
     * @param array      $args    wp_list_comments 参数。
     * @param int        $depth   嵌套深度。
     */
    function asfm_render_download_comment($comment, $args, $depth): void
    {
        $GLOBALS['comment'] = $comment;
        $avatar_size = isset($args['avatar_size']) ? (int) $args['avatar_size'] : 44;
        ?>
        <li id="comment-<?php comment_ID(); ?>" <?php comment_class('asfm-comment'); ?>>
            <div class="asfm-comment__avatar">
                <?php echo get_avatar($comment, $avatar_size); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            </div>
            <div class="asfm-comment__body">
                <div class="asfm-comment__meta">
                    <strong class="asfm-comment__author"><?php echo esc_html(get_comment_author($comment)); ?></strong>
                    <time class="asfm-comment__date" datetime="<?php echo esc_attr(get_comment_time('c')); ?>"><?php echo esc_html(get_comment_date('', $comment)); ?></time>
                </div>

                <?php if ((int) $comment->comment_approved === 0) : ?>
                    <p class="asfm-comment__moderation">你的评论正在等待审核。</p>
                <?php endif; ?>

                <div class="asfm-comment__content"><?php comment_text($comment); ?></div>

                <?php if (comments_open($post_id)) : ?>
                    <div class="asfm-comment__actions">
                        <?php
                        comment_reply_link(
                            array_merge(
                                $args,
                                [
                                    'depth'      => $depth,
                                    'max_depth'  => isset($args['max_depth']) ? (int) $args['max_depth'] : 5,
                                    'reply_text' => '回复',
                                ]
                            )
                        );
                        ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php
    }
}

if (get_option('thread_comments') && comments_open($post_id)) {
    wp_enqueue_script('comment-reply');
}
?>
<section id="comments" class="asfm-comments-panel asfm-panel">
    <h2 class="asfm-panel__title">用户评论 <span class="asfm-comments-panel__count"><?php echo esc_html(number_format_i18n($comment_count)); ?></span></h2>

    <?php if (have_comments()) : ?>
        <ol class="asfm-comment-list">
            <?php
            wp_list_comments(
                [
                    'style'       => 'ol',
                    'callback'    => 'asfm_render_download_comment',
                    'avatar_size' => 44,
                    'short_ping'  => true,
                    'reply_text'  => '回复',
                    'max_depth'   => (int) get_option('thread_comments_depth', 5),
                ]
            );
            ?>
        </ol>

        <?php
        the_comments_pagination(
            [
                'prev_text' => '← 上一页',
                'next_text' => '下一页 →',
                'class'     => 'asfm-comments-pagination',
            ]
        );
        ?>
    <?php else : ?>
        <p class="asfm-comments-panel__empty">还没有评论，来写下第一条吧。</p>
    <?php endif; ?>

    <?php
    if (comments_open($post_id)) {
        comment_form(
            [
                'title_reply'          => '',
                'title_reply_to'       => '回复 %s',
                'cancel_reply_link'    => '取消回复',
                'label_submit'         => '发表评论',
                'class_submit'         => 'asfm-comment-submit',
                'comment_notes_before' => '',
                'comment_notes_after'  => '',
                'comment_field'        => '<p class="comment-form-comment"><label for="comment" class="screen-reader-text">评论</label><textarea id="comment" name="comment" cols="45" rows="3" placeholder="写下你的评论…" required></textarea></p>',
            ]
        );
    } else {
        echo '<p class="asfm-comments-panel__closed">评论已关闭。</p>';
    }
    ?>
</section>
