<?php
/**
 * 按运行平台自动归类到下载分类。
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

namespace AuroraStar\FileManager\Cpt;

use AuroraStar\FileManager\Platforms;

if (!defined('ABSPATH')) {
    exit;
}

final class PlatformCategories
{
    /** @var array<string, string> */
    public const MAP = [
        'windows' => 'Windows',
        'macos'   => 'macOS',
        'linux'   => 'Linux',
        'android' => 'Android',
        'ios'     => 'iOS',
    ];

    /**
     * 把条目的平台写成分类（不覆盖手动分类）。
     */
    public static function sync(int $post_id): void
    {
        if (get_post_type($post_id) !== DownloadPostType::POST_TYPE) {
            return;
        }

        $platforms = get_post_meta($post_id, '_asfm_platform', true);

        if (!is_array($platforms) || $platforms === []) {
            return;
        }

        $map   = Platforms::map();
        $names = [];

        foreach ($platforms as $platform) {
            $key = strtolower(sanitize_text_field((string) $platform));

            if (isset($map[$key])) {
                $names[] = $map[$key];
            }
        }

        $names = array_values(array_unique($names));

        if ($names === []) {
            return;
        }

        wp_set_object_terms($post_id, $names, DownloadPostType::TAX_CAT, true);
    }
}
