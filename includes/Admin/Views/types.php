<?php
/**
 * 类型规则视图。
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

use AuroraStar\FileManager\Settings;

if (!defined('ABSPATH')) {
    exit;
}

$settings = Settings::all();
$allowed  = preg_split('/\s+/', (string) $settings['allowed_ext'], -1, PREG_SPLIT_NO_EMPTY) ?: [];
$blocked  = preg_split('/\s+/', (string) $settings['blocked_ext'], -1, PREG_SPLIT_NO_EMPTY) ?: [];
$mode     = [
    'whitelist' => '白名单（推荐）',
    'blacklist' => '黑名单',
    'images'    => '仅图片',
][$settings['allowed_ext_mode']] ?? '白名单';
?>
<div class="wrap asfm-wrap">
    <h1 class="asfm-title">类型规则</h1>

    <div class="asfm-cards">
        <div class="asfm-card">
            <span class="asfm-card__label">当前策略</span>
            <strong class="asfm-card__value"><?php echo esc_html($mode); ?></strong>
            <span class="asfm-card__hint">在设置页切换</span>
        </div>
        <div class="asfm-card">
            <span class="asfm-card__label">允许扩展名</span>
            <strong class="asfm-card__value"><?php echo esc_html((string) count($allowed)); ?></strong>
            <span class="asfm-card__hint">个</span>
        </div>
        <div class="asfm-card">
            <span class="asfm-card__label">硬禁扩展名</span>
            <strong class="asfm-card__value"><?php echo esc_html((string) count($blocked)); ?></strong>
            <span class="asfm-card__hint">不可绕过</span>
        </div>
        <div class="asfm-card">
            <span class="asfm-card__label">安装包</span>
            <strong class="asfm-card__value"><?php echo !empty($settings['allow_installers']) ? '允许' : '禁止'; ?></strong>
            <span class="asfm-card__hint">exe / msi / dmg 等</span>
        </div>
    </div>

    <div class="notice notice-warning inline">
        <p>
            M0 仅保存规则；真正的七步校验流水线（扩展名 → MIME → 文件头 → 图片重编码）在 M2 实现。
            安装包会走独立的 PE 头校验与强制附件下载。
        </p>
    </div>

    <h2 class="asfm-section-title">允许的扩展名</h2>
    <p class="asfm-chips">
        <?php foreach ($allowed as $ext) : ?>
            <span class="asfm-chip"><?php echo esc_html($ext); ?></span>
        <?php endforeach; ?>
    </p>

    <h2 class="asfm-section-title">硬禁清单</h2>
    <p class="asfm-chips">
        <?php foreach ($blocked as $ext) : ?>
            <span class="asfm-chip asfm-chip--danger"><?php echo esc_html($ext); ?></span>
        <?php endforeach; ?>
    </p>

    <p>
        <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=' . Settings::PAGE)); ?>">前往设置修改</a>
    </p>
</div>
