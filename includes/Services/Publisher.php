<?php
/**
 * 从文件浏览器直接创建下载条目。
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

namespace AuroraStar\FileManager\Services;

use AuroraStar\FileManager\Capabilities;
use AuroraStar\FileManager\Cpt\DownloadPostType;
use AuroraStar\FileManager\Cpt\PlatformCategories;
use AuroraStar\FileManager\Platforms;
use AuroraStar\FileManager\DB\FilesRepo;

if (!defined('ABSPATH')) {
    exit;
}

final class Publisher
{
    /**
     * @param string[] $paths 虚拟路径。
     * @return array{items:array<int,array<string,mixed>>,skipped:int}|\WP_Error
     */
    public static function from_paths(string $root, array $paths)
    {
        if (!current_user_can(Capabilities::PUBLISH)) {
            return new \WP_Error('asfm_forbidden', '无发布权限。', ['status' => 403]);
        }

        $items   = [];
        $skipped = 0;

        foreach ($paths as $path) {
            $normalized = PathGuard::normalize((string) $path);

            if (is_wp_error($normalized)) {
                $skipped++;
                continue;
            }

            $abs = PathGuard::resolve($root, $normalized);

            if (is_wp_error($abs) || !is_file($abs)) {
                $skipped++;
                continue;
            }

            $file = FilesRepo::find_by_path($root, $normalized);

            if ($file === null) {
                $skipped++;
                continue;
            }

            $existing = get_posts(
                [
                    'post_type'      => DownloadPostType::POST_TYPE,
                    'post_status'    => 'any',
                    'posts_per_page' => 1,
                    'fields'         => 'ids',
                    'meta_key'       => '_asfm_file_id',
                    'meta_value'     => (int) $file['id'],
                ]
            );

            if ($existing !== []) {
                $id = (int) $existing[0];
                $items[] = [
                    'id'       => $id,
                    'title'    => get_the_title($id),
                    'edit_url' => self::edit_url($id),
                    'existing' => true,
                ];
                continue;
            }

            $name     = (string) $file['original_name'];
            $ext      = strtolower((string) ($file['ext'] ?? pathinfo($name, PATHINFO_EXTENSION)));
            $title    = pathinfo($name, PATHINFO_FILENAME) ?: $name;
            $version  = self::version_from_name($name);
            $platform = array_values(array_intersect(self::platform_for_ext($ext), Platforms::keys()));
            $content  = sprintf(
                "<p>文件大小：%s</p>\n<p>文件类型：%s</p>\n<p>SHA256：<code>%s</code></p>\n",
                esc_html(Storage::format_bytes((int) $file['size'])),
                esc_html($ext !== '' ? $ext : '未知'),
                esc_html((string) $file['sha256'])
            );

            $post_id = wp_insert_post(
                [
                    'post_type'    => DownloadPostType::POST_TYPE,
                    'post_title'   => $title,
                    'post_content' => $content,
                    'post_status'  => 'draft',
                ],
                true
            );

            if (is_wp_error($post_id) || (int) $post_id <= 0) {
                $skipped++;
                continue;
            }

            $post_id = (int) $post_id;

            update_post_meta($post_id, '_asfm_file_id', (int) $file['id']);
            update_post_meta($post_id, '_asfm_size', (int) $file['size']);
            update_post_meta($post_id, '_asfm_sha256', (string) $file['sha256']);
            update_post_meta($post_id, '_asfm_version', $version);
            update_post_meta($post_id, '_asfm_platform', $platform);

            PlatformCategories::sync($post_id);
            update_post_meta($post_id, '_asfm_download_count', 0);

            Audit::log('publish', ['root' => $root, 'rel_path' => $normalized, 'file_id' => (int) $file['id']]);

            $items[] = [
                'id'       => $post_id,
                'title'    => $title,
                'edit_url' => self::edit_url($post_id),
                'existing' => false,
            ];
        }

        if ($items === []) {
            return new \WP_Error('asfm_not_found', '没有可发布的文件。', ['status' => 404]);
        }

        return ['items' => $items, 'skipped' => $skipped];
    }

    public static function version_from_name(string $name): string
    {
        if (preg_match('/v?(\d+(?:\.\d+){1,3})/i', $name, $matches) === 1) {
            return $matches[1];
        }

        return '1.0.0';
    }

    /**
     * @return string[]
     */
    public static function platform_for_ext(string $ext): array
    {
        $map = [
            'exe'  => ['windows'],
            'msi'  => ['windows'],
            'msix' => ['windows'],
            'appx' => ['windows'],
            'dmg'  => ['macos'],
            'pkg'  => ['macos'],
            'deb'  => ['linux'],
            'rpm'  => ['linux'],
            'apk'  => ['android'],
            'ipa'  => ['ios'],
        ];

        return $map[strtolower($ext)] ?? [];
    }

    private static function edit_url(int $post_id): string
    {
        $url = get_edit_post_link($post_id, 'raw');

        return is_string($url) && $url !== '' ? $url : admin_url('post.php?post=' . $post_id . '&action=edit');
    }
}
