<?php
/**
 * 下载中心首页大分类排序。
 *
 * 排序保存在设置 asfm_settings['homepage_cat_order']（顶级分类 term_id 列表）。
 * 未在列表中的分类（例如新创建的分类）排在已排序分类之后。
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

namespace AuroraStar\FileManager;

use AuroraStar\FileManager\Cpt\DownloadPostType;

if (!defined('ABSPATH')) {
    exit;
}

final class CategoryOrder
{
    /**
     * 清洗排序值：只保留正整数 term_id，去重并保持顺序。
     *
     * @param mixed $raw 逗号分隔字符串或数组。
     * @return int[]
     */
    public static function normalize($raw): array
    {
        if (is_string($raw)) {
            $raw = preg_split('/[\s,]+/', $raw) ?: [];
        }

        if (!is_array($raw)) {
            return [];
        }

        $ids = [];

        foreach ($raw as $value) {
            if (is_array($value) || is_object($value)) {
                continue;
            }

            $id = (int) $value;

            if ($id > 0 && !in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * 已保存的排序。
     *
     * @return int[]
     */
    public static function saved(): array
    {
        return self::normalize(Settings::get('homepage_cat_order', []));
    }

    /**
     * 按保存的排序返回顶级分类；新分类自动排在最后。
     *
     * @param bool $hide_empty 是否跳过没有已发布条目的分类。
     * @return \WP_Term[]
     */
    public static function top_terms(bool $hide_empty = true): array
    {
        $terms = get_terms(
            [
                'taxonomy'   => DownloadPostType::TAX_CAT,
                'hide_empty' => $hide_empty,
                'parent'     => 0,
                'orderby'    => 'name',
                'order'      => 'ASC',
            ]
        );

        if (is_wp_error($terms) || !is_array($terms)) {
            return [];
        }

        return self::sort_terms($terms, self::saved());
    }

    /**
     * 按给定 term_id 顺序重排分类对象。
     *
     * @param array<int, mixed> $terms 分类对象（WP_Term）或 term_id。
     * @param int[]             $order 期望的 term_id 顺序。
     * @return array<int, mixed>
     */
    public static function sort_terms(array $terms, array $order): array
    {
        $positions = [];

        foreach (array_values(self::normalize($order)) as $position => $id) {
            $positions[$id] = $position;
        }

        $rows = [];

        foreach (array_values($terms) as $index => $term) {
            $id = is_object($term) ? (int) ($term->term_id ?? 0) : (int) $term;

            $rows[] = [
                'term'     => $term,
                'position' => $positions[$id] ?? PHP_INT_MAX,
                'index'    => $index,
            ];
        }

        usort(
            $rows,
            static function (array $a, array $b): int {
                if ($a['position'] !== $b['position']) {
                    return $a['position'] <=> $b['position'];
                }

                return $a['index'] <=> $b['index'];
            }
        );

        return array_column($rows, 'term');
    }
}
