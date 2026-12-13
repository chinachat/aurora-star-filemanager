<?php
/**
 * 控制面板视图。
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

use AuroraStar\FileManager\Capabilities;
use AuroraStar\FileManager\DB\Schema;
use AuroraStar\FileManager\Settings;

if (!defined('ABSPATH')) {
    exit;
}

global $wpdb;

$settings   = Settings::all();
$root       = Settings::storage_path();
$uploads    = wp_upload_dir();
$tables_ok  = Schema::missing() === [];
$missing    = Schema::missing();
$writable   = is_dir($root) && is_writable($root);
$file_count = 0;
$total_size = 0;
$today_dl   = 0;
$active_sh  = 0;
$trash_count = count(\AuroraStar\FileManager\Services\FileOps::list_trash('shared'))
    + count(\AuroraStar\FileManager\Services\FileOps::list_trash('personal'));

if ($tables_ok) {
    $files = Schema::table('files');
    $agg   = $wpdb->get_row("SELECT COUNT(*) AS c, COALESCE(SUM(size),0) AS s FROM {$files} WHERE deleted_at IS NULL", ARRAY_A);
    $file_count = (int) ($agg['c'] ?? 0);
    $total_size = (int) ($agg['s'] ?? 0);

    $today_dl = (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . Schema::table('downloads') . ' WHERE created_at >= CURDATE()');
    $active_sh = (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . Schema::table('shares') . " WHERE revoked_at IS NULL AND (expires_at IS NULL OR expires_at > '" . gmdate('Y-m-d H:i:s') . "')");
}

$max_upload = ini_get('upload_max_filesize');
$post_max   = ini_get('post_max_size');
$php_ok     = version_compare(PHP_VERSION, '8.1', '>=');

$checks = [
    [
        'label' => 'PHP 版本',
        'value' => PHP_VERSION,
        'ok'    => $php_ok,
        'hint'  => $php_ok ? '满足 8.1+' : '需要 PHP 8.1 或更高',
    ],
    [
        'label' => '数据表',
        'value' => $tables_ok ? '已创建（8 张）' : '缺失：' . implode('、', $missing),
        'ok'    => $tables_ok,
        'hint'  => '停用后重新启用可补建',
    ],
    [
        'label' => '沙箱目录',
        'value' => $root,
        'ok'    => $writable,
        'hint'  => $writable ? '可写' : '不可写，请检查 uploads 权限',
    ],
    [
        'label' => 'PHP 上传上限',
        'value' => sprintf('upload_max_filesize %s / post_max_size %s', $max_upload ?: '—', $post_max ?: '—'),
        'ok'    => true,
        'hint'  => '插件会与自身设置取较小值',
    ],
];
?>
<div class="wrap asfm-wrap">
    <h1 class="asfm-title">
        Aurora Star 文件管理器
        <span class="asfm-version">v<?php echo esc_html(ASFM_VERSION); ?></span>
    </h1>

    <p class="asfm-lead">
        沙箱目录：<code><?php echo esc_html($root); ?></code>
        <?php if (!empty($settings['enabled'])) : ?>
            <span class="asfm-badge asfm-badge--ok">已启用</span>
        <?php else : ?>
            <span class="asfm-badge asfm-badge--warn">已停用</span>
        <?php endif; ?>
        <?php if (!empty($settings['read_only'])) : ?>
            <span class="asfm-badge asfm-badge--warn">只读模式</span>
        <?php endif; ?>
    </p>

    <?php if (!empty($settings['enabled']) && !$writable) : ?>
        <div class="notice notice-warning inline"><p>沙箱目录不可写，上传与下载都会失败，请先修复目录权限。</p></div>
    <?php endif; ?>

    <div class="asfm-cards">
        <div class="asfm-card">
            <span class="asfm-card__label">已索引文件</span>
            <strong class="asfm-card__value"><?php echo esc_html(number_format_i18n($file_count)); ?></strong>
            <span class="asfm-card__hint">合计 <?php echo esc_html(\AuroraStar\FileManager\Services\Storage::format_bytes($total_size)); ?></span>
        </div>
        <div class="asfm-card">
            <span class="asfm-card__label">今日下载</span>
            <strong class="asfm-card__value"><?php echo esc_html(number_format_i18n($today_dl)); ?></strong>
            <span class="asfm-card__hint">次</span>
        </div>
        <div class="asfm-card">
            <span class="asfm-card__label">有效分享</span>
            <strong class="asfm-card__value"><?php echo esc_html(number_format_i18n($active_sh)); ?></strong>
            <span class="asfm-card__hint">未撤回 / 未过期</span>
        </div>
        <div class="asfm-card">
            <span class="asfm-card__label">回收站</span>
            <strong class="asfm-card__value"><?php echo esc_html(number_format_i18n($trash_count)); ?></strong>
            <span class="asfm-card__hint">项</span>
        </div>
    </div>

    <h2 class="asfm-section-title">环境检查</h2>
    <table class="widefat striped asfm-table">
        <thead>
            <tr>
                <th style="width:160px">项目</th>
                <th>值</th>
                <th style="width:90px">状态</th>
                <th style="width:240px">说明</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($checks as $check) : ?>
            <tr>
                <td><strong><?php echo esc_html($check['label']); ?></strong></td>
                <td><code class="asfm-code"><?php echo esc_html($check['value']); ?></code></td>
                <td>
                    <span class="asfm-badge <?php echo $check['ok'] ? 'asfm-badge--ok' : 'asfm-badge--err'; ?>">
                        <?php echo $check['ok'] ? '正常' : '异常'; ?>
                    </span>
                </td>
                <td class="description"><?php echo esc_html($check['hint']); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>

    <h2 class="asfm-section-title">下一步</h2>
    <ol class="asfm-steps">
        <li>在 <a href="<?php echo esc_url(admin_url('admin.php?page=' . Settings::PAGE)); ?>">设置</a> 里确认沙箱目录与上传上限。</li>
        <li>去「下载条目」新建第一条下载，选择文件、填写版本与标签。</li>
        <li>前台访问 <code>/downloads/</code> 查看下载站（需先启用固定链接）。</li>
        <li>M1 起逐步开放文件浏览、上传、下载与审计。</li>
    </ol>

    <p class="description">
        当前构建仅包含 M0 骨架：建表、菜单、设置与下载条目类型。文件浏览与上传在 M1–M2 实现。
    </p>
</div>
