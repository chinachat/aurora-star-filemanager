<?php
/**
 * 权限设置视图。
 *
 * v1 单管理员：这里只展示能力清单与只读模式说明，多用户 ACL 配置界面延后。
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

use AuroraStar\FileManager\Capabilities;
use AuroraStar\FileManager\Settings;

if (!defined('ABSPATH')) {
    exit;
}

$settings = Settings::all();

$rows = [
    [Capabilities::VIEW, '查看目录与文件列表'],
    [Capabilities::DOWNLOAD, '下载（单文件 / 批量 / 文件夹）'],
    [Capabilities::UPLOAD, '上传、新建文件夹'],
    [Capabilities::EDIT, '重命名、移动、复制'],
    [Capabilities::EDIT_TEXT, '在线编辑文本（默认关闭）'],
    [Capabilities::DELETE, '删除到回收站'],
    [Capabilities::RESTORE, '从回收站还原'],
    [Capabilities::DELETE_FOREVER, '彻底删除'],
    [Capabilities::ZIP, '压缩 / 解压'],
    [Capabilities::SHARE, '创建分享链接'],
    [Capabilities::PUBLISH, '发布 / 编辑下载条目'],
    [Capabilities::VIEW_AUDIT, '查看下载记录与审计'],
    [Capabilities::MANAGE, '修改设置与全局策略'],
];
?>
<div class="wrap asfm-wrap">
    <h1 class="asfm-title">权限设置</h1>

    <div class="notice notice-info inline">
        <p>
            当前部署为<strong>单站点、单管理员</strong>：只有具备 <code>manage_options</code> 的用户能进入后台，
            下列能力默认全部授予管理员。多用户 / 目录级 ACL 的配置界面在 v1.1 开放，引擎与数据表已保留。
        </p>
    </div>

    <table class="widefat striped asfm-table">
        <thead>
            <tr>
                <th style="width:220px">能力</th>
                <th style="width:260px">常量</th>
                <th>说明</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($rows as [$cap, $label]) : ?>
            <tr>
                <td><strong><?php echo esc_html($label); ?></strong></td>
                <td><code><?php echo esc_html($cap); ?></code></td>
                <td class="description">
                    <?php if (in_array($cap, Capabilities::write_caps(), true)) : ?>
                        写操作，只读模式下会被拦截。
                    <?php else : ?>
                        只读能力。
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>

    <h2 class="asfm-section-title">当前策略</h2>
    <ul class="asfm-list">
        <li>只读模式：<strong><?php echo !empty($settings['read_only']) ? '已开启' : '关闭'; ?></strong></li>
        <li>匿名下载：<strong>固定开启</strong>（本期唯一模式，按 IP 限速）</li>
        <li>登录下载：字段预留，v1 不启用</li>
    </ul>
</div>
