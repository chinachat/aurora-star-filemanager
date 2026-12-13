<?php
/**
 * 设置页视图。
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

use AuroraStar\FileManager\Settings;

if (!defined('ABSPATH')) {
    exit;
}
?>
<div class="wrap asfm-wrap">
    <h1 class="asfm-title">设置</h1>

    <p class="asfm-lead">
        设置保存在单个 option（<code><?php echo esc_html(Settings::OPTION); ?></code>）中。
        保存后立即生效，不需要重启插件。
    </p>

    <form method="post" action="options.php" class="asfm-form">
        <?php
        settings_fields(Settings::GROUP);
        do_settings_sections(Settings::PAGE);
        submit_button('保存设置');
        ?>
    </form>

    <h2 class="asfm-section-title">健康信息</h2>
    <table class="widefat striped asfm-table">
        <tbody>
            <tr>
                <td style="width:220px"><strong>沙箱目录</strong></td>
                <td><code><?php echo esc_html(Settings::storage_path()); ?></code></td>
            </tr>
            <tr>
                <td><strong>数据库版本</strong></td>
                <td><code><?php echo esc_html((string) get_option('asfm_db_version', '未安装')); ?></code></td>
            </tr>
            <tr>
                <td><strong>插件版本</strong></td>
                <td><code><?php echo esc_html(ASFM_VERSION); ?></code></td>
            </tr>
        </tbody>
    </table>

    <p class="description">
        提示：下载限速与 X-Sendfile 互斥；开启 X-Sendfile 后 PHP 不参与传输，限速会失效。
    </p>
</div>
