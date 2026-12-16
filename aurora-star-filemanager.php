<?php
/**
 * Plugin Name:       Aurora Star 文件管理器
 * Plugin URI:        https://github.com/chinachat/aurora-star-filemanager
 * Description:       沙箱化文件管理器 + 前台下载站：权限、类型管控、限速、分流线路与下载统计。源码与说明：https://github.com/chinachat/aurora-star-filemanager
 * Version:           1.0.24
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            chinachat
 * Author URI:        https://github.com/chinachat/aurora-star-filemanager
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       aurora-star-filemanager
 * Domain Path:       /languages
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

if (version_compare(PHP_VERSION, '8.1', '<')) {
    add_action('admin_notices', static function (): void {
        if (function_exists('current_user_can') && current_user_can('activate_plugins')) {
            echo '<div class="notice notice-error"><p>' . esc_html('Aurora Star 文件管理器需要 PHP 8.1 或更高版本，当前为 ' . PHP_VERSION . '。') . '</p></div>';
        }
    });

    return;
}

define('ASFM_VERSION', '1.0.24');
define('ASFM_DB_VERSION', '1');
define('ASFM_FILE', __FILE__);
define('ASFM_DIR', plugin_dir_path(__FILE__));
define('ASFM_URL', plugin_dir_url(__FILE__));
define('ASFM_BASENAME', plugin_basename(__FILE__));

require_once ASFM_DIR . 'includes/Autoloader.php';

AuroraStar\FileManager\Autoloader::register();

register_activation_hook(__FILE__, [AuroraStar\FileManager\Activation::class, 'activate']);
register_deactivation_hook(__FILE__, [AuroraStar\FileManager\Activation::class, 'deactivate']);

/**
 * 启动插件。
 */
add_action(
    'plugins_loaded',
    static function (): void {
        AuroraStar\FileManager\Plugin::instance()->boot();
    }
);
