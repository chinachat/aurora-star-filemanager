<?php
/**
 * 软件平台：可在设置里增删。
 *
 * 存储格式：每行 key=名称，例如 windows=Windows。
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

namespace AuroraStar\FileManager;

if (!defined('ABSPATH')) {
    exit;
}

final class Platforms
{
    /** @var array<string, string> */
    public const DEFAULTS = [
        'windows' => 'Windows',
        'macos'   => 'macOS',
        'linux'   => 'Linux',
        'android' => 'Android',
        'ios'     => 'iOS',
    ];

    /** @var array<string, string>|null */
    private static ?array $cache = null;

    /**
     * @return array<string, string> key => 显示名
     */
    public static function map(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        $raw = (string) Settings::get('platforms', '');
        $map = self::parse($raw);

        self::$cache = $map !== [] ? $map : self::DEFAULTS;

        return self::$cache;
    }

    /**
     * @return string[]
     */
    public static function keys(): array
    {
        return array_keys(self::map());
    }

    public static function label(string $key): string
    {
        $map = self::map();

        return $map[strtolower($key)] ?? $key;
    }

    /**
     * @return array<string, string>
     */
    public static function parse(string $raw): array
    {
        $map = [];

        foreach (preg_split('/\r\n|\r|\n/', $raw) ?: [] as $line) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }

            $parts = preg_split('/[=|,，]/', $line, 2) ?: [];
            $key   = sanitize_key((string) ($parts[0] ?? ''));
            $label = sanitize_text_field((string) ($parts[1] ?? ''));

            if ($key === '') {
                continue;
            }

            $map[$key] = $label !== '' ? $label : ucfirst($key);
        }

        return $map;
    }

    /**
     * 保存前规范化。
     */
    public static function sanitize(string $raw): string
    {
        $map = self::parse($raw);

        if ($map === []) {
            $map = self::DEFAULTS;
        }

        $lines = [];

        foreach ($map as $key => $label) {
            $lines[] = $key . '=' . $label;
        }

        return implode("\n", $lines);
    }

    public static function flush(): void
    {
        self::$cache = null;
    }
}
