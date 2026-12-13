<?php
/**
 * 下载站归档模板。
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

use AuroraStar\FileManager\Settings;

if (!defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.Security.NonceVerification.Recommended
$platform = isset($_GET['platform']) ? sanitize_text_field((string) wp_unslash($_GET['platform'])) : '';
$search   = isset($_GET['s']) ? sanitize_text_field((string) wp_unslash($_GET['s'])) : '';
// phpcs:enable

$front = Settings::all();

get_header();
?>
<main class="asfm-front asfm-front--archive">
    <header class="asfm-front__head">
        <h1><?php echo esc_html((string) ($front['front_title'] ?? '下载中心')); ?></h1>
        <p><?php echo esc_html((string) ($front['front_subtitle'] ?? '')); ?></p>
    </header>

    <form class="asfm-filter" method="get" action="<?php echo esc_url((string) get_post_type_archive_link('asfm_download')); ?>">
        <select name="platform">
            <option value="">全部平台</option>
            <?php foreach (['windows' => 'Windows', 'macos' => 'macOS', 'linux' => 'Linux', 'android' => 'Android', 'ios' => 'iOS'] as $value => $label) : ?>
                <option value="<?php echo esc_attr($value); ?>" <?php selected($platform, $value); ?>><?php echo esc_html($label); ?></option>
            <?php endforeach; ?>
        </select>
        <input type="search" name="s" value="<?php echo esc_attr($search); ?>" placeholder="搜索下载…">
        <button type="submit">筛选</button>
    </form>

    <?php
    echo do_shortcode(
        sprintf(
            '[asfm_downloads groupby="cat" platform="%s" search="%s"]',
            esc_attr($platform),
            esc_attr($search)
        )
    );
    ?>
</main>
<?php
get_footer();
