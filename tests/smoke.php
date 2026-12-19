<?php
/**
 * M0 冒烟测试：不依赖 WordPress，用最小函数桩跑通插件启动链路。
 *
 * 运行：
 *   tools\php\php.exe aurora-star-filemanager\tests\smoke.php
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '1');

$GLOBALS['asfm_errors'] = [];

set_error_handler(
    static function (int $no, string $msg, string $file = '', int $line = 0): bool {
        $GLOBALS['asfm_errors'][] = sprintf('%s in %s:%d', $msg, $file, $line);

        return true;
    }
);

// ---------------------------------------------------------------------------
// WordPress 函数桩
// ---------------------------------------------------------------------------

define('ABSPATH', __DIR__ . '/wp/');
define('WPINC', 'wp-includes');
define('ARRAY_A', 'ARRAY_A');
define('HOUR_IN_SECONDS', 3600);
define('DAY_IN_SECONDS', 86400);
define('MB_IN_BYTES', 1048576);

$GLOBALS['asfm_hooks']            = [];
$GLOBALS['asfm_options']          = [];
$GLOBALS['asfm_meta']             = [];
$GLOBALS['asfm_sql']              = [];
$GLOBALS['asfm_menu']             = [];
$GLOBALS['asfm_submenu']          = [];
$GLOBALS['asfm_cpt']              = [];
$GLOBALS['asfm_tax']              = [];
$GLOBALS['asfm_settings_sections'] = [];
$GLOBALS['asfm_settings_fields']  = [];
$GLOBALS['asfm_settings']          = [];
$GLOBALS['asfm_meta_boxes']       = [];
$GLOBALS['asfm_role_caps']        = [];
$GLOBALS['asfm_upload_dir']       = sys_get_temp_dir() . '/asfm-smoke-' . getmypid();
$GLOBALS['asfm_routes']           = [];

final class WP_Error
{
    public function __construct(
        private string $code = '',
        private string $message = '',
        private $data = null
    ) {
    }

    public function get_error_code(): string
    {
        return $this->code;
    }

    public function get_error_message(): string
    {
        return $this->message;
    }

    public function get_error_data()
    {
        return $this->data;
    }
}

final class WP_REST_Request
{
    /** @var array<string, mixed> */
    private array $params;

    public function __construct(array $params = [])
    {
        $this->params = $params;
    }

    public function get_param(string $key)
    {
        return $this->params[$key] ?? null;
    }

    public function get_params(): array
    {
        return $this->params;
    }
}

final class WP_REST_Response
{
    public function __construct(private $data = null, private int $status = 200)
    {
    }

    public function get_data()
    {
        return $this->data;
    }

    public function get_status(): int
    {
        return $this->status;
    }
}

function is_wp_error($thing): bool
{
    return $thing instanceof WP_Error;
}

function get_current_user_id(): int
{
    return 1;
}

function register_rest_route(string $namespace, string $route, array $args = []): bool
{
    $GLOBALS['asfm_routes'][$namespace . $route] = $args;

    return true;
}

function rest_ensure_response($data)
{
    return new WP_REST_Response($data);
}

function wp_json_encode($data, int $flags = 0)
{
    return json_encode($data, $flags);
}

function wp_salt(string $scheme = 'auth'): string
{
    return 'asfm-test-salt-' . $scheme;
}

function wp_check_filetype_and_ext(string $file, string $filename): array
{
    return [];
}

final class ASFM_WPDB_Stub
{
    public string $prefix = 'wp_';

    /** @var array<string, array<string, mixed>> */
    public array $uploads = [];

    /** @var array<int, array<string, mixed>> */
    public array $files = [];

    /** @var array<int, array<string, mixed>> */
    public array $shares = [];

    /** @var array<int, array<string, mixed>> */
    public array $audit = [];

    public int $share_seq = 0;

    public int $file_seq = 100;

    public function get_charset_collate(): string
    {
        return 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';
    }

    public function prepare(string $query, ...$args): string
    {
        if (count($args) === 1 && is_array($args[0])) {
            $args = $args[0];
        }

        foreach ($args as $arg) {
            $value = is_int($arg) || is_float($arg)
                ? (string) $arg
                : "'" . addslashes((string) $arg) . "'";

            $query = preg_replace_callback(
                '/%[sd]/',
                static fn(): string => $value,
                $query,
                1
            ) ?? $query;
        }

        return $query;
    }

    public function get_var(string $query)
    {
        if (str_contains($query, 'SHOW TABLES')) {
            return null;
        }

        if (str_contains($query, 'asfm_uploads') && str_contains($query, 'COUNT(*)')) {
            return count($this->uploads);
        }

        if (str_contains($query, 'asfm_files') && str_contains($query, 'path_hash')) {
            if (preg_match("/path_hash = '([^']+)'/", $query, $m)) {
                foreach ($this->files as $row) {
                    if (($row['path_hash'] ?? '') === $m[1]) {
                        return $row['id'] ?? 1;
                    }
                }
            }

            return null;
        }

        if (str_contains($query, 'asfm_files') && str_contains($query, 'COUNT(*)')) {
            return count($this->files);
        }

        return null;
    }

    public function get_results(string $query, $output = null): array
    {
        return [];
    }

    public function esc_like(string $text): string
    {
        return addcslashes($text, '_%\\');
    }

    public $insert_id = 0;

    public function insert(string $table, array $data)
    {
        if (str_contains($table, 'asfm_uploads')) {
            $this->uploads[(string) $data['upload_key']] = $data;

            return 1;
        }

        if (str_contains($table, 'asfm_files')) {
            $data['id'] = ++$this->file_seq;
            $this->files[$data['id']] = $data;
            $this->insert_id = $data['id'];

            return 1;
        }

        if (str_contains($table, 'asfm_shares')) {
            $data['id'] = ++$this->share_seq;
            $this->shares[$data['id']] = $data;
            $this->insert_id = $data['id'];

            return 1;
        }

        if (str_contains($table, 'asfm_audit')) {
            $data['id'] = count($this->audit) + 1;
            $this->audit[] = $data;

            return 1;
        }

        return 1;
    }

    public function update(string $table, array $data, array $where)
    {
        if (str_contains($table, 'asfm_uploads') && isset($where['upload_key'], $this->uploads[$where['upload_key']])) {
            $this->uploads[$where['upload_key']] = array_merge($this->uploads[$where['upload_key']], $data);
        }

        if (str_contains($table, 'asfm_shares') && isset($where['id'])) {
            $id = (int) $where['id'];

            if (isset($this->shares[$id])) {
                $this->shares[$id] = array_merge($this->shares[$id], $data);
            }
        }

        return 1;
    }

    public function delete(string $table, array $where)
    {
        if (str_contains($table, 'asfm_uploads') && isset($where['upload_key'])) {
            unset($this->uploads[$where['upload_key']]);
        }

        return 1;
    }

    public function get_row(string $query, $output = null)
    {
        if (str_contains($query, 'asfm_uploads')) {
            if (preg_match("/upload_key = '([^']+)'/", $query, $m)) {
                $row = $this->uploads[$m[1]] ?? null;

                if ($row !== null && preg_match('/user_id = (\d+)/', $query, $u)
                    && (int) $row['user_id'] !== (int) $u[1]) {
                    return null;
                }

                return $row;
            }
        }

        if (str_contains($query, 'asfm_shares')) {
            if (preg_match("/token_hash = '([^']+)'/", $query, $m)) {
                foreach ($this->shares as $row) {
                    if (($row['token_hash'] ?? '') === $m[1]) {
                        return $row;
                    }
                }
            }
        }

        if (str_contains($query, 'asfm_files')) {
            if (preg_match('/WHERE id = (\d+)/', $query, $m)) {
                return $this->files[(int) $m[1]] ?? null;
            }

            if (str_contains($query, 'SUM(size)')) {
                $bytes = 0;
                $count = 0;

                foreach ($this->files as $row) {
                    if (($row['deleted_at'] ?? null) === null && empty($row['is_dir'])) {
                        $bytes += (int) ($row['size'] ?? 0);
                        $count++;
                    }
                }

                return ['bytes' => $bytes, 'count' => $count];
            }
        }

        return null;
    }

    public function query(string $query)
    {
        return true;
    }
}

$GLOBALS['wpdb'] = new ASFM_WPDB_Stub();

function add_action(string $hook, $callback, int $priority = 10, int $args = 1): void
{
    $GLOBALS['asfm_hooks'][$hook][] = $callback;
}

function add_filter(string $hook, $callback, int $priority = 10, int $args = 1): void
{
    $GLOBALS['asfm_hooks'][$hook][] = $callback;
}

function add_shortcode(string $tag, $callback): void
{
    $GLOBALS['asfm_shortcodes'][$tag] = $callback;
}

function do_action(string $hook, ...$args): void
{
    foreach ($GLOBALS['asfm_hooks'][$hook] ?? [] as $callback) {
        $callback(...$args);
    }
}

function apply_filters(string $hook, $value, ...$args)
{
    foreach ($GLOBALS['asfm_hooks'][$hook] ?? [] as $callback) {
        $value = $callback($value, ...$args);
    }

    return $value;
}

function plugin_dir_path(string $file): string
{
    return rtrim(dirname($file), '/\\') . '/';
}

function plugin_dir_url(string $file): string
{
    return 'http://example.test/wp-content/plugins/aurora-star-filemanager/';
}

function plugin_basename(string $file): string
{
    return 'aurora-star-filemanager/' . basename($file);
}

function register_activation_hook(string $file, $callback): void
{
}

function register_deactivation_hook(string $file, $callback): void
{
}

function load_plugin_textdomain(string $domain, $deprecated = false, $path = ''): bool
{
    return true;
}

function is_admin(): bool
{
    return true;
}

function wp_upload_dir($time = null, bool $create_dir = true): array
{
    $base = $GLOBALS['asfm_upload_dir'];

    if ($create_dir && !is_dir($base)) {
        mkdir($base, 0777, true);
    }

    return [
        'path'    => $base,
        'url'     => 'http://example.test/wp-content/uploads',
        'basedir' => $base,
        'baseurl' => 'http://example.test/wp-content/uploads',
        'error'   => false,
    ];
}

function wp_mkdir_p(string $dir): bool
{
    return is_dir($dir) || mkdir($dir, 0777, true);
}

function get_option(string $key, $default = false)
{
    return array_key_exists($key, $GLOBALS['asfm_options']) ? $GLOBALS['asfm_options'][$key] : $default;
}

function add_option(string $key, $value = ''): bool
{
    if (array_key_exists($key, $GLOBALS['asfm_options'])) {
        return false;
    }

    $GLOBALS['asfm_options'][$key] = $value;

    return true;
}

function update_option(string $key, $value): bool
{
    $GLOBALS['asfm_options'][$key] = $value;

    return true;
}

function delete_option(string $key): bool
{
    unset($GLOBALS['asfm_options'][$key]);

    return true;
}

function set_transient(string $key, $value, int $expiration = 0): bool
{
    $GLOBALS['asfm_options']['_transient_' . $key] = $value;

    return true;
}

function get_transient(string $key)
{
    return $GLOBALS['asfm_options']['_transient_' . $key] ?? false;
}

function delete_transient(string $key): bool
{
    unset($GLOBALS['asfm_options']['_transient_' . $key]);

    return true;
}

function dbDelta($queries = []): array
{
    foreach ((array) $queries as $query) {
        $GLOBALS['asfm_sql'][] = $query;
    }

    return [];
}

function get_role(string $role)
{
    if ($role !== 'administrator') {
        return null;
    }

    return new class {
        public function add_cap(string $cap): void
        {
            $GLOBALS['asfm_role_caps'][$cap] = true;
        }

        public function remove_cap(string $cap): void
        {
            unset($GLOBALS['asfm_role_caps'][$cap]);
        }
    };
}

function current_user_can(string $cap): bool
{
    return true;
}

function register_post_type(string $type, array $args = []): void
{
    $GLOBALS['asfm_cpt'][$type] = $args;
}

function register_taxonomy(string $tax, $object_type, array $args = []): void
{
    $GLOBALS['asfm_tax'][$tax] = ['object' => $object_type, 'args' => $args];
}

function add_menu_page(string $title, string $menu_title, string $cap, string $slug, $callback = null, string $icon = '', $position = null): string
{
    $GLOBALS['asfm_menu'][] = compact('title', 'menu_title', 'cap', 'slug');

    return $slug;
}

function add_submenu_page(string $parent, string $title, string $menu_title, string $cap, string $slug, $callback = null)
{
    $GLOBALS['asfm_submenu'][] = compact('parent', 'title', 'menu_title', 'cap', 'slug');

    return $slug;
}

function add_meta_box(string $id, string $title, $callback, string $screen, string $context = 'advanced', string $priority = 'default'): void
{
    $GLOBALS['asfm_meta_boxes'][$id] = compact('title', 'callback', 'screen', 'context', 'priority');
}

function register_setting(string $group, string $name, array $args = []): void
{
    $GLOBALS['asfm_settings'][$group][$name] = $args;
}

function add_settings_section(string $id, string $title, $callback, string $page): void
{
    $GLOBALS['asfm_settings_sections'][$id] = compact('title', 'callback', 'page');
}

function add_settings_field(string $id, string $title, $callback, string $page, string $section, array $args = []): void
{
    $GLOBALS['asfm_settings_fields'][$id] = compact('title', 'callback', 'page', 'section', 'args');
}

function settings_fields(string $group): void
{
    echo '<input type="hidden" name="option_page" value="' . htmlspecialchars($group, ENT_QUOTES) . '">';
}

function do_settings_sections(string $page): void
{
    foreach ($GLOBALS['asfm_settings_sections'] as $id => $section) {
        if ($section['page'] !== $page) {
            continue;
        }

        echo '<h2>' . htmlspecialchars($section['title'], ENT_QUOTES) . '</h2>';

        if (is_callable($section['callback'])) {
            ($section['callback'])();
        }

        foreach ($GLOBALS['asfm_settings_fields'] as $field) {
            if ($field['page'] !== $page || $field['section'] !== $id) {
                continue;
            }

            echo '<p>';
            ($field['callback'])($field['args']);
            echo '</p>';
        }
    }
}

function submit_button(string $text = '保存更改'): void
{
    echo '<button type="submit" class="button button-primary">' . htmlspecialchars($text, ENT_QUOTES) . '</button>';
}

function wp_enqueue_style(string $handle, string $src = '', array $deps = [], $ver = false, string $media = 'all'): void
{
}

function wp_enqueue_script(string $handle, string $src = '', array $deps = [], $ver = false, bool $footer = false): void
{
}

function wp_localize_script(string $handle, string $name, array $data): bool
{
    return true;
}

function wp_set_script_translations(string $handle, string $domain, string $path = ''): bool
{
    return true;
}

function wp_create_nonce(string $action = '-1'): string
{
    return 'test-nonce';
}

function rest_url(string $path = ''): string
{
    return 'http://example.test/wp-json/' . ltrim($path, '/');
}

function admin_url(string $path = ''): string
{
    return 'http://example.test/wp-admin/' . ltrim($path, '/');
}

function site_url(string $path = ''): string
{
    return 'http://example.test/' . ltrim($path, '/');
}

function esc_url(string $url): string
{
    return htmlspecialchars($url, ENT_QUOTES);
}

function esc_url_raw(string $url): string
{
    return $url;
}

function esc_html(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES);
}

function esc_attr(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES);
}

function esc_textarea(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES);
}

function esc_html__(string $text, string $domain = 'default'): string
{
    return esc_html($text);
}

function __(string $text, string $domain = 'default'): string
{
    return $text;
}

function _e(string $text, string $domain = 'default'): void
{
    echo esc_html($text);
}

function checked($checked, $current = true, bool $echo = true)
{
    $result = ((string) $checked === (string) $current) ? 'checked="checked"' : '';

    if ($echo) {
        echo $result;
    }

    return $result;
}

function selected($selected, $current = true, bool $echo = true)
{
    $result = ((string) $selected === (string) $current) ? 'selected="selected"' : '';

    if ($echo) {
        echo $result;
    }

    return $result;
}

function wp_nonce_field(string $action = '-1', string $name = '_wpnonce', bool $referer = true, bool $echo = true)
{
    $field = '<input type="hidden" name="' . esc_attr($name) . '" value="test-nonce">';

    if ($echo) {
        echo $field;
    }

    return $field;
}

function wp_verify_nonce(string $nonce, string $action = '-1')
{
    return $nonce === 'test-nonce' ? 1 : false;
}

function sanitize_key($key): string
{
    return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $key)) ?? '';
}
function sanitize_text_field(string $text): string
{
    return trim(strip_tags($text));
}

function absint($value): int
{
    return abs((int) $value);
}

function wp_unslash($value)
{
    return $value;
}

function wp_die(string $message): void
{
    throw new RuntimeException('wp_die: ' . $message);
}

function flush_rewrite_rules(bool $hard = true): void
{
}

function number_format_i18n($number, int $decimals = 0): string
{
    return number_format((float) $number, $decimals);
}

function wp_count_posts(string $type = 'post', string $perm = '')
{
    return (object) ['publish' => 0, 'draft' => 0];
}

function get_post_meta(int $post_id, string $key = '', bool $single = false)
{
    return $GLOBALS['asfm_meta'][$post_id][$key] ?? ($single ? '' : []);
}

function update_post_meta(int $post_id, string $key, $value): bool
{
    $GLOBALS['asfm_meta'][$post_id][$key] = $value;

    return true;
}

function add_post_meta(int $post_id, string $key, $value): bool
{
    return update_post_meta($post_id, $key, $value);
}

function get_post_type($post_id = 0): string
{
    return 'asfm_download';
}

function wp_set_object_terms($object_id, $terms, string $taxonomy, bool $append = false): array
{
    return [];
}
function get_post($post_id = 0)
{
    return (object) ['ID' => (int) $post_id, 'post_type' => 'asfm_download', 'post_status' => 'publish'];
}

function get_terms($args = [])
{
    if (!empty($args['parent'])) {
        return $GLOBALS['asfm_terms_children'][(int) $args['parent']] ?? [];
    }

    return $GLOBALS['asfm_terms'] ?? [];
}
function get_the_ID(): int
{
    return 1;
}

// ---------------------------------------------------------------------------
// 断言工具
// ---------------------------------------------------------------------------

$GLOBALS['asfm_pass'] = 0;
$GLOBALS['asfm_fail'] = 0;

function check(bool $condition, string $label): void
{
    if ($condition) {
        $GLOBALS['asfm_pass']++;
        echo "  PASS  {$label}\n";
        return;
    }

    $GLOBALS['asfm_fail']++;
    echo "  FAIL  {$label}\n";
}

function section(string $title): void
{
    echo "\n== {$title} ==\n";
}

// ---------------------------------------------------------------------------
// 开始
// ---------------------------------------------------------------------------

require dirname(__DIR__) . '/aurora-star-filemanager.php';

section('引导');
check(defined('ASFM_VERSION'), '版本常量已定义');
check(ASFM_VERSION === '1.0.28', '版本号为 1.0.28');
check(class_exists(AuroraStar\FileManager\Plugin::class), '插件主类可自动加载');
$asfm_plugin_source = (string) file_get_contents(dirname(__DIR__) . '/aurora-star-filemanager.php');
check(strpos($asfm_plugin_source, 'Plugin URI:        https://github.com/chinachat/aurora-star-filemanager') !== false, '插件页面链接指向仓库');
check(strpos($asfm_plugin_source, 'Author URI:        https://github.com/chinachat/aurora-star-filemanager') !== false, '作者链接指向仓库');
check(class_exists(AuroraStar\FileManager\DB\Schema::class), 'Schema 可自动加载');

section('激活');
AuroraStar\FileManager\Activation::activate();

check(count($GLOBALS['asfm_sql']) === 8, '生成 8 条建表 SQL');
check(count(array_filter($GLOBALS['asfm_sql'], static fn(string $sql): bool => str_contains($sql, 'CREATE TABLE wp_asfm_'))) === 8, '表名使用 wp_ 前缀');

$settings = get_option('asfm_settings');
check(is_array($settings), '默认设置已写入 option');
check(($settings['allow_anonymous'] ?? null) === true, '匿名下载默认开启');
check(($settings['allow_installers'] ?? null) === true, '安装包默认开启');
check(($settings['clamav_enabled'] ?? null) === false, 'ClamAV 默认关闭');
check(($settings['max_file_size_mb'] ?? 0) === 64, '默认单文件上限 64MB');

$root = AuroraStar\FileManager\Settings::storage_path();
check(is_dir($root), '沙箱根目录已创建');
check(is_dir($root . '/.trash') && is_dir($root . '/.tmp'), '回收站与临时目录已创建');
check(is_file($root . '/.htaccess'), 'Apache 保护文件已写入');
check(is_file($root . '/index.php'), '目录索引保护文件已写入');

$htaccess = (string) file_get_contents($root . '/.htaccess');
check(str_contains($htaccess, 'Options -Indexes'), '.htaccess 禁止目录列表');
check(str_contains($htaccess, 'php_flag engine off'), '.htaccess 关闭 PHP 引擎');

check(isset($GLOBALS['asfm_role_caps']['asfm_manage']), '管理员获得 asfm_manage');
check(isset($GLOBALS['asfm_role_caps']['asfm_publish']), '管理员获得 asfm_publish');
check(get_option('asfm_db_version') === ASFM_DB_VERSION, '数据库版本已记录');

section('启动与注册');
do_action('plugins_loaded');
do_action('init');

check(isset($GLOBALS['asfm_cpt']['asfm_download']), 'CPT asfm_download 已注册');
check(($GLOBALS['asfm_cpt']['asfm_download']['public'] ?? false) === true, 'CPT 前台公开');
check(($GLOBALS['asfm_cpt']['asfm_download']['rewrite']['slug'] ?? '') === 'download', 'CPT 固定链接为 /download/');
check(isset($GLOBALS['asfm_tax']['asfm_download_tag']), '标签分类法已注册');
check(isset($GLOBALS['asfm_tax']['asfm_download_cat']), '分类分类法已注册');

do_action('admin_init');
check(isset($GLOBALS['asfm_settings'][AuroraStar\FileManager\Settings::GROUP]['asfm_settings']), '设置已注册到 Settings API');
check(count($GLOBALS['asfm_settings_sections']) === 7, '设置分组为 7 组');
check(count($GLOBALS['asfm_settings_fields']) >= 20, '设置字段不少于 20 个');

do_action('admin_menu');
check(count($GLOBALS['asfm_menu']) === 1, '顶级菜单注册一次');
check(count($GLOBALS['asfm_submenu']) === 9, '子菜单为 9 个');
check(
    count(array_filter($GLOBALS['asfm_submenu'], static fn(array $m): bool => ($m['slug'] ?? '') === 'edit.php?post_type=asfm_download')) === 1,
    '包含"下载条目"子菜单'
);

do_action('add_meta_boxes');
check(isset($GLOBALS['asfm_meta_boxes']['asfm_download_meta']), '下载设置元框已注册');

section('视图渲染');
ob_start();
AuroraStar\FileManager\Admin\Menu::render_dashboard();
$dashboard = (string) ob_get_clean();
check(str_contains($dashboard, '环境检查'), '控制面板渲染出环境检查');
check(str_contains($dashboard, 'PHP 版本'), '控制面板渲染出 PHP 版本检查');

ob_start();
AuroraStar\FileManager\Admin\Menu::render_settings();
$settings_html = (string) ob_get_clean();
check(str_contains($settings_html, 'asfm_settings[allow_installers]'), '设置页渲染出安装包开关');
check(str_contains($settings_html, 'asfm_settings[anon_rate_mbps]'), '设置页渲染出匿名限速');

ob_start();
AuroraStar\FileManager\Admin\Menu::render_files();
$files_html = (string) ob_get_clean();
check(str_contains($files_html, '文件浏览'), '文件浏览页可渲染');

ob_start();
AuroraStar\FileManager\Admin\Menu::render_types();
$types_html = (string) ob_get_clean();
check(str_contains($types_html, '硬禁清单'), '类型规则页可渲染');

ob_start();
(static function () use ($root): void {
    $post = (object) ['ID' => 1, 'post_type' => 'asfm_download'];
    AuroraStar\FileManager\Cpt\MetaBox::render($post);
})();
$meta_html = (string) ob_get_clean();
check(str_contains($meta_html, 'asfm_download_nonce'), '元框输出 nonce');
check(str_contains($meta_html, 'Windows'), '元框输出平台选项');

$_POST = [
    'asfm_download_nonce' => 'test-nonce',
    'asfm_file_id'        => '12',
    'asfm_version'        => '1.2.3',
    'asfm_platform'       => ['windows', 'linux', 'evil-value'],
    'asfm_license'        => 'not-a-license',
    'asfm_pinned'         => '1',
];
$post = (object) ['ID' => 2, 'post_type' => 'asfm_download'];
AuroraStar\FileManager\Cpt\MetaBox::save(2, $post);

check(get_post_meta(2, '_asfm_file_id', true) === 12, '保存关联文件 ID');
check(get_post_meta(2, '_asfm_version', true) === '1.2.3', '保存版本号');
check(get_post_meta(2, '_asfm_platform', true) === ['windows', 'linux'], '平台白名单过滤非法值');
check(get_post_meta(2, '_asfm_license', true) === 'free', '非法许可证回落 free');
check(get_post_meta(2, '_asfm_pinned', true) === 1, '保存置顶');

section('M1 路径沙箱');
$pg = AuroraStar\FileManager\Services\PathGuard::class;

check($pg::normalize('/a/b') === '/a/b', '规范化多级路径');
check($pg::normalize('a/b') === '/a/b', '补齐前导斜杠');
check($pg::normalize('/a/./b') === '/a/b', '忽略当前目录段');
check($pg::normalize('') === '/', '空路径归一为根');
check(is_wp_error($pg::normalize('/a/../b')), '拒绝上级目录段');
check(is_wp_error($pg::normalize('/a\\b')), '拒绝反斜杠');
check(is_wp_error($pg::normalize('/sub/.htaccess')), '拒绝隐藏文件路径');
check(is_wp_error($pg::normalize("/a\0b")), '拒绝空字节');
check(is_wp_error($pg::normalize('/' . str_repeat('a', 1100))), '拒绝超长路径');

$shared = $pg::root_base('shared');
check(!is_wp_error($shared) && is_dir((string) $shared), '共享空间根目录可用');

$shared = (string) $shared;
mkdir($shared . '/sub');
mkdir($shared . '/sub/nested');
file_put_contents($shared . '/sub/a.txt', 'hello');
file_put_contents($shared . '/sub/b.jpg', 'xx');
file_put_contents($shared . '/sub/.hidden', 'x');
file_put_contents($shared . '/sub/.htaccess', 'x');

$sub_abs = $pg::resolve('shared', '/sub');
check(!is_wp_error($sub_abs) && $sub_abs === realpath($shared . '/sub'), '解析已存在目录');

$root_abs = $pg::resolve('shared', '/');
check(!is_wp_error($root_abs) && $root_abs === realpath($shared), '解析根目录');

check(is_wp_error($pg::resolve('shared', '/../x')), '拒绝越界路径');
check(is_wp_error($pg::resolve('shared', '/no/such/deep')), '拒绝不存在的父目录');
check(is_wp_error($pg::resolve('bogus', '/')), '拒绝未知根空间');

$personal = $pg::resolve('personal', '/');
check(!is_wp_error($personal), '个人空间可按用户解析');

check($pg::within($shared . '/sub', $shared), 'within 判定子目录在内');
check(!$pg::within(dirname($shared) . '/evil', $shared), 'within 判定越界');

section('M1 存储读取');
$entries = AuroraStar\FileManager\Services\Storage::list_dir((string) $sub_abs, '/sub');
$names   = array_column($entries, 'name');
sort($names);
check($names === ['a.txt', 'b.jpg', 'nested'], '列举目录并隐藏系统/隐藏文件');

$by_name = [];
foreach ($entries as $entry) {
    $by_name[$entry['name']] = $entry;
}

check($by_name['a.txt']['size'] === 5, '文件大小正确');
check($by_name['a.txt']['mime'] === 'text/plain', '文本 MIME 正确');
check($by_name['a.txt']['size_human'] === '5 B', '大小格式化正确');
check($by_name['a.txt']['type'] === 'file', '文件类型标记正确');
check($by_name['nested']['type'] === 'dir', '目录类型标记正确');
check(AuroraStar\FileManager\Services\Storage::has_children((string) $sub_abs) === true, '检测到子目录');
check(AuroraStar\FileManager\Services\Storage::is_system('.htaccess') === true, '识别系统文件');
check(AuroraStar\FileManager\Services\Storage::format_bytes(1536) === '1.5 KB', 'KB 格式化');

section('M1 REST');
do_action('rest_api_init');
check(count($GLOBALS['asfm_routes']) === 18, '注册 18 条文件与传输接口');
check(isset($GLOBALS['asfm_routes']['aurora-star-filemanager/v1/files']), '包含 /files');
check(isset($GLOBALS['asfm_routes']['aurora-star-filemanager/v1/files/tree']), '包含 /files/tree');
check(isset($GLOBALS['asfm_routes']['aurora-star-filemanager/v1/files/reindex']), '包含 /files/reindex');

$fc = AuroraStar\FileManager\Rest\FilesController::class;

$request = new WP_REST_Request([
    'root'     => 'shared',
    'path'     => '/sub',
    'page'     => 1,
    'per_page' => 50,
    'sort'     => 'name',
    'order'    => 'asc',
    'q'        => '',
]);
$response = $fc::list_files($request);
check(!is_wp_error($response), '文件列表请求成功');

$data = $response->get_data();
check($data['total'] === 3, '列表总数正确');
check(count($data['entries']) === 3, '列表条目数正确');
check($data['entries'][0]['type'] === 'dir', '目录排在前面');
check($data['breadcrumb'][1]['name'] === 'sub', '面包屑包含当前目录');
check($data['root'] === 'shared', '返回根空间标识');

$paged = $fc::list_files(new WP_REST_Request([
    'root'     => 'shared',
    'path'     => '/sub',
    'page'     => 2,
    'per_page' => 1,
    'sort'     => 'name',
    'order'    => 'asc',
    'q'        => '',
]));
$paged_data = $paged->get_data();
check($paged_data['total_pages'] === 3 && count($paged_data['entries']) === 1, '分页参数生效');

$searched = $fc::list_files(new WP_REST_Request([
    'root' => 'shared',
    'path' => '/sub',
    'q'    => 'a.txt',
]));
$searched_data = $searched->get_data();
check($searched_data['search'] === 'a.txt', '搜索模式被识别');

$tree = $fc::tree(new WP_REST_Request(['root' => 'shared', 'path' => '/']));
$tree_data = $tree->get_data();
$tree_dirs = array_column($tree_data['dirs'], 'name');
check(in_array('sub', $tree_dirs, true), '目录树包含 sub');
check($tree_data['dirs'][0]['has_children'] === true, '目录树标记可展开');

$bad_root = $fc::list_files(new WP_REST_Request(['root' => 'evil', 'path' => '/']));
check(is_wp_error($bad_root) && $bad_root->get_error_code() === 'asfm_forbidden', '未知根空间返回 403');

$traversal = $fc::list_files(new WP_REST_Request(['root' => 'shared', 'path' => '/../../etc']));
check(is_wp_error($traversal) && $traversal->get_error_code() === 'asfm_invalid_path', '穿越路径被拦截');

$reindex = $fc::reindex(new WP_REST_Request(['root' => 'shared']));
$reindex_data = $reindex->get_data();
check(!is_wp_error($reindex) && $reindex_data['indexed'] === 2, '重建索引统计文件数');

section('M2 类型校验');
$tg = AuroraStar\FileManager\Services\TypeGuard::class;

check($tg::sanitize_filename('../a b.txt') === 'a b.txt', '文件名去掉路径');
check($tg::sanitize_filename("a\x01b.txt") === 'ab.txt', '文件名去掉控制字符');
check($tg::sanitize_filename('...') === 'file', '空文件名兜底');
check($tg::extension('A.JPG') === 'jpg', '扩展名小写化');

$type_dir = $GLOBALS['asfm_upload_dir'] . '/type-tests';
mkdir($type_dir);

file_put_contents($type_dir . '/note.txt', 'hello');
$ok_txt = $tg::validate($type_dir . '/note.txt', 'note.txt', 5);
check(!is_wp_error($ok_txt) && $ok_txt['mime'] === 'text/plain', '文本文件校验通过');
check(!is_wp_error($ok_txt) && $ok_txt['ext'] === 'txt', '返回扩展名');

file_put_contents($type_dir . '/fake.jpg', '<html><body>not an image</body></html>');
$bad_jpg = $tg::validate($type_dir . '/fake.jpg', 'fake.jpg', 37);
check(is_wp_error($bad_jpg) && $bad_jpg->get_error_code() === 'asfm_mime_mismatch', '伪装图片被 MIME 拦截');

check(is_wp_error($tg::precheck_name('shell.php')), 'PHP 扩展名预检拦截');
check(is_wp_error($tg::precheck_name('a.jpg.php')), '双扩展名预检拦截');
check(is_wp_error($tg::precheck_name('vector.svg')), 'SVG 默认拦截');
check(!is_wp_error($tg::precheck_name('setup.exe')), '安装包默认放行');
check(!is_wp_error($tg::precheck_name('photo.png')), '图片扩展名放行');

$pe = str_repeat("\0", 0x80);
$pe[0] = 'M';
$pe[1] = 'Z';
$pe = substr_replace($pe, pack('V', 0x40), 0x3C, 4);
$pe = substr_replace($pe, "PE\0\0", 0x40, 4);
file_put_contents($type_dir . '/setup.exe', $pe);
check($tg::is_valid_pe($type_dir . '/setup.exe') === true, '识别有效 PE 头');
check($tg::is_valid_pe($type_dir . '/note.txt') === false, '普通文件不是 PE');

$old_settings = get_option('asfm_settings');
update_option('asfm_settings', array_merge($old_settings, ['allow_installers' => false]));
check(is_wp_error($tg::precheck_name('setup.exe')), '关闭安装包后 exe 被拦截');
update_option('asfm_settings', $old_settings);

section('M2 令牌与 Range');
$token = AuroraStar\FileManager\Services\Token::sign(['uid' => 7, 'fid' => 42, 'typ' => 'download'], 60);
$payload = AuroraStar\FileManager\Services\Token::verify($token);
check(!is_wp_error($payload) && (int) $payload['fid'] === 42, '令牌可验签并还原载荷');
check(!is_wp_error($payload) && (int) $payload['uid'] === 7, '令牌保留用户');

$tampered = substr($token, 0, 5) . ($token[5] === 'a' ? 'b' : 'a') . substr($token, 6);
$tamper_result = AuroraStar\FileManager\Services\Token::verify($tampered);
check(is_wp_error($tamper_result) && $tamper_result->get_error_code() === 'asfm_token_invalid', '篡改令牌被拒绝');

$expired = AuroraStar\FileManager\Services\Token::sign(['uid' => 7, 'fid' => 42, 'typ' => 'download'], -10);
$expired_result = AuroraStar\FileManager\Services\Token::verify($expired);
check(is_wp_error($expired_result) && $expired_result->get_error_code() === 'asfm_token_expired', '过期令牌被拒绝');

$dl = AuroraStar\FileManager\Services\Downloader::class;
check($dl::parse_range('bytes=0-99', 1000) === [0, 99], 'Range 区间解析');
check($dl::parse_range('bytes=100-', 1000) === [100, 999], 'Range 起始到结尾');
check($dl::parse_range('bytes=-50', 1000) === [950, 999], 'Range 后缀解析');
check($dl::parse_range('bytes=0-0', 1000) === [0, 0], 'Range 单字节');
check($dl::parse_range('bytes=1000-', 1000) === false, '越界 Range 拒绝');
check($dl::parse_range('bytes=5-1', 1000) === false, '倒序 Range 拒绝');
check($dl::parse_range('bytes=abc', 1000) === false, '非法 Range 拒绝');
check($dl::parse_range(null, 1000) === null, '无 Range 返回 null');

section('M2 配额与上传初始化');
$quota = AuroraStar\FileManager\Services\Quota::class;
check($quota::check('shared', 1024) === null, '小文件通过配额');
$too_big = $quota::check('shared', 65 * MB_IN_BYTES);
check(is_wp_error($too_big) && $too_big->get_error_code() === 'asfm_too_large', '超过单文件上限被拒绝');
$installer_big = $quota::check('shared', 128 * MB_IN_BYTES, true);
check($installer_big === null, '安装包使用独立上限');

$init = AuroraStar\FileManager\Services\Uploader::init('shared', '/sub', 'upload.txt', 1000);
check(!is_wp_error($init), '上传初始化成功');
check(is_array($init) && strlen((string) $init['key']) === 32, '会话 key 为 32 位');
check(is_array($init) && $init['chunks'] === 1, '1000 字节为 1 个分片');
check(is_array($init) && $init['chunk_size'] >= 256 * 1024, '分片大小不小于 256KB');

$init_blocked = AuroraStar\FileManager\Services\Uploader::init('shared', '/sub', 'shell.php', 1000);
check(is_wp_error($init_blocked) && $init_blocked->get_error_code() === 'asfm_type_blocked', '上传初始化拦截 PHP');

section('M2 上传全链路');
global $wpdb;

$saved_settings = get_option('asfm_settings');
update_option('asfm_settings', array_merge($saved_settings, ['chunk_size_kb' => 256]));

$payload = str_repeat('A', 600 * 1024) . str_repeat('B', 333);
$file_size = strlen($payload);

$session = AuroraStar\FileManager\Services\Uploader::init('shared', '/sub', 'big.txt', $file_size);
check(!is_wp_error($session), '大文件会话初始化成功');
check(is_array($session) && $session['chunks'] === 3, '600KB 文件切为 3 片');

$key        = (string) $session['key'];
$chunk_size = (int) $session['chunk_size'];
$first      = substr($payload, 0, $chunk_size);

$bad_hash = AuroraStar\FileManager\Services\Uploader::chunk($key, 0, $first, 'deadbeef');
check(is_wp_error($bad_hash) && $bad_hash->get_error_code() === 'asfm_chunk_hash', '分片哈希不符被拒绝');

$out_of_range = AuroraStar\FileManager\Services\Uploader::chunk($key, 99, $first, '');
check(is_wp_error($out_of_range) && $out_of_range->get_error_code() === 'asfm_chunk_invalid', '分片序号越界被拒绝');

$chunk_ok = true;
for ($i = 0; $i < 3; $i++) {
    $data = substr($payload, $i * $chunk_size, $chunk_size);
    $res  = AuroraStar\FileManager\Services\Uploader::chunk($key, $i, $data, hash('sha256', $data));

    if (is_wp_error($res)) {
        $chunk_ok = false;
        echo '    分片 ' . $i . ' 失败：' . $res->get_error_message() . "\n";
    }
}
check($chunk_ok, '三个分片全部写入');

$done = AuroraStar\FileManager\Services\Uploader::complete($key);
check(!is_wp_error($done), '合并与入库成功');
check(is_array($done) && (int) $done['id'] > 0, '返回文件 ID');
check(is_array($done) && $done['path'] === '/sub/big.txt', '展示路径使用原名');
check(is_array($done) && (int) $done['size'] === $file_size, '合并后大小一致');

$row = $wpdb->files[(int) $done['id']] ?? null;
$abs = is_array($row) ? $shared . '/sub/' . $row['stored_name'] : '';
check($row !== null && is_file($abs), '物理文件已落盘');
check($row !== null && hash_file('sha256', $abs) === hash('sha256', $payload), '落盘内容与上传一致');
check($row !== null && !empty($row['path_hash']), '写入 path_hash');
check($row !== null && $row['stored_name'] === 'big.txt', '物理文件保留源文件名');

$after = AuroraStar\FileManager\Services\Uploader::status($key);
check(is_wp_error($after) && $after->get_error_code() === 'asfm_upload_not_found', '完成后会话已清理');

$dup = AuroraStar\FileManager\Services\Uploader::init('shared', '/sub', 'big.txt', 5);
$dup_key = is_array($dup) ? (string) $dup['key'] : '';
if ($dup_key !== '') {
    AuroraStar\FileManager\Services\Uploader::chunk($dup_key, 0, 'hello', '');
}
$dup_done = $dup_key !== '' ? AuroraStar\FileManager\Services\Uploader::complete($dup_key) : null;
check(is_array($dup_done) && $dup_done['path'] === '/sub/big (1).txt', '同名文件自动加序号');

section('M2 下载令牌');
$issued = AuroraStar\FileManager\Services\Downloader::tokens([(int) $done['id']]);
check(!is_wp_error($issued) && count($issued) === 1, '签发下载令牌');
check(is_array($issued) && str_contains($issued[0]['url'], 'asfm_download'), '下载链接指向 admin-post');

parse_str((string) parse_url($issued[0]['url'], PHP_URL_QUERY), $query);
$resolved = AuroraStar\FileManager\Services\Downloader::resolve((string) ($query['token'] ?? ''));
check(!is_wp_error($resolved), '令牌可解析');
check(!is_wp_error($resolved) && (int) $resolved['file']['id'] === (int) $done['id'], '令牌解析到正确文件');
check(!is_wp_error($resolved) && is_file($resolved['abs']), '令牌解析出物理路径');

$expired_token = AuroraStar\FileManager\Services\Token::sign(
    ['uid' => 1, 'fid' => (int) $done['id'], 'typ' => 'download'],
    -1
);
$expired_resolve = AuroraStar\FileManager\Services\Downloader::resolve($expired_token);
check(is_wp_error($expired_resolve) && $expired_resolve->get_error_code() === 'asfm_token_expired', '过期令牌无法解析');

$missing = AuroraStar\FileManager\Services\Downloader::tokens([99999]);
check(is_wp_error($missing) && $missing->get_error_code() === 'asfm_not_found', '不存在的文件不签发令牌');

section('M3 文件操作');
$fo = AuroraStar\FileManager\Services\FileOps::class;

$new_dir = $fo::mkdir('shared', '/', 'docs');
check(!is_wp_error($new_dir) && is_dir($shared . '/docs'), '新建文件夹');
check(is_wp_error($fo::mkdir('shared', '/', 'docs')), '同名文件夹被拒绝');
check(is_wp_error($fo::mkdir('shared', '/', '..')), '非法文件夹名被拒绝');
check(is_wp_error($fo::mkdir('shared', '/', 'a/b')), '含斜杠的名称被拒绝');

file_put_contents($shared . '/plain.txt', 'hello');
$renamed = $fo::rename('shared', '/plain.txt', 'renamed.txt');
check(!is_wp_error($renamed) && is_file($shared . '/renamed.txt'), '重命名文件');
check(!is_file($shared . '/plain.txt'), '旧文件已不存在');
check(is_wp_error($fo::rename('shared', '/docs/renamed.txt', '../evil')), '重命名拒绝穿越');
check(is_wp_error($fo::rename('shared', '/docs/renamed.txt', 'evil.php')), '重命名禁止改成 PHP');

$moved = $fo::move('shared', ['/renamed.txt'], '/docs');
check(!is_wp_error($moved) && is_file($shared . '/docs/renamed.txt'), '移动文件到子目录');
check(!is_file($shared . '/renamed.txt'), '移动后原位置清空');

$copied = $fo::copy('shared', ['/docs/renamed.txt'], '/');
check(!is_wp_error($copied) && is_file($shared . '/renamed.txt'), '复制文件回根目录');
check(is_file($shared . '/docs/renamed.txt'), '复制保留源文件');

$bad_move = $fo::move('shared', ['/docs/renamed.txt'], '/../');
check(is_wp_error($bad_move), '移动目标越界被拒绝');

$trashed = $fo::trash('shared', ['/renamed.txt']);
check(!is_wp_error($trashed) && (int) $trashed['count'] === 1, '移入回收站');
check(!is_file($shared . '/renamed.txt'), '回收站移走原文件');

$trash_items = $fo::list_trash('shared');
check(count($trash_items) === 1 && $trash_items[0]['path'] === '/renamed.txt', '回收站列表显示原路径');

$restored = $fo::restore('shared', (string) $trash_items[0]['id']);
check(!is_wp_error($restored) && is_file($shared . '/renamed.txt'), '从回收站恢复');
check(count($fo::list_trash('shared')) === 0, '恢复后回收站清空');

$trashed_again = $fo::trash('shared', ['/renamed.txt']);
$again_items   = $fo::list_trash('shared');
$purged        = $fo::purge('shared', (string) ($again_items[0]['id'] ?? ''));
check(!is_wp_error($purged) && !is_file($shared . '/renamed.txt'), '彻底删除文件');
check(count($fo::list_trash('shared')) === 0, '彻底删除后回收站为空');

section('M5 分享与审计');
$share_service = AuroraStar\FileManager\Services\Share::class;

$share = $share_service::create((int) $done['id'], 7, 1);
check(!is_wp_error($share), '创建分享');
check(is_array($share) && strlen((string) $share['token']) === 48, '分享 token 长度 48');
check(is_array($share) && str_contains((string) $share['url'], 'asfm_share_download'), '分享链接指向公开下载入口');

$share_resolved = $share_service::resolve((string) $share['token']);
check(!is_wp_error($share_resolved) && (int) $share_resolved['share']['id'] === (int) $share['id'], '分享令牌可解析');
check(!is_wp_error($share_resolved) && (int) $share_resolved['file']['id'] === (int) $done['id'], '分享关联正确文件');

check($share_service::revoke((int) $share['id']) === true, '撤回分享');
$revoked = $share_service::resolve((string) $share['token']);
check(is_wp_error($revoked) && $revoked->get_error_code() === 'asfm_share_revoked', '已撤回分享不可下载');

$bogus = $share_service::resolve(str_repeat('a', 48));
check(is_wp_error($bogus) && $bogus->get_error_code() === 'asfm_share_invalid', '无效分享被拒绝');

$share_missing = $share_service::create(99999, 7, 0);
check(is_wp_error($share_missing) && $share_missing->get_error_code() === 'asfm_not_found', '不存在的文件不能分享');

$audit_before = count($wpdb->audit);
AuroraStar\FileManager\Services\Audit::log('test_action', ['root' => 'shared', 'rel_path' => '/x.txt', 'file_id' => 1]);
check(count($wpdb->audit) === $audit_before + 1, '审计日志写入');
check(($wpdb->audit[count($wpdb->audit) - 1]['action'] ?? '') === 'test_action', '审计动作正确');

$hooks = $GLOBALS['asfm_hooks'];
check(isset($hooks['admin_post_asfm_create_share']), '注册创建分享入口');
check(isset($hooks['admin_post_asfm_share_download']), '注册分享下载入口');
check(isset($hooks['admin_post_nopriv_asfm_share_download']), '注册匿名分享下载入口');

check(AuroraStar\FileManager\Rest\RatingController::rate(new WP_REST_Request(['id' => 227, 'rating' => 5]))->get_data()['count'] === 1, '提交评分');
check(is_wp_error(AuroraStar\FileManager\Rest\RatingController::rate(new WP_REST_Request(['id' => 227, 'rating' => 4]))), '同 IP 重复评分被拦截');
check(is_wp_error(AuroraStar\FileManager\Rest\RatingController::rate(new WP_REST_Request(['id' => 227, 'rating' => 9]))), '非法评分被拒绝');

section('M7 前台下载站');
$mirror_rows = AuroraStar\FileManager\Cpt\MetaBox::parse_mirrors(
    "线路二 | external | https://pan.example.com/x | abcd\n内部镜像 | internal | 12 | "
);
check(count($mirror_rows) === 2, '解析两条分流线路');
check(($mirror_rows[0]['kind'] ?? '') === 'external' && ($mirror_rows[0]['code'] ?? '') === 'abcd', '外部线路带提取码');
check(($mirror_rows[1]['kind'] ?? '') === 'internal' && ($mirror_rows[1]['file_id'] ?? '') === '12', '内部线路记录文件 ID');

$bad_mirrors = AuroraStar\FileManager\Cpt\MetaBox::parse_mirrors("坏线路 | external | javascript:alert(1) |");
check($bad_mirrors === [], '拒绝非 http(s) 的外部线路');

$shots = AuroraStar\FileManager\Cpt\MetaBox::parse_screenshots("https://example.com/a.png
javascript:alert(1)
https://example.com/b.jpg");
check(count($shots) === 2, '解析截图并过滤非法链接');
check(AuroraStar\FileManager\Cpt\MetaBox::screenshot_ids(['3', 5, 'x', 0]) === [3, 5], '截图附件 ID 清洗');
$rows = AuroraStar\FileManager\Cpt\MetaBox::parse_mirror_rows(
    ['百度网盘', '', '自定义链接'],
    ['https://pan.baidu.com/s/1', '', 'javascript:alert(1)'],
    ['abcd', '', '']
);
check(count($rows) === 1 && $rows[0]['label'] === '百度网盘' && $rows[0]['code'] === 'abcd', '网盘线路与提取码解析');
check(AuroraStar\FileManager\Cpt\MetaBox::parse_mirror_rows([], [], []) === [], '空分流行被忽略');

check(AuroraStar\FileManager\Platforms::parse('steam=Steam Deck') === ['steam' => 'Steam Deck'], '平台设置可自定义');
check(AuroraStar\FileManager\Platforms::parse("") === [], '空平台设置返回空');

$custom_row = AuroraStar\FileManager\Cpt\MetaBox::parse_mirror_rows(['自定义链接'], ['https://example.com/x'], [''], ['公司网盘']);
check($custom_row[0]['label'] === '公司网盘', '自定义链接使用自定义名称');

check(is_readable(dirname(__DIR__) . '/templates/single-asfm_download.php'), '单页模板存在');
check(is_readable(dirname(__DIR__) . '/templates/comments.php'), '评论区模板存在');
check(method_exists(AuroraStar\FileManager\PublicSite\Site::class, 'comments_template'), '评论区模板过滤器存在');
check(is_readable(dirname(__DIR__) . '/templates/archive-asfm_download.php'), '归档模板存在');
check(isset($GLOBALS['asfm_shortcodes']['asfm_downloads']), '注册下载列表短代码');

check(method_exists(AuroraStar\FileManager\PublicSite\Site::class, 'screenshots'), '前台截图方法存在');
check(method_exists(AuroraStar\FileManager\PublicSite\Site::class, 'card'), '前台卡片方法存在');
check(strpos((string) file_get_contents(dirname(__DIR__) . '/templates/single-asfm_download.php'), 'asfm-hero') !== false, '详情页使用新版主卡片结构');
check(strpos((string) file_get_contents(dirname(__DIR__) . '/assets/css/frontend.css'), 'aspect-ratio: 460 / 294') !== false, '软件截图使用统一画幅');
// 下载站名称自动跟随「下载站标题」设置。
$asfm_title_settings = get_option('asfm_settings');
check(AuroraStar\FileManager\PublicSite\Site::title() === '下载中心', '下载站默认名称读取设置');
update_option('asfm_settings', array_merge((array) $asfm_title_settings, ['front_title' => '资源下载中心']));
check(AuroraStar\FileManager\PublicSite\Site::title() === '资源下载中心', '修改下载站标题后立即生效');
if (!function_exists('is_post_type_archive')) {
    function is_post_type_archive($post_type = ''): bool
    {
        return ($GLOBALS['asfm_doc_query'] ?? '') === 'archive';
    }
}
if (!function_exists('is_tax')) {
    function is_tax($taxonomy = '', $term = ''): bool
    {
        return ($GLOBALS['asfm_doc_query'] ?? '') === 'tax';
    }
}
if (!function_exists('is_singular')) {
    function is_singular($post_types = ''): bool
    {
        return ($GLOBALS['asfm_doc_query'] ?? '') === 'single';
    }
}
if (!function_exists('get_the_title')) {
    function get_the_title($post_id = null): string
    {
        return '图片压缩工具';
    }
}
if (!function_exists('get_bloginfo')) {
    function get_bloginfo(string $show = ''): string
    {
        return $show === 'name' ? 'Aurora Star' : '';
    }
}
if (!function_exists('get_queried_object')) {
    function get_queried_object()
    {
        return $GLOBALS['asfm_doc_term'] ?? null;
    }
}
if (!function_exists('is_front_page')) {
    function is_front_page(): bool
    {
        return !empty($GLOBALS['asfm_is_front_page']);
    }
}
if (!function_exists('locate_template')) {
    function locate_template($template_names, $load = false, $require_once = false): string
    {
        return '';
    }
}
$GLOBALS['asfm_doc_query'] = 'archive';
check(AuroraStar\FileManager\PublicSite\Site::document_title('') === '资源下载中心 - Aurora Star', '聚合页浏览器标题为 页面名 - 站点名');
$GLOBALS['asfm_doc_query'] = 'tax';
$GLOBALS['asfm_doc_term'] = (object) ['name' => '系统工具'];
check(AuroraStar\FileManager\PublicSite\Site::document_title('') === '系统工具 - Aurora Star', '分类页浏览器标题为 分类名 - 站点名');
$GLOBALS['asfm_doc_query'] = 'single';
check(AuroraStar\FileManager\PublicSite\Site::document_title('') === '图片压缩工具 - Aurora Star', '详情页浏览器标题为 软件名 - 站点名');
unset($GLOBALS['asfm_doc_query'], $GLOBALS['asfm_doc_term']);
check(AuroraStar\FileManager\PublicSite\Site::homepage_enabled() === false, '首页展示下载中心默认关闭');
$asfm_home_settings = get_option('asfm_settings');
update_option('asfm_settings', array_merge((array) $asfm_home_settings, ['homepage_downloads' => true]));
$GLOBALS['asfm_is_front_page'] = true;
check(AuroraStar\FileManager\PublicSite\Site::homepage_enabled() === true, '可开启首页展示下载中心');
check(AuroraStar\FileManager\PublicSite\Site::template('theme.php') === ASFM_DIR . 'templates/archive-asfm_download.php', '开启后站点首页使用下载中心模板');
check(AuroraStar\FileManager\PublicSite\Site::document_title('') === '资源下载中心 - Aurora Star', '开启后首页浏览器标题为 下载中心名 - 站点名');
$GLOBALS['asfm_is_front_page'] = false;
update_option('asfm_settings', $asfm_home_settings);
update_option('asfm_settings', $asfm_title_settings);
$asfm_single_tpl = (string) file_get_contents(dirname(__DIR__) . '/templates/single-asfm_download.php');
check(strpos($asfm_single_tpl, "['label' => Site::title(),") !== false, '详情页面包屑读取后台下载站名称');

// 首页大分类排序与胶囊动效。
check(AuroraStar\FileManager\CategoryOrder::normalize('33,0,31,33,x') === [33, 31], '大分类排序 ID 清洗去重');
check(AuroraStar\FileManager\CategoryOrder::normalize([31, '31', -2, 32]) === [31, 32], '数组排序值清洗');
$order_terms = [
    (object) ['term_id' => 31],
    (object) ['term_id' => 32],
    (object) ['term_id' => 33],
];
$sorted_terms = AuroraStar\FileManager\CategoryOrder::sort_terms($order_terms, [33, 31]);
check(array_map(static fn($term): int => $term->term_id, $sorted_terms) === [33, 31, 32], '分类按设置排序且新分类追加末尾');
$order_test_settings = get_option('asfm_settings');
update_option('asfm_settings', array_merge((array) $order_test_settings, ['homepage_cat_order' => [33, 31]]));
$GLOBALS['asfm_terms'] = $order_terms;
check(array_map(static fn($term): int => $term->term_id, AuroraStar\FileManager\CategoryOrder::top_terms(false)) === [33, 31, 32], 'top_terms 使用已保存的分类顺序');
$GLOBALS['asfm_terms'] = [
    (object) ['term_id' => 31, 'name' => 'Windows 软件', 'count' => 12],
    (object) ['term_id' => 32, 'name' => 'macOS 软件', 'count' => 8],
    (object) ['term_id' => 33, 'name' => '设计素材', 'count' => 6],
];
update_option('asfm_settings', array_merge((array) get_option('asfm_settings'), ['homepage_cat_order' => [33, 31]]));
ob_start();
AuroraStar\FileManager\Settings::render_field(['key' => 'homepage_cat_order', 'type' => 'category_order', 'desc' => '排序说明']);
$order_html = (string) ob_get_clean();
check(substr_count($order_html, 'asfm-cat-order__item') === 3 && strpos($order_html, 'value="33,31,32"') !== false, '后台分类排序控件渲染并按保存顺序输出');
unset($GLOBALS['asfm_terms']);
update_option('asfm_settings', $order_test_settings);
$order_clean = AuroraStar\FileManager\Settings::sanitize(['homepage_cat_order' => '32, 31, 32, 0']);
check($order_clean['homepage_cat_order'] === [32, 31], '设置清洗保留分类排序');
$home_tpl = (string) file_get_contents(dirname(__DIR__) . '/templates/archive-asfm_download.php');
$home_php = (string) file_get_contents(dirname(__DIR__) . '/includes/PublicSite/Site.php');
check(strpos($home_tpl, 'asfm-home-hero') !== false && strpos($home_tpl, 'asfm-platform-tabs') !== false, '首页使用新版 Hero 与平台胶囊');
check(strpos($home_php, 'asfm-home-cats') !== false && strpos($home_php, 'asfm-cat__badge') !== false, '首页渲染分类导航与编号分区');
check(strpos($home_php, "'[' . esc_html") === false && strpos($home_php, "'[全部 ' . esc_html") === false, '子分类不再输出方括号');
$home_css = (string) file_get_contents(dirname(__DIR__) . '/assets/css/frontend.css');
check(strpos($home_css, 'prefers-reduced-motion') !== false && strpos($home_css, 'translateY(-2px)') !== false, '胶囊动效支持减少动态效果');
check((int) AuroraStar\FileManager\Settings::get('front_max_width') === 1200, '首页内容最大宽度默认 1200px');
$width_clean = AuroraStar\FileManager\Settings::sanitize(['front_max_width' => 300]);
check($width_clean['front_max_width'] === 640, '首页宽度下限 640px');
$width_clean = AuroraStar\FileManager\Settings::sanitize(['front_max_width' => 9999]);
check($width_clean['front_max_width'] === 1920, '首页宽度上限 1920px');
check(strpos($home_tpl, 'asfm-home-content-width') !== false && strpos($home_css, 'calc(var(--asfm-home-content-width, 1200px) + 64px)') !== false, 'Hero 与内容区宽度跟随首页宽度设置');
$screen_check = new ReflectionMethod(AuroraStar\FileManager\Admin\Assets::class, 'is_plugin_screen');
$screen_check->setAccessible(true);
$_GET['page'] = 'asfm-settings';
check($screen_check->invoke(null, 'something_page_asfm-settings') === true, '设置页正确加载后台 JS/CSS（插件资源识别）');
unset($_GET['page']);


check(AuroraStar\FileManager\Services\Publisher::version_from_name('tool-v2.3.1.exe') === '2.3.1', '从文件名提取版本号');
check(AuroraStar\FileManager\Services\Publisher::version_from_name('setup.exe') === '1.0.0', '无版本号时使用 1.0.0');
check(AuroraStar\FileManager\Services\Publisher::platform_for_ext('msi') === ['windows'], '安装包推断 Windows 平台');
check(AuroraStar\FileManager\Services\Publisher::platform_for_ext('dmg') === ['macos'], 'dmg 推断 macOS 平台');
check(AuroraStar\FileManager\Services\Publisher::platform_for_ext('txt') === [], '普通文件不推断平台');

update_option('asfm_settings', $saved_settings);

$hooks = $GLOBALS['asfm_hooks'];
check(isset($hooks['admin_post_asfm_download']), '注册 admin-post 下载入口');


section('设置清洗');
$clean = AuroraStar\FileManager\Settings::sanitize([
    'base_dir'        => '../evil',
    'chunk_size_kb'   => 1,
    'max_file_size_mb' => 0,
    'allow_anonymous' => false,
    'allowed_ext'     => 'PHP, .jpg; jpg',
]);
check($clean['base_dir'] === 'aurora-star-filemanager', '非法目录名回落默认值');
check($clean['chunk_size_kb'] === 256, '分片下限 256KB');
check($clean['max_file_size_mb'] === 1, '单文件下限 1MB');
check($clean['allow_anonymous'] === true, '匿名下载不可被关闭');
check($clean['allowed_ext'] === 'php jpg', '扩展名清洗为小写去重');

$dotdot = AuroraStar\FileManager\Settings::sanitize(['base_dir' => '..']);
check($dotdot['base_dir'] === 'aurora-star-filemanager', '拒绝目录名 ..');
$hidden = AuroraStar\FileManager\Settings::sanitize(['base_dir' => '.hidden']);
check($hidden['base_dir'] === 'aurora-star-filemanager', '拒绝隐藏目录名');
$custom = AuroraStar\FileManager\Settings::sanitize(['base_dir' => 'my-files_2026']);
check($custom['base_dir'] === 'my-files_2026', '合法目录名保留');

section('结果');
foreach ($GLOBALS['asfm_errors'] as $error) {
    echo "  WARN  {$error}\n";
}

$total = $GLOBALS['asfm_pass'] + $GLOBALS['asfm_fail'];
echo sprintf(
    "\n%d 项检查：%d 通过，%d 失败，%d 警告\n",
    $total,
    $GLOBALS['asfm_pass'],
    $GLOBALS['asfm_fail'],
    count($GLOBALS['asfm_errors'])
);

// 清理临时目录。
$cleanup = static function (string $dir) use (&$cleanup): void {
    if (!is_dir($dir)) {
        return;
    }

    foreach (scandir($dir) ?: [] as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }

        $path = $dir . '/' . $item;
        is_dir($path) ? $cleanup($path) : @unlink($path);
    }

    @rmdir($dir);
};

$cleanup($GLOBALS['asfm_upload_dir']);

exit($GLOBALS['asfm_fail'] === 0 ? 0 : 1);
