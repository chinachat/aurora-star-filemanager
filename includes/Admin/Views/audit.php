<?php
/**
 * 审计日志视图。
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

use AuroraStar\FileManager\DB\Schema;

if (!defined('ABSPATH')) {
    exit;
}

global $wpdb;

$installed = Schema::missing() === [];
$action    = isset($_GET['action']) ? sanitize_text_field((string) wp_unslash($_GET['action'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$rows      = [];

if ($installed) {
    $table = Schema::table('audit');

    if ($action !== '') {
        $rows = $wpdb->get_results(
            $wpdb->prepare("SELECT * FROM {$table} WHERE action = %s ORDER BY id DESC LIMIT 100", $action),
            ARRAY_A
        );
    } else {
        $rows = $wpdb->get_results("SELECT * FROM {$table} ORDER BY id DESC LIMIT 100", ARRAY_A);
    }
}

$rows = is_array($rows) ? $rows : [];
?>
<div class="wrap asfm-wrap">
    <h1 class="asfm-title">审计日志</h1>

    <form method="get" class="asfm-toolbar">
        <input type="hidden" name="page" value="<?php echo esc_attr((string) ($_GET['page'] ?? 'asfm-file-manager-audit')); ?>">
        <input type="text" name="action" class="asfm-search" placeholder="按动作过滤，如 upload / trash"
               value="<?php echo esc_attr($action); ?>">
        <button type="submit" class="button">筛选</button>
        <?php if ($action !== '') : ?>
            <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=asfm-file-manager-audit')); ?>">清除</a>
        <?php endif; ?>
        <span class="asfm-muted">最近 100 条</span>
    </form>

    <?php if (!$installed) : ?>
        <div class="notice notice-error inline"><p>数据表缺失，请重新启用插件。</p></div>
    <?php elseif ($rows === []) : ?>
        <div class="asfm-empty">
            <span class="dashicons dashicons-list-view"></span>
            <h2>暂无日志</h2>
            <p>上传、移动、删除、分享等写操作会自动记录。</p>
        </div>
    <?php else : ?>
        <table class="widefat striped asfm-table">
            <thead>
                <tr>
                    <th style="width:150px">时间</th>
                    <th style="width:130px">动作</th>
                    <th>路径</th>
                    <th style="width:80px">结果</th>
                    <th style="width:120px">IP</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $row) : ?>
                <tr>
                    <td><?php echo esc_html((string) $row['created_at']); ?></td>
                    <td><code><?php echo esc_html((string) $row['action']); ?></code></td>
                    <td><?php echo esc_html((string) $row['rel_path']); ?></td>
                    <td>
                        <span class="asfm-badge <?php echo $row['status'] === 'ok' ? 'asfm-badge--ok' : 'asfm-badge--err'; ?>">
                            <?php echo esc_html((string) $row['status']); ?>
                        </span>
                    </td>
                    <td><code><?php echo esc_html((string) $row['ip']); ?></code></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>
