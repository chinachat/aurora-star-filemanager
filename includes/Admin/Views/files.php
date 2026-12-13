<?php
/**
 * 文件浏览视图：容器由 files.js 渲染。
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}
?>
<div class="wrap asfm-wrap asfm-files-page">
    <h1 class="asfm-title">文件浏览</h1>

    <div id="asfm-files"
         class="asfm-browser"
         data-root="shared"
         data-path="/">
        <p class="asfm-browser__loading">正在加载文件列表…</p>
    </div>

    <noscript>
        <p class="notice notice-error">文件浏览需要 JavaScript，请启用后刷新页面。</p>
    </noscript>
</div>
