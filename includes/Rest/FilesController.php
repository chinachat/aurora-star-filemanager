<?php
/**
 * 文件浏览接口：列表、目录树、重建索引。
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

namespace AuroraStar\FileManager\Rest;

use AuroraStar\FileManager\DB\FilesRepo;
use AuroraStar\FileManager\Services\Indexer;
use AuroraStar\FileManager\Services\PathGuard;
use AuroraStar\FileManager\Services\Quota;
use AuroraStar\FileManager\Services\Storage;

if (!defined('ABSPATH')) {
    exit;
}

final class FilesController extends RestController
{
    public static function register_routes(): void
    {
        register_rest_route(
            self::NS,
            '/files',
            [
                'methods'             => 'GET',
                'callback'            => [self::class, 'list_files'],
                'permission_callback' => [self::class, 'can_view'],
                'args'                => self::common_args(),
            ]
        );

        register_rest_route(
            self::NS,
            '/files/tree',
            [
                'methods'             => 'GET',
                'callback'            => [self::class, 'tree'],
                'permission_callback' => [self::class, 'can_view'],
                'args'                => [
                    'root' => self::root_arg(),
                    'path' => self::path_arg(),
                ],
            ]
        );

        register_rest_route(
            self::NS,
            '/files/reindex',
            [
                'methods'             => 'POST',
                'callback'            => [self::class, 'reindex'],
                'permission_callback' => [self::class, 'can_manage'],
                'args'                => [
                    'root' => self::root_arg(),
                ],
            ]
        );

        register_rest_route(
            self::NS,
            '/files/download',
            [
                'methods'             => 'POST',
                'callback'            => [self::class, 'download'],
                'permission_callback' => [self::class, 'can_download'],
            ]
        );
    }

    /**
     * 按路径签发下载令牌。
     */
    public static function download(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $root  = (string) $request->get_param('root');
        $paths = $request->get_param('paths');

        if (!is_array($paths) || $paths === []) {
            return self::error('asfm_invalid_request', '缺少文件路径。', 400);
        }

        $tokens = \AuroraStar\FileManager\Services\Downloader::tokens_for_paths($root, $paths);

        if (is_wp_error($tokens)) {
            return $tokens;
        }

        return rest_ensure_response(['tokens' => $tokens]);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function common_args(): array
    {
        return [
            'root'     => self::root_arg(),
            'path'     => self::path_arg(),
            'page'     => [
                'type'              => 'integer',
                'default'           => 1,
                'sanitize_callback' => 'absint',
            ],
            'per_page' => [
                'type'              => 'integer',
                'default'           => 50,
                'sanitize_callback' => 'absint',
            ],
            'sort'     => [
                'type'              => 'string',
                'default'           => 'name',
                'enum'              => ['name', 'size', 'type', 'mtime'],
                'sanitize_callback' => 'sanitize_text_field',
            ],
            'order'    => [
                'type'              => 'string',
                'default'           => 'asc',
                'enum'              => ['asc', 'desc'],
                'sanitize_callback' => 'sanitize_text_field',
            ],
            'q'        => [
                'type'              => 'string',
                'default'           => '',
                'sanitize_callback' => 'sanitize_text_field',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function root_arg(): array
    {
        return [
            'type'              => 'string',
            'default'           => PathGuard::ROOT_SHARED,
            'enum'              => PathGuard::roots(),
            'sanitize_callback' => 'sanitize_text_field',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function path_arg(): array
    {
        return [
            'type'              => 'string',
            'default'           => '/',
            'sanitize_callback' => 'sanitize_text_field',
        ];
    }

    /**
     * GET /files
     */
    public static function list_files(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $root = (string) $request->get_param('root');
        $raw  = (string) $request->get_param('path');
        $q    = trim((string) $request->get_param('q'));

        if (!PathGuard::can_access_root($root)) {
            return self::error('asfm_forbidden', '无权访问该存储空间。', 403);
        }

        $path = PathGuard::normalize($raw);

        if (is_wp_error($path)) {
            return $path;
        }

        $page     = max(1, (int) $request->get_param('page'));
        $per_page = min(100, max(1, (int) $request->get_param('per_page')));
        $sort     = (string) $request->get_param('sort');
        $order    = (string) $request->get_param('order');

        if ($q !== '') {
            $rows    = FilesRepo::search($root, $q, 100);
            $entries = array_map([self::class, 'entry_from_index'], $rows);
            $total   = count($entries);
            $entries = array_slice($entries, ($page - 1) * $per_page, $per_page);
        } else {
            $abs = PathGuard::resolve($root, $path);

            if (is_wp_error($abs)) {
                return $abs;
            }

            if (!is_dir($abs)) {
                return self::error('asfm_not_found', '目录不存在。', 404);
            }

            $entries = Storage::list_dir($abs, $path);
            $entries = self::sort_entries($entries, $sort, $order);
            $total   = count($entries);
            $entries = array_slice($entries, ($page - 1) * $per_page, $per_page);
        }

        return rest_ensure_response(
            [
                'root'        => $root,
                'path'        => $path,
                'search'      => $q,
                'breadcrumb'  => self::breadcrumb($root, $path),
                'entries'     => $entries,
                'total'       => $total,
                'page'        => $page,
                'per_page'    => $per_page,
                'total_pages' => (int) ceil($total / $per_page),
                'can_write'   => Quota::can_upload(),
            ]
        );
    }

    /**
     * GET /files/tree
     */
    public static function tree(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $root = (string) $request->get_param('root');
        $raw  = (string) $request->get_param('path');

        if (!PathGuard::can_access_root($root)) {
            return self::error('asfm_forbidden', '无权访问该存储空间。', 403);
        }

        $path = PathGuard::normalize($raw);

        if (is_wp_error($path)) {
            return $path;
        }

        $abs = PathGuard::resolve($root, $path);

        if (is_wp_error($abs)) {
            return $abs;
        }

        if (!is_dir($abs)) {
            return self::error('asfm_not_found', '目录不存在。', 404);
        }

        $dirs = [];

        foreach (Storage::list_dir($abs, $path) as $entry) {
            if ($entry['type'] !== 'dir') {
                continue;
            }

            $child_abs = rtrim($abs, '/\\') . '/' . $entry['name'];

            $dirs[] = [
                'name'         => $entry['name'],
                'path'         => $entry['path'],
                'has_children' => Storage::has_children($child_abs),
            ];

            if (count($dirs) >= 200) {
                break;
            }
        }

        return rest_ensure_response(['root' => $root, 'path' => $path, 'dirs' => $dirs]);
    }

    /**
     * POST /files/reindex
     */
    public static function reindex(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $root = (string) $request->get_param('root');

        if (!PathGuard::is_root($root)) {
            return self::error('asfm_invalid_root', '未知的存储空间。', 400);
        }

        $count = Indexer::rebuild($root);

        if (is_wp_error($count)) {
            return $count;
        }

        return rest_ensure_response(['root' => $root, 'indexed' => $count]);
    }

    /**
     * @param array<string, mixed> $row 索引行。
     * @return array<string, mixed>
     */
    private static function entry_from_index(array $row): array
    {
        $rel  = (string) ($row['rel_path'] ?? '/');
        $name = basename($rel);
        $size = (int) ($row['size'] ?? 0);
        $time = isset($row['updated_at']) ? (int) strtotime((string) $row['updated_at']) : 0;

        return [
            'name'        => $name,
            'path'        => $rel,
            'type'        => 'file',
            'size'        => $size,
            'size_human'  => Storage::format_bytes($size),
            'mtime'       => $time,
            'mtime_human' => $time > 0 ? gmdate('Y-m-d H:i', $time) : '',
            'ext'         => (string) ($row['ext'] ?? ''),
            'mime'        => (string) ($row['mime'] ?? ''),
            'is_image'    => false,
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $entries 条目。
     * @return array<int, array<string, mixed>>
     */
    private static function sort_entries(array $entries, string $sort, string $order): array
    {
        $dir = $order === 'desc' ? -1 : 1;

        usort(
            $entries,
            static function (array $a, array $b) use ($sort, $dir): int {
                if ($a['type'] !== $b['type']) {
                    return $a['type'] === 'dir' ? -1 : 1;
                }

                $result = match ($sort) {
                    'size'  => $a['size'] <=> $b['size'],
                    'mtime' => $a['mtime'] <=> $b['mtime'],
                    'type'  => strcasecmp((string) $a['ext'], (string) $b['ext']),
                    default => strnatcasecmp((string) $a['name'], (string) $b['name']),
                };

                return $result * $dir;
            }
        );

        return $entries;
    }

    /**
     * @return array<int, array{name:string,path:string}>
     */
    private static function breadcrumb(string $root, string $path): array
    {
        $label = $root === PathGuard::ROOT_PERSONAL ? '个人空间' : '共享空间';
        $items = [['name' => $label, 'path' => '/']];

        $cursor = '';

        foreach (array_filter(explode('/', $path)) as $segment) {
            $cursor .= '/' . $segment;
            $items[] = ['name' => $segment, 'path' => $cursor];
        }

        return $items;
    }
}
