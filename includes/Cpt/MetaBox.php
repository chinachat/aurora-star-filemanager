<?php
/**
 * 下载条目元框：关联文件、版本、平台、许可、置顶。
 *
 * 文件选择器在 M7 接入文件索引后完善，这里先提供文件 ID 与只读校验值展示。
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

namespace AuroraStar\FileManager\Cpt;

use AuroraStar\FileManager\Capabilities;
use AuroraStar\FileManager\DB\FilesRepo;
use AuroraStar\FileManager\Platforms;

if (!defined('ABSPATH')) {
    exit;
}

final class MetaBox
{
    public const NONCE_ACTION = 'asfm_save_download';
    public const NONCE_NAME   = 'asfm_download_nonce';

    /** @var string[] */
    private const PLATFORMS = ['windows', 'macos', 'linux', 'android', 'ios'];

    /** @var string[] */
    private const LICENSES = ['free', 'oss', 'trial', 'commercial'];

    public static function register(): void
    {
        add_action('add_meta_boxes', [self::class, 'add']);
        add_action('save_post_' . DownloadPostType::POST_TYPE, [self::class, 'save'], 10, 2);
    }

    public static function add(): void
    {
        add_meta_box(
            'asfm_download_meta',
            '下载设置',
            [self::class, 'render'],
            DownloadPostType::POST_TYPE,
            'normal',
            'high'
        );
    }

    /**
     * @param \WP_Post $post 当前文章。
     */
    public static function render($post): void
    {
        $file_id   = (int) get_post_meta($post->ID, '_asfm_file_id', true);
        $version   = (string) get_post_meta($post->ID, '_asfm_version', true);
        $platform  = get_post_meta($post->ID, '_asfm_platform', true);
        $license   = (string) get_post_meta($post->ID, '_asfm_license', true);
        $pinned    = (bool) get_post_meta($post->ID, '_asfm_pinned', true);
        $size      = (int) get_post_meta($post->ID, '_asfm_size', true);
        $sha256    = (string) get_post_meta($post->ID, '_asfm_sha256', true);

        $platform  = is_array($platform) ? $platform : [];
        $license   = $license !== '' ? $license : 'free';

        wp_nonce_field(self::NONCE_ACTION, self::NONCE_NAME);
        ?>
        <table class="form-table asfm-meta">
            <tr>
                <th><label for="asfm_file_id">关联文件</label></th>
                <td>
                    <?php $recent = FilesRepo::list_recent(200); ?>
                    <select id="asfm_file_id" name="asfm_file_id" class="regular-text">
                        <option value="0">— 不关联 —</option>
                        <?php
                        $found = false;

                        foreach ($recent as $item) :
                            $item_id = (int) $item['id'];

                            if ($item_id === $file_id) {
                                $found = true;
                            }
                            ?>
                            <option value="<?php echo esc_attr((string) $item_id); ?>" <?php selected($file_id, $item_id); ?>>
                                #<?php echo esc_html((string) $item_id); ?> ·
                                <?php echo esc_html((string) $item['original_name']); ?> ·
                                <?php echo esc_html(DownloadPostType::format_bytes((int) $item['size'])); ?>
                            </option>
                        <?php endforeach; ?>

                        <?php if ($file_id > 0 && !$found) : ?>
                            <option value="<?php echo esc_attr((string) $file_id); ?>" selected>#<?php echo esc_html((string) $file_id); ?>（不在最近列表）</option>
                        <?php endif; ?>
                    </select>
                    <p class="description">从已索引的文件中选择；没有目标文件时先在文件浏览里上传并重建索引。</p>
                    <?php if ($size > 0) : ?>
                        <p class="description">
                            大小：<code><?php echo esc_html(DownloadPostType::format_bytes($size)); ?></code>
                            <?php if ($sha256 !== '') : ?>
                                · SHA256：<code><?php echo esc_html($sha256); ?></code>
                            <?php endif; ?>
                        </p>
                    <?php endif; ?>
                </td>
            </tr>
            <tr>
                <th><label for="asfm_main_label">下载地址名称</label></th>
                <td>
                    <?php $main_label = (string) (get_post_meta($post->ID, '_asfm_main_label', true) ?: '本地下载'); ?>
                    <input type="text" class="regular-text" id="asfm_main_label" name="asfm_main_label"
                           value="<?php echo esc_attr($main_label); ?>" placeholder="本地下载">
                    <p class="description">下载页「下载地址」里第一行的名称，默认“本地下载”。</p>
                </td>
            </tr>
            <tr>
                <th><label for="asfm_version">版本</label></th>
                <td>
                    <input type="text" class="regular-text" id="asfm_version" name="asfm_version"
                           value="<?php echo esc_attr($version); ?>" placeholder="例如 2.3.1">
                </td>
            </tr>
            <tr>
                <th>平台</th>
                <td>
                    <?php foreach (Platforms::map() as $platform_key => $platform_name) : ?>
                        <label style="margin-right:14px">
                            <input type="checkbox" name="asfm_platform[]"
                                   value="<?php echo esc_attr($platform_key); ?>"
                                <?php checked(in_array($platform_key, $platform, true)); ?>>
                            <?php echo esc_html($platform_name); ?>
                        </label>
                    <?php endforeach; ?>
                </td>
            </tr>
            <tr>
                <th>分流下载</th>
                <td>
                    <?php
                    $mirrors = get_post_meta($post->ID, '_asfm_mirrors', true);
                    $mirrors = is_array($mirrors) ? $mirrors : [];
                    $drives  = ['百度网盘', '阿里云盘', '夸克网盘', '天翼云盘', '迅雷云盘', '115网盘', '蓝奏云', '123云盘', '自定义链接'];
                    $rows    = [];

                    foreach ($mirrors as $mirror) {
                        if (is_array($mirror)) {
                            $rows[] = $mirror;
                        }
                    }

                    $rows[] = ['label' => '', 'url' => '', 'code' => ''];
                    $rows[] = ['label' => '', 'url' => '', 'code' => ''];
                    ?>
                    <table class="widefat asfm-mirror-table">
                        <thead>
                            <tr><th style="width:140px">网盘</th><th style="width:150px">自定义名称</th><th>分享链接</th><th style="width:130px">提取码</th><th style="width:60px"></th></tr>
                        </thead>
                        <tbody id="asfm-mirror-rows">
                        <?php foreach ($rows as $row) : ?>
                            <?php
                            $label = (string) ($row['label'] ?? '');
                            $url   = (string) ($row['url'] ?? '');
                            $code  = (string) ($row['code'] ?? '');
                            $custom = ($label !== '' && $label !== '自定义链接' && !in_array($label, $drives, true)) ? '' : '';
                            ?>
                            <tr class="asfm-mirror-row">
                                <td>
                                    <select name="asfm_mirror_label[]">
                                        <option value="">— 选择网盘 —</option>
                                        <?php foreach ($drives as $drive) : ?>
                                            <option value="<?php echo esc_attr($drive); ?>" <?php selected($label, $drive); ?>><?php echo esc_html($drive); ?></option>
                                        <?php endforeach; ?>
                                        <?php if ($label !== '' && !in_array($label, $drives, true)) : ?>
                                            <option value="<?php echo esc_attr($label); ?>" selected><?php echo esc_html($label); ?></option>
                                        <?php endif; ?>
                                    </select>
                                </td>
                                <td><input type="text" class="regular-text asfm-mirror-custom" name="asfm_mirror_custom[]" value="<?php echo esc_attr($custom); ?>" placeholder="如：公司网盘"<?php echo $label === '自定义链接' ? '' : ' style="display:none"'; ?>></td>
                                <td><input type="url" class="large-text" name="asfm_mirror_url[]" value="<?php echo esc_attr($url); ?>" placeholder="https://pan.baidu.com/s/..."></td>
                                <td><input type="text" class="regular-text" name="asfm_mirror_code[]" value="<?php echo esc_attr($code); ?>" placeholder="如 abcd"></td>
                                <td><button type="button" class="button-link asfm-mirror-remove" aria-label="移除">移除</button></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <p><button type="button" class="button" id="asfm-mirror-add">+ 添加分流线路</button></p>
                    <p class="description">
                        选择网盘后填入分享链接；百度网盘等需要提取码的填在第三列。没有填写链接的行会自动忽略，前台不显示。
                    </p>
                </td>
            </tr>
            <tr>
                <th><label for="asfm_screenshots">文件截图</label></th>
                <td>
                    <?php
                    $screens = get_post_meta($post->ID, '_asfm_screenshots', true);
                    $ids     = self::screenshot_ids($screens);
                    ?>
                    <input type="hidden" id="asfm_screenshots" name="asfm_screenshots" value="<?php echo esc_attr(implode(',', $ids)); ?>">
                    <div class="asfm-shots-preview">
                        <?php foreach ($ids as $attachment_id) : ?>
                            <?php $thumb = wp_get_attachment_image_url($attachment_id, 'thumbnail'); ?>
                            <?php if (is_string($thumb) && $thumb !== '') : ?>
                                <img src="<?php echo esc_url($thumb); ?>" alt="">
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                    <p>
                        <button type="button" class="button" id="asfm-shots-add">从媒体库选择截图</button>
                        <button type="button" class="button-link" id="asfm-shots-clear">清空</button>
                    </p>
                    <p class="description">选中的图片会显示在下载页标题下方，可多选。</p>
                </td>
            </tr>
            <tr>
                <th><label for="asfm_license">许可证</label></th>
                <td>
                    <select id="asfm_license" name="asfm_license">
                        <?php foreach (self::LICENSES as $license_key) : ?>
                            <option value="<?php echo esc_attr($license_key); ?>" <?php selected($license, $license_key); ?>>
                                <?php echo esc_html(self::license_label($license_key)); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </td>
            </tr>
            <tr>
                <th>置顶</th>
                <td>
                    <label>
                        <input type="checkbox" name="asfm_pinned" value="1" <?php checked($pinned); ?>>
                        在下载站列表中置顶
                    </label>
                </td>
            </tr>
        </table>
        <?php
    }

    /**
     * @param int      $post_id 文章 ID。
     * @param \WP_Post $post    文章对象。
     */
    public static function save(int $post_id, $post): void
    {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        $nonce = isset($_POST[self::NONCE_NAME]) ? sanitize_text_field((string) wp_unslash($_POST[self::NONCE_NAME])) : '';

        if (!wp_verify_nonce($nonce, self::NONCE_ACTION)) {
            return;
        }

        if (!current_user_can(Capabilities::PUBLISH)) {
            return;
        }

        if ($post->post_type !== DownloadPostType::POST_TYPE) {
            return;
        }

        update_post_meta($post_id, '_asfm_file_id', absint($_POST['asfm_file_id'] ?? 0));

        $version = isset($_POST['asfm_version']) ? sanitize_text_field((string) wp_unslash($_POST['asfm_version'])) : '';
        update_post_meta($post_id, '_asfm_version', $version);

        $platform = isset($_POST['asfm_platform']) && is_array($_POST['asfm_platform'])
            ? array_values(array_intersect(self::PLATFORMS, array_map('sanitize_text_field', wp_unslash($_POST['asfm_platform']))))
            : [];
        update_post_meta($post_id, '_asfm_platform', $platform);

        PlatformCategories::sync($post_id);

        $license = isset($_POST['asfm_license']) ? sanitize_text_field((string) wp_unslash($_POST['asfm_license'])) : 'free';
        update_post_meta($post_id, '_asfm_license', in_array($license, self::LICENSES, true) ? $license : 'free');

        update_post_meta($post_id, '_asfm_pinned', !empty($_POST['asfm_pinned']) ? 1 : 0);

        $labels = isset($_POST['asfm_mirror_label']) && is_array($_POST['asfm_mirror_label']) ? wp_unslash($_POST['asfm_mirror_label']) : [];
        $urls   = isset($_POST['asfm_mirror_url']) && is_array($_POST['asfm_mirror_url']) ? wp_unslash($_POST['asfm_mirror_url']) : [];
        $codes  = isset($_POST['asfm_mirror_code']) && is_array($_POST['asfm_mirror_code']) ? wp_unslash($_POST['asfm_mirror_code']) : [];
        $customs = isset($_POST['asfm_mirror_custom']) && is_array($_POST['asfm_mirror_custom']) ? wp_unslash($_POST['asfm_mirror_custom']) : [];

        update_post_meta($post_id, '_asfm_mirrors', self::parse_mirror_rows($labels, $urls, $codes, $customs));

        $shots = isset($_POST['asfm_screenshots']) ? sanitize_text_field((string) wp_unslash($_POST['asfm_screenshots'])) : '';
        $ids   = array_values(array_filter(array_map('absint', explode(',', $shots))));
        update_post_meta($post_id, '_asfm_screenshots', $ids);

        $main_label = isset($_POST['asfm_main_label']) ? sanitize_text_field((string) wp_unslash($_POST['asfm_main_label'])) : '本地下载';
        update_post_meta($post_id, '_asfm_main_label', $main_label !== '' ? $main_label : '本地下载');

        $file_id = absint($_POST['asfm_file_id'] ?? 0);
        $file    = $file_id > 0 ? FilesRepo::find($file_id) : null;

        if (is_array($file)) {
            update_post_meta($post_id, '_asfm_size', (int) $file['size']);
            update_post_meta($post_id, '_asfm_sha256', (string) $file['sha256']);
        } else {
            update_post_meta($post_id, '_asfm_size', 0);
            update_post_meta($post_id, '_asfm_sha256', '');
        }
    }

    /**
     * 文本 → 结构化线路。
     *
     * @return array<int, array<string, string>>
     */
    /**
     * 下拉行（网盘 / 链接 / 提取码）→ 结构化线路。
     *
     * @param array<int, mixed> $labels 网盘名称。
     * @param array<int, mixed> $urls   链接。
     * @param array<int, mixed> $codes  提取码。
     * @param array<int, mixed> $customs 自定义名称。
     * @return array<int, array<string, string>>
     */
    public static function parse_mirror_rows(array $labels, array $urls, array $codes, array $customs = []): array
    {
        $rows = [];

        foreach ($labels as $index => $label) {
            $url   = esc_url_raw(trim((string) ($urls[$index] ?? '')));
            $label = sanitize_text_field((string) $label);
            $code  = sanitize_text_field((string) ($codes[$index] ?? ''));
            $custom = sanitize_text_field((string) ($customs[$index] ?? ''));

            if ($label === '自定义链接' || $label === '') {
                $label = $custom !== '' ? $custom : '自定义链接';
            }

            if ($url === '' || preg_match('#^https?://#i', $url) !== 1) {
                continue;
            }

            $rows[] = [
                'label'   => $label !== '' ? $label : '自定义链接',
                'kind'    => 'external',
                'file_id' => '0',
                'url'     => $url,
                'code'    => $code,
            ];
        }

        return $rows;
    }
    public static function parse_mirrors(string $text): array
    {
        $rows = [];

        foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $line) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }

            $parts = array_map('trim', explode('|', $line));
            $label = sanitize_text_field($parts[0] ?? '');
            $kind  = strtolower($parts[1] ?? 'external');
            $target = $parts[2] ?? '';
            $code   = sanitize_text_field($parts[3] ?? '');

            if ($label === '') {
                continue;
            }

            if ($kind === 'internal') {
                $file_id = absint($target);

                if ($file_id <= 0) {
                    continue;
                }

                $rows[] = ['label' => $label, 'kind' => 'internal', 'file_id' => (string) $file_id, 'url' => '', 'code' => $code];
                continue;
            }

            if (preg_match('#^https?://#i', $target) !== 1) {
                continue;
            }

            $rows[] = ['label' => $label, 'kind' => 'external', 'file_id' => '0', 'url' => esc_url_raw($target), 'code' => $code];
        }

        return $rows;
    }

    /**
     * @param mixed $mirrors 元数据。
     */
    /**
     * @param mixed $raw 元数据。
     * @return int[]
     */
    public static function screenshot_ids($raw): array
    {
        if (!is_array($raw)) {
            return [];
        }

        $ids = [];

        foreach ($raw as $value) {
            if (is_numeric($value)) {
                $id = (int) $value;

                if ($id > 0) {
                    $ids[] = $id;
                }
            }
        }

        return array_values(array_unique($ids));
    }
    public static function parse_screenshots(string $text): array
    {
        $urls = [];

        foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $line) {
            $url = esc_url_raw(trim($line));

            if ($url !== '' && preg_match('#^https?://#i', $url) === 1) {
                $urls[] = $url;
            }
        }

        return array_values(array_unique($urls));
    }

    public static function mirrors_to_text($mirrors): string
    {
        if (!is_array($mirrors)) {
            return '';
        }

        $lines = [];

        foreach ($mirrors as $mirror) {
            if (!is_array($mirror)) {
                continue;
            }

            $lines[] = implode(' | ', [
                (string) ($mirror['label'] ?? ''),
                (string) ($mirror['kind'] ?? 'external'),
                (string) (($mirror['kind'] ?? '') === 'internal' ? ($mirror['file_id'] ?? '') : ($mirror['url'] ?? '')),
                (string) ($mirror['code'] ?? ''),
            ]);
        }

        return implode("\n", $lines);
    }

    public static function platform_label(string $key): string
    {
        $labels = [
            'windows' => 'Windows',
            'macos'   => 'macOS',
            'linux'   => 'Linux',
            'android' => 'Android',
            'ios'     => 'iOS',
        ];

        return $labels[$key] ?? Platforms::label((string) $key);
    }

    public static function license_label(string $key): string
    {
        $labels = [
            'free'       => '免费',
            'oss'        => '开源',
            'trial'      => '试用',
            'commercial' => '商业',
        ];

        return $labels[$key] ?? $key;
    }
}
