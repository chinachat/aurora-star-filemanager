<?php
/**
 * 卸载清理。
 *
 * 只有设置里勾选"卸载时删除数据"才会删除表、选项与沙箱目录。
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

$asfm_settings = get_option('asfm_settings', []);
$asfm_purge    = is_array($asfm_settings) && !empty($asfm_settings['delete_data']);

if (!$asfm_purge) {
    return;
}

global $wpdb;

$asfm_tables = ['files', 'acl', 'shares', 'mirrors', 'downloads', 'audit', 'uploads', 'quota'];

foreach ($asfm_tables as $asfm_table) {
    $wpdb->query('DROP TABLE IF EXISTS ' . $wpdb->prefix . 'asfm_' . $asfm_table); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
}

delete_option('asfm_settings');
delete_option('asfm_db_version');
delete_transient('asfm_flush_rewrite');

$asfm_uploads = wp_upload_dir();
$asfm_base    = rtrim((string) $asfm_uploads['basedir'], '/\\') . '/aurora-star-filemanager';

if (is_dir($asfm_base)) {
    $asfm_iter = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($asfm_base, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );

    foreach ($asfm_iter as $asfm_item) {
        if ($asfm_item->isDir()) {
            @rmdir($asfm_item->getPathname()); // phpcs:ignore WordPress.PHP.NoSilencedErrors
        } else {
            @unlink($asfm_item->getPathname()); // phpcs:ignore WordPress.PHP.NoSilencedErrors
        }
    }

    @rmdir($asfm_base); // phpcs:ignore WordPress.PHP.NoSilencedErrors
}
