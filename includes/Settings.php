<?php
/**
 * 设置：默认值、字段定义、注册与清洗。
 *
 * 所有设置集中存在单个 option（asfm_settings）里，便于一次读取、整体校验。
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

namespace AuroraStar\FileManager;

if (!defined('ABSPATH')) {
    exit;
}

final class Settings
{
    public const OPTION = 'asfm_settings';
    public const GROUP  = 'asfm_settings_group';
    public const PAGE   = 'asfm-settings';

    /**
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        return [
            // 常规
            'enabled'              => true,
            'read_only'            => false,
            // 存储
            'base_dir'             => 'aurora-star-filemanager',
            'trash_retention_days' => 30,
            // 上传
            'max_file_size_mb'     => 64,
            'chunk_size_kb'        => 2048,
            'max_sessions'         => 3,
            'quota_mb'             => 1024,
            'quota_files'          => 5000,
            'image_reencode'       => true,
            // 类型
            'allowed_ext_mode'     => 'whitelist',
            'allowed_ext'          => 'jpg jpeg png gif webp avif bmp ico pdf doc docx xls xlsx ppt pptx txt md csv rtf odt ods zip rar 7z tar gz bz2 mp3 wav ogg m4a mp4 webm mov json xml yml yaml html css js ts woff woff2 ttf otf',
            'blocked_ext'          => 'php phtml phar inc htaccess ini sh bash exe dll so dylib bat cmd cgi pl py rb jsp aspx cer jar class vbs ps1',
            'allow_svg'            => false,
            'allow_installers'     => true,
            'installer_max_mb'     => 512,
            'clamav_enabled'       => false,
            // 下载
            'allow_anonymous'      => true,
            'daily_limit_gb'       => 2,
            'anon_rate_mbps'       => 2,
            'user_rate_mbps'       => 8,
            'stable_link'          => true,
            // 前台
            'frontend_enabled'     => true,
            'homepage_downloads'   => false,
            'front_max_width'      => 1200,
            'homepage_cat_order'   => [],
            'per_page'             => 12,
            'card_bg_opacity'      => 40,
            'card_mask_opacity'    => 80,
            'platforms'            => "windows=Windows
macos=macOS
linux=Linux
android=Android
ios=iOS",
            'front_title'          => '下载中心',
            'front_subtitle'       => '软件、驱动与素材，支持多条下载线路。',
            // 审计
            'audit_retention_days' => 90,
            'delete_data'          => false,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function all(): array
    {
        $saved = get_option(self::OPTION, []);

        if (!is_array($saved)) {
            $saved = [];
        }

        return array_merge(self::defaults(), $saved);
    }

    /**
     * @param string $key 设置键。
     * @param mixed  $fallback 兜底值。
     * @return mixed
     */
    public static function get(string $key, $fallback = null)
    {
        $all = self::all();

        return $all[$key] ?? $fallback;
    }

    /**
     * 字段定义：分组 => [键 => [标签, 类型, 说明]]。
     *
     * 类型：checkbox | number | text | textarea | select
     *
     * @return array<string, array<string, array{0:string,1:string,2:string}>>
     */
    public static function fields(): array
    {
        return [
            'general'  => [
                'enabled'   => ['启用插件', 'checkbox', '关闭后后台与前台下载全部停用。'],
                'read_only' => ['只读模式', 'checkbox', '开启后禁止一切写操作，仅可浏览与下载。'],
            ],
            'storage'  => [
                'base_dir'             => ['沙箱目录名', 'text', '位于 uploads 下的目录名，只允许字母数字与 - _ .。'],
                'trash_retention_days' => ['回收站保留天数', 'number', '超期由定时任务清理。'],
            ],
            'upload'   => [
                'max_file_size_mb' => ['单文件上限（MB）', 'number', '实际生效值还会受 PHP 的 upload_max_filesize / post_max_size 限制。'],
                'chunk_size_kb'    => ['分片大小（KB）', 'number', '建议 1–4 MB，需小于 post_max_size。'],
                'max_sessions'     => ['并发上传会话', 'number', '同一用户同时进行的分片上传数。'],
                'quota_mb'         => ['用户总容量（MB）', 'number', '0 表示不限；按用户统计。'],
                'quota_files'      => ['文件数上限', 'number', '0 表示不限。'],
                'image_reencode'   => ['图片重编码', 'checkbox', '上传图片重新编码，丢弃 EXIF 与尾部附加数据。'],
            ],
            'types'    => [
                'allowed_ext_mode' => ['类型策略', 'select', '白名单最安全；安装包不受白名单限制，单独控制。'],
                'allowed_ext'      => ['允许的扩展名', 'textarea', '空格或逗号分隔。'],
                'blocked_ext'      => ['硬禁扩展名', 'textarea', '始终拒绝，不受策略模式影响。'],
                'allow_svg'        => ['允许 SVG', 'checkbox', 'SVG 可携带脚本，默认关闭。'],
                'allow_installers' => ['允许安装包', 'checkbox', 'exe / msi / dmg 等，只允许经下载条目发布。'],
                'installer_max_mb' => ['安装包上限（MB）', 'number', '单独于普通文件上限。'],
                'clamav_enabled'   => ['ClamAV 扫描', 'checkbox', '需要服务器安装 clamd；关闭时页面显示"未扫描"。'],
            ],
            'download' => [
                'allow_anonymous' => ['允许匿名下载', 'checkbox', '本期固定开启；登录下载为预留项。'],
                'daily_limit_gb'  => ['匿名每日流量（GB）', 'number', '0 表示不限；按 IP 统计。'],
                'anon_rate_mbps'  => ['匿名限速（MB/s）', 'number', '0 表示不限速；与 X-Sendfile 互斥。'],
                'user_rate_mbps'  => ['登录限速（MB/s）', 'number', '0 表示不限速。'],
                'stable_link'     => ['启用稳定直链', 'checkbox', '关闭后只提供 2 小时有效的签名链接。'],
            ],
            'frontend' => [
                'frontend_enabled'   => ['启用前台下载站', 'checkbox', '关闭后仅保留后台下载接口。'],
                'homepage_downloads' => ['首页展示下载中心', 'checkbox', '启用后站点首页改为显示下载中心（分类卡片与筛选）；关闭则保持主题首页。'],
                'per_page'         => ['列表每页条数', 'number', '下载站列表分页大小。'],
                'card_bg_opacity'  => ['卡片背景透明度（%）', 'number', '0–100，默认 40；截图虚化背景的不透明度。'],
                'card_mask_opacity' => ['卡片白色遮罩（%）', 'number', '0–100，默认 80；越大文字越清晰，0 为不遮。'],
                'platforms'        => ['软件平台', 'textarea', '每行一个：key=名称，例如 windows=Windows。前台筛选、元框与自动分类都按这里生成。'],
                'front_title'      => ['下载站标题', 'text', '下载站名称：用于下载中心标题、面包屑与聚合页浏览器标题前缀。'],
                'front_subtitle'   => ['下载站副标题', 'text', '主页标题下的一句说明。'],
                'front_max_width'  => ['首页内容最大宽度（px）', 'number', '下载中心首页内容区最大宽度，默认 1200；按主题导航/容器宽度调整。单条详情页不受影响。'],
                'homepage_cat_order' => ['首页大分类排序', 'category_order', '拖动或用上下按钮调整下载中心首页大分类顺序；首页分类导航与分区会同步。未排入的新分类默认排在最后。'],
            ],
            'audit'    => [
                'audit_retention_days' => ['审计保留天数', 'number', '超期分批删除。'],
                'delete_data'          => ['卸载时删除数据', 'checkbox', '勾选后卸载会删除数据表与文件索引，不可恢复。'],
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function sections(): array
    {
        return [
            'general'  => '常规',
            'storage'  => '存储',
            'upload'   => '上传',
            'types'    => '文件类型与安装包',
            'download' => '下载',
            'frontend' => '前台下载站',
            'audit'    => '审计与数据',
        ];
    }

    public static function register(): void
    {
        register_setting(
            self::GROUP,
            self::OPTION,
            [
                'type'              => 'array',
                'sanitize_callback' => [self::class, 'sanitize'],
                'default'           => self::defaults(),
            ]
        );

        foreach (self::sections() as $section => $label) {
            add_settings_section(
                'asfm_section_' . $section,
                $label,
                static function () use ($section): void {
                    echo '<p class="description">' . esc_html(self::section_hint($section)) . '</p>';
                },
                self::PAGE
            );

            foreach (self::fields()[$section] as $key => $field) {
                add_settings_field(
                    'asfm_field_' . $key,
                    esc_html($field[0]),
                    [self::class, 'render_field'],
                    self::PAGE,
                    'asfm_section_' . $section,
                    [
                        'key'  => $key,
                        'type' => $field[1],
                        'desc' => $field[2],
                    ]
                );
            }
        }
    }

    private static function section_hint(string $section): string
    {
        $hints = [
            'general'  => '插件的总开关与只读模式。',
            'storage'  => '文件实际存放在 uploads 下的沙箱目录，不会访问主题与插件源码。',
            'upload'   => '单文件上限会与 PHP 配置取较小值。',
            'types'    => '扩展名白名单 + MIME 双重校验；硬禁清单不可绕过。',
            'download' => '匿名下载默认开启，按 IP 限速；X-Sendfile 开启时限速失效。',
            'frontend' => '下载条目的列表页、单条目页与标签归档。',
            'audit'    => '审计记录与卸载行为。',
        ];

        return $hints[$section] ?? '';
    }

    /**
     * @param array<string, mixed> $args 字段参数。
     */
    public static function render_field(array $args): void
    {
        $key   = (string) ($args['key'] ?? '');
        $type  = (string) ($args['type'] ?? 'text');
        $desc  = (string) ($args['desc'] ?? '');
        $value = self::get($key);
        $name  = self::OPTION . '[' . $key . ']';

        switch ($type) {
            case 'checkbox':
                printf(
                    '<label><input type="checkbox" name="%1$s" value="1" %2$s> %3$s</label>',
                    esc_attr($name),
                    checked((bool) $value, true, false),
                    esc_html($desc)
                );
                return;

            case 'number':
                printf(
                    '<input type="number" class="small-text" name="%1$s" value="%2$s" min="0" step="1"> <span class="description">%3$s</span>',
                    esc_attr($name),
                    esc_attr((string) $value),
                    esc_html($desc)
                );
                return;

            case 'textarea':
                printf(
                    '<textarea name="%1$s" rows="3" class="large-text code">%2$s</textarea><p class="description">%3$s</p>',
                    esc_attr($name),
                    esc_textarea((string) $value),
                    esc_html($desc)
                );
                return;

            case 'category_order':
                $terms = CategoryOrder::top_terms(false);

                echo '<div class="asfm-cat-order" data-asfm-cat-order>';
                echo '<input type="hidden" name="' . esc_attr($name) . '" value="' . esc_attr(implode(',', array_map(static fn($term): int => (int) $term->term_id, $terms))) . '" data-asfm-cat-order-input>';

                if ($terms === []) {
                    echo '<p>' . esc_html('还没有大分类。先到「下载条目 → 下载分类」创建顶级分类，再回来排序。') . '</p>';
                } else {
                    echo '<ol class="asfm-cat-order__list">';

                    foreach ($terms as $index => $term) {
                        $term_id = (int) $term->term_id;
                        $name_attr = sprintf('上移 %s', (string) $term->name);
                        $down_attr = sprintf('下移 %s', (string) $term->name);

                        echo '<li class="asfm-cat-order__item" draggable="true" data-term-id="' . esc_attr((string) $term_id) . '">';
                        echo '<span class="asfm-cat-order__handle" aria-hidden="true">⋮⋮</span>';
                        echo '<span class="asfm-cat-order__num">' . esc_html(sprintf('%02d', $index + 1)) . '</span>';
                        echo '<span class="asfm-cat-order__name">' . esc_html((string) $term->name) . '</span>';
                        echo '<span class="asfm-cat-order__count">' . esc_html(sprintf('%s 个下载', number_format_i18n((int) $term->count))) . '</span>';
                        echo '<button type="button" class="asfm-cat-order__move" data-dir="up" aria-label="' . esc_attr($name_attr) . '"' . ($index === 0 ? ' disabled' : '') . '>↑</button>';
                        echo '<button type="button" class="asfm-cat-order__move" data-dir="down" aria-label="' . esc_attr($down_attr) . '"' . ($index === count($terms) - 1 ? ' disabled' : '') . '>↓</button>';
                        echo '</li>';
                    }

                    echo '</ol>';
                }

                echo '<p class="description">' . esc_html($desc) . '</p>';
                echo '</div>';
                return;
            case 'select':
                $options = [
                    'whitelist' => '白名单（推荐）',
                    'blacklist' => '黑名单',
                    'images'    => '仅图片',
                ];
                printf('<select name="%1$s">', esc_attr($name));
                foreach ($options as $opt => $label) {
                    printf(
                        '<option value="%1$s" %2$s>%3$s</option>',
                        esc_attr($opt),
                        selected((string) $value, $opt, false),
                        esc_html($label)
                    );
                }
                printf('</select><p class="description">%s</p>', esc_html($desc));
                return;

            default:
                printf(
                    '<input type="text" class="regular-text" name="%1$s" value="%2$s"> <span class="description">%3$s</span>',
                    esc_attr($name),
                    esc_attr((string) $value),
                    esc_html($desc)
                );
        }
    }

    /**
     * 清洗设置：以默认值为骨架，只接受已知键。
     *
     * @param mixed $input 原始输入。
     * @return array<string, mixed>
     */
    public static function sanitize($input): array
    {
        if (!is_array($input)) {
            $input = [];
        }

        $defaults = self::defaults();
        $clean    = [];

        foreach (self::fields() as $section) {
            foreach ($section as $key => $field) {
                $type = $field[1];
                $raw  = $input[$key] ?? null;

                switch ($type) {
                    case 'checkbox':
                        $clean[$key] = !empty($raw);
                        break;

                    case 'number':
                        $clean[$key] = max(0, (int) $raw);
                        break;

                    case 'select':
                        $clean[$key] = in_array($raw, ['whitelist', 'blacklist', 'images'], true)
                            ? (string) $raw
                            : (string) $defaults[$key];
                        break;

                    case 'textarea':
                        $clean[$key] = $key === 'platforms'
                            ? Platforms::sanitize((string) $raw)
                            : self::sanitize_ext_list((string) $raw);
                        break;

                    case 'category_order':
                        $clean[$key] = CategoryOrder::normalize($raw);
                        break;

                    default:
                        $clean[$key] = sanitize_text_field((string) $raw);
                }
            }
        }

        // 沙箱目录名只允许安全字符，且不能为空、不能是 . 或 ..。
        $clean['base_dir'] = self::safe_base_dir((string) $clean['base_dir']);

        // 匿名下载为固定策略，避免被误关。
        $clean['allow_anonymous'] = true;

        // 数值下限。
        $clean['chunk_size_kb']        = max(256, (int) $clean['chunk_size_kb']);
        $clean['max_file_size_mb']     = max(1, (int) $clean['max_file_size_mb']);
        $clean['installer_max_mb']     = max(1, (int) $clean['installer_max_mb']);
        $clean['per_page']             = min(100, max(1, (int) $clean['per_page']));
        $clean['front_max_width']      = min(1920, max(640, (int) $clean['front_max_width']));
        $clean['audit_retention_days'] = max(1, (int) $clean['audit_retention_days']);
        $clean['card_bg_opacity']      = max(0, min(100, (int) $clean['card_bg_opacity']));
        $clean['card_mask_opacity']    = max(0, min(100, (int) $clean['card_mask_opacity']));

        return $clean;
    }

    /**
     * 扩展名列表：小写、去点、去重、空格归一。
     */
    public static function sanitize_ext_list(string $raw): string
    {
        $parts = preg_split('/[\s,;]+/', strtolower($raw)) ?: [];
        $parts = array_map(static fn(string $ext): string => ltrim(trim($ext), '.'), $parts);
        $parts = array_filter($parts, static fn(string $ext): bool => $ext !== '' && preg_match('/^[a-z0-9]{1,16}$/', $ext));
        $parts = array_values(array_unique($parts));

        return implode(' ', $parts);
    }

    /**
     * 校验沙箱目录名：仅字母数字与 - _ .，且拒绝 . / .. / 隐藏目录。
     */
    public static function safe_base_dir(string $dir): string
    {
        $default = (string) self::defaults()['base_dir'];

        if ($dir === '' || $dir === '.' || $dir === '..' || $dir[0] === '.') {
            return $default;
        }

        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $dir)) {
            return $default;
        }

        return $dir;
    }

    /**
     * 沙箱根目录绝对路径（不带尾部斜杠）。
     */
    public static function storage_path(): string
    {
        $uploads = wp_upload_dir();
        $base    = self::safe_base_dir((string) self::get('base_dir', 'aurora-star-filemanager'));

        return rtrim((string) $uploads['basedir'], '/\\') . '/' . $base;
    }
}
