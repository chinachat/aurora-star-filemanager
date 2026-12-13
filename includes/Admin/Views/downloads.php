<?php
/**
 * 下载记录视图。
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
$total     = 0;
$today     = 0;
$rows      = [];

if ($installed) {
    $downloads = Schema::table('downloads');
    $files     = Schema::table('files');

    $total = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$downloads}");
    $today = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$downloads} WHERE created_at >= CURDATE()");

    $rows = $wpdb->get_results(
        "SELECT d.created_at, d.file_id, d.bytes_sent, d.http_status, d.ip, d.elapsed_ms,
                f.original_name
         FROM {$downloads} d LEFT JOIN {$files} f ON f.id = d.file_id
         ORDER BY d.id DESC LIMIT 50",
        ARRAY_A
    );
}

$rows = is_array($rows) ? $rows : [];
?>
<div class="wrap asfm-wrap">
    <h1 class="asfm-title">下载记录</h1>

    <div class="asfm-cards">
        <div class="asfm-card">
            <span class="asfm-card__label">累计下载</span>
            <strong class="asfm-card__value"><?php echo esc_html(number_format_i18n($total)); ?></strong>
            <span class="asfm-card__hint">次</span>
        </div>
        <div class="asfm-card">
            <span class="asfm-card__label">今日下载</span>
            <strong class="asfm-card__value"><?php echo esc_html(number_format_i18n($today)); ?></strong>
            <span class="asfm-card__hint">次</span>
        </div>
    </div>

    <?php if (!$installed) : ?>
        <div class="notice notice-error inline"><p>数据表缺失，请重新启用插件。</p></div>
    <?php elseif ($rows === []) : ?>
        <div class="asfm-empty">
            <span class="dashicons dashicons-download"></span>
            <h2>还没有下载记录</h2>
            <p>通过下载条目或文件管理器下载后会在这里留下明细。</p>
        </div>
    <?php else : ?>
        <table class="widefat striped asfm-table">
            <thead>
                <tr>
                    <th>时间</th>
                    <th>文件</th>
                    <th>大小</th>
                    <th>状态</th>
                    <th>IP</th>
                    <th>耗时</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $row) : ?>
                <tr>
                    <td><?php echo esc_html((string) $row['created_at']); ?></td>
                    <td><?php echo esc_html((string) ($row['original_name'] ?? '#' . $row['file_id'])); ?></td>
                    <td><?php echo esc_html(number_format((int) $row['bytes_sent'] / 1024, 1)); ?> KB</td>
                    <td><?php echo esc_html((string) $row['http_status']); ?></td>
                    <td><code><?php echo esc_html((string) $row['ip']); ?></code></td>
                    <td><?php echo esc_html(number_format_i18n((int) $row['elapsed_ms'])); ?> ms</td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <p class="description">仅显示最近 50 条；保留期由设置中的审计保留天数控制。</p>
    <?php endif; ?>
</div>
