<?php
/**
 * 极简自动加载器：AuroraStar\FileManager\Foo\Bar => includes/Foo/Bar.php
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

namespace AuroraStar\FileManager;

if (!defined('ABSPATH')) {
    exit;
}

final class Autoloader
{
    public const PREFIX = 'AuroraStar\\FileManager\\';

    public static function register(): void
    {
        spl_autoload_register([self::class, 'autoload']);
    }

    public static function autoload(string $class): void
    {
        if (strncmp($class, self::PREFIX, strlen(self::PREFIX)) !== 0) {
            return;
        }

        $relative = substr($class, strlen(self::PREFIX));
        $relative = str_replace('\\', '/', $relative);
        $path     = ASFM_DIR . 'includes/' . $relative . '.php';

        if (is_readable($path)) {
            require_once $path;
        }
    }
}
