<?php
/**
 * 激活 / 停用 / 升级。
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

namespace AuroraStar\FileManager;

use AuroraStar\FileManager\DB\Schema;

if (!defined('ABSPATH')) {
    exit;
}

final class Activation
{
    public static function activate(): void
    {
        self::create_tables();
        self::install_options();
        self::create_storage();
        Capabilities::grant_defaults();

        update_option('asfm_db_version', ASFM_DB_VERSION);

        // 激活时 CPT 尚未注册，用瞬态在下次 init 时刷新固定链接。
        set_transient('asfm_flush_rewrite', 1, 60);
    }

    public static function deactivate(): void
    {
        delete_transient('asfm_flush_rewrite');
        flush_rewrite_rules(false);
    }

    /**
     * 版本变化时补建表与补选项（不覆盖已有设置）。
     */
    public static function maybe_upgrade(): void
    {
        $installed = (string) get_option('asfm_db_version', '');

        if ($installed === ASFM_DB_VERSION) {
            return;
        }

        self::create_tables();
        self::install_options();
        self::create_storage();

        update_option('asfm_db_version', ASFM_DB_VERSION);
    }

    private static function create_tables(): void
    {
        if (!function_exists('dbDelta')) {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        }

        foreach (Schema::statements() as $sql) {
            dbDelta($sql);
        }
    }

    private static function install_options(): void
    {
        if (get_option(Settings::OPTION, null) === null) {
            add_option(Settings::OPTION, Settings::defaults());
        }
    }

    /**
     * 建立沙箱目录与保护文件。
     *
     * 目录布局：
     *   {base}/shared/      共享空间
     *   {base}/users/       多用户预留
     *   {base}/.trash/      回收站
     *   {base}/.tmp/        分片临时区
     */
    public static function create_storage(): void
    {
        $root = Settings::storage_path();

        $dirs = [
            $root,
            $root . '/shared',
            $root . '/users',
            $root . '/.trash',
            $root . '/.tmp',
        ];

        foreach ($dirs as $dir) {
            if (!is_dir($dir)) {
                wp_mkdir_p($dir);
            }
        }

        self::write_protection_files($root);
    }

    private static function write_protection_files(string $root): void
    {
        if (!is_dir($root) || !is_writable($root)) {
            return;
        }

        // Apache：禁止执行脚本、禁止目录列表。
        $htaccess = <<<'HTACCESS'
# Aurora Star File Manager - generated file, do not edit
Options -Indexes
RemoveHandler .php .phtml .php3 .php4 .php5 .php7 .php8 .phar .cgi .pl .py .sh
<IfModule mod_php.c>
    php_flag engine off
</IfModule>
<FilesMatch "\.(php|phtml|phar|cgi|pl|py|sh)$">
    <IfModule mod_authz_core.c>
        Require all denied
    </IfModule>
    <IfModule !mod_authz_core.c>
        Deny from all
    </IfModule>
</FilesMatch>
HTACCESS;

        self::put_file($root . '/.htaccess', $htaccess);

        // 目录索引兜底，防止列出文件。
        $index = "<?php\n// Silence is golden.\n";
        self::put_file($root . '/index.php', $index);

        // .trash / .tmp 额外拒绝外部访问。
        $deny = "Require all denied\nDeny from all\n";
        self::put_file($root . '/.trash/.htaccess', $deny);
        self::put_file($root . '/.trash/index.php', $index);
        self::put_file($root . '/.tmp/.htaccess', $deny);
        self::put_file($root . '/.tmp/index.php', $index);
    }

    private static function put_file(string $path, string $contents): void
    {
        if (file_exists($path)) {
            return;
        }

        // 直接写入；失败时静默，设置页会显示健康检查结果。
        @file_put_contents($path, $contents); // phpcs:ignore WordPress.PHP.NoSilencedErrors
    }
}
