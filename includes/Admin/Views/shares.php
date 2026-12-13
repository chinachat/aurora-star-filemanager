<?php
/**
 * 分享管理视图。
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

use AuroraStar\FileManager\Services\Share;

if (!defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.Security.NonceVerification.Recommended
$created = isset($_GET['created']) ? absint($_GET['created']) : 0;
$error   = isset($_GET['error']) ? sanitize_text_field((string) wp_unslash($_GET['error'])) : '';
$revoked = isset($_GET['revoked']);
// phpcs:enable

$link = $created > 0 ? get_transient('asfm_share_link_' . $created) : false;

if ($link !== false) {
    delete_transient('asfm_share_link_' . $created);
}

$shares = Share::list_all();
?>
<div class="wrap asfm-wrap">
    <h1 class="asfm-title">分享管理</h1>

    <?php if ($error !== '') : ?>
        <div class="notice notice-error inline"><p><?php echo esc_html($error); ?></p></div>
    <?php endif; ?>

    <?php if (is_string($link) && $link !== '') : ?>
        <div class="notice notice-success inline">
            <p>分享已创建（只显示一次）：</p>
            <p><code class="asfm-code"><?php echo esc_html($link); ?></code>
                <button type="button" class="button button-small" data-asfm-copy="<?php echo esc_attr($link); ?>">复制</button>
            </p>
        </div>
    <?php endif; ?>

    <?php if ($revoked) : ?>
        <div class="notice notice-success inline"><p>分享已撤回。</p></div>
    <?php endif; ?>

    <h2 class="asfm-section-title">创建分享</h2>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="asfm-form">
        <input type="hidden" name="action" value="asfm_create_share">
        <?php wp_nonce_field('asfm_create_share'); ?>
        <table class="form-table">
            <tr>
                <th><label for="asfm-file-id">文件 ID</label></th>
                <td>
                    <input type="number" min="1" id="asfm-file-id" name="file_id" class="small-text" required>
                    <p class="description">来自文件索引的 ID；也可在文件浏览中下载后查看记录。</p>
                </td>
            </tr>
            <tr>
                <th><label for="asfm-days">有效期（天）</label></th>
                <td>
                    <input type="number" min="0" id="asfm-days" name="days" class="small-text" value="7">
                    <p class="description">0 表示永不过期。</p>
                </td>
            </tr>
            <tr>
                <th><label for="asfm-max">下载次数上限</label></th>
                <td>
                    <input type="number" min="0" id="asfm-max" name="max" class="small-text" value="0">
                    <p class="description">0 表示不限。</p>
                </td>
            </tr>
        </table>
        <?php submit_button('创建分享链接'); ?>
    </form>

    <h2 class="asfm-section-title">已有分享</h2>

    <?php if ($shares === []) : ?>
        <div class="asfm-empty">
            <span class="dashicons dashicons-share"></span>
            <h2>还没有分享</h2>
            <p>创建后链接只显示一次，请及时复制。</p>
        </div>
    <?php else : ?>
        <table class="widefat striped asfm-table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>文件</th>
                    <th>创建时间</th>
                    <th>过期时间</th>
                    <th>下载次数</th>
                    <th>状态</th>
                    <th>操作</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($shares as $share) : ?>
                <?php
                $is_revoked = !empty($share['revoked_at']);
                $is_expired = !empty($share['expires_at']) && strtotime((string) $share['expires_at']) < time();
                $status     = $is_revoked ? '已撤回' : ($is_expired ? '已过期' : '有效');
                ?>
                <tr>
                    <td><?php echo esc_html((string) $share['id']); ?></td>
                    <td><?php echo esc_html((string) ($share['original_name'] ?? '#' . $share['file_id'])); ?></td>
                    <td><?php echo esc_html((string) $share['created_at']); ?></td>
                    <td><?php echo esc_html((string) ($share['expires_at'] ?? '—')); ?></td>
                    <td><?php echo esc_html((string) $share['download_count']); ?><?php echo (int) $share['max_downloads'] > 0 ? ' / ' . esc_html((string) $share['max_downloads']) : ''; ?></td>
                    <td><?php echo esc_html($status); ?></td>
                    <td>
                        <?php if (!$is_revoked) : ?>
                            <a class="button button-small asfm-danger"
                               href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=asfm_revoke_share&id=' . (int) $share['id']), 'asfm_revoke_share')); ?>">
                                撤回
                            </a>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>
