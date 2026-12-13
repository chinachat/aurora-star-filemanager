<?php
/**
 * 数据表定义。
 *
 * 全部使用 dbDelta() 可解析的写法：字段一行一个，PRIMARY KEY 后跟两个空格。
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

namespace AuroraStar\FileManager\DB;

if (!defined('ABSPATH')) {
    exit;
}

final class Schema
{
    /** @var string[]|null 本次请求的缺失表缓存 */
    private static ?array $missing_cache = null;

    /**
     * 表名（不含前缀）。
     *
     * @return string[]
     */
    public static function names(): array
    {
        return ['files', 'acl', 'shares', 'mirrors', 'downloads', 'audit', 'uploads', 'quota'];
    }

    public static function table(string $name): string
    {
        global $wpdb;

        return $wpdb->prefix . 'asfm_' . $name;
    }

    /**
     * @return array<string, string> 表名 => 建表 SQL
     */
    public static function statements(): array
    {
        global $wpdb;

        $p       = $wpdb->prefix . 'asfm_';
        $charset = $wpdb->get_charset_collate();

        $sql = [];

        $sql['files'] = "CREATE TABLE {$p}files (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  owner_id bigint(20) unsigned NOT NULL DEFAULT 0,
  root varchar(16) NOT NULL DEFAULT 'shared',
  rel_path varchar(1024) NOT NULL DEFAULT '',
  path_hash char(64) NOT NULL DEFAULT '',
  stored_name varchar(191) NOT NULL DEFAULT '',
  original_name varchar(255) NOT NULL DEFAULT '',
  ext varchar(32) NOT NULL DEFAULT '',
  mime varchar(127) NOT NULL DEFAULT '',
  size bigint(20) unsigned NOT NULL DEFAULT 0,
  sha256 char(64) NOT NULL DEFAULT '',
  is_dir tinyint(1) NOT NULL DEFAULT 0,
  original_path varchar(1024) NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  deleted_at datetime NULL,
  deleted_by bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY path_hash (path_hash),
  KEY owner_root (owner_id,root),
  KEY deleted_at (deleted_at),
  KEY sha256 (sha256),
  KEY ext (ext)
) {$charset};";

        $sql['acl'] = "CREATE TABLE {$p}acl (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  subject_type varchar(8) NOT NULL DEFAULT 'role',
  subject_id varchar(64) NOT NULL DEFAULT '',
  root varchar(16) NOT NULL DEFAULT '*',
  path_prefix varchar(512) NOT NULL DEFAULT '/',
  effect varchar(5) NOT NULL DEFAULT 'allow',
  caps text NULL,
  priority int(11) NOT NULL DEFAULT 10,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY subject (subject_type,subject_id),
  KEY root_prefix (root,path_prefix(191))
) {$charset};";

        $sql['shares'] = "CREATE TABLE {$p}shares (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  token_hash char(64) NOT NULL DEFAULT '',
  file_id bigint(20) unsigned NOT NULL DEFAULT 0,
  owner_id bigint(20) unsigned NOT NULL DEFAULT 0,
  password_hash varchar(255) NOT NULL DEFAULT '',
  expires_at datetime NULL,
  max_downloads int(10) unsigned NOT NULL DEFAULT 0,
  download_count int(10) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  revoked_at datetime NULL,
  last_access_at datetime NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY token_hash (token_hash),
  KEY file_id (file_id),
  KEY owner_id (owner_id)
) {$charset};";

        $sql['mirrors'] = "CREATE TABLE {$p}mirrors (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  download_id bigint(20) unsigned NOT NULL DEFAULT 0,
  label varchar(100) NOT NULL DEFAULT '',
  kind varchar(8) NOT NULL DEFAULT 'external',
  file_id bigint(20) unsigned NOT NULL DEFAULT 0,
  url varchar(2048) NOT NULL DEFAULT '',
  code varchar(32) NOT NULL DEFAULT '',
  sort int(11) NOT NULL DEFAULT 0,
  enabled tinyint(1) NOT NULL DEFAULT 1,
  clicks bigint(20) unsigned NOT NULL DEFAULT 0,
  health varchar(12) NOT NULL DEFAULT 'unknown',
  checked_at datetime NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY download_sort (download_id,sort),
  KEY file_id (file_id)
) {$charset};";

        $sql['downloads'] = "CREATE TABLE {$p}downloads (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created_at datetime NOT NULL,
  finished_at datetime NULL,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  file_id bigint(20) unsigned NOT NULL DEFAULT 0,
  download_id bigint(20) unsigned NOT NULL DEFAULT 0,
  mirror_id bigint(20) unsigned NOT NULL DEFAULT 0,
  share_id bigint(20) unsigned NOT NULL DEFAULT 0,
  mode varchar(8) NOT NULL DEFAULT 'single',
  bytes_sent bigint(20) unsigned NOT NULL DEFAULT 0,
  http_status smallint(5) unsigned NOT NULL DEFAULT 200,
  range_start bigint(20) unsigned NULL,
  range_end bigint(20) unsigned NULL,
  ip varchar(45) NOT NULL DEFAULT '',
  ua varchar(255) NOT NULL DEFAULT '',
  elapsed_ms int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY user_time (user_id,created_at),
  KEY file_time (file_id,created_at),
  KEY item_time (download_id,created_at),
  KEY created_at (created_at),
  KEY mirror_id (mirror_id),
  KEY share_id (share_id)
) {$charset};";

        $sql['audit'] = "CREATE TABLE {$p}audit (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created_at datetime NOT NULL,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  action varchar(48) NOT NULL DEFAULT '',
  root varchar(16) NOT NULL DEFAULT '',
  rel_path varchar(1024) NOT NULL DEFAULT '',
  file_id bigint(20) unsigned NOT NULL DEFAULT 0,
  status varchar(12) NOT NULL DEFAULT 'ok',
  ip varchar(45) NOT NULL DEFAULT '',
  ua varchar(255) NOT NULL DEFAULT '',
  meta text NULL,
  PRIMARY KEY  (id),
  KEY user_time (user_id,created_at),
  KEY action_time (action,created_at),
  KEY created_at (created_at)
) {$charset};";

        $sql['uploads'] = "CREATE TABLE {$p}uploads (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  upload_key char(32) NOT NULL DEFAULT '',
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  root varchar(16) NOT NULL DEFAULT '',
  target_dir varchar(1024) NOT NULL DEFAULT '',
  original_name varchar(255) NOT NULL DEFAULT '',
  declared_size bigint(20) unsigned NOT NULL DEFAULT 0,
  chunk_size int(10) unsigned NOT NULL DEFAULT 0,
  chunk_total int(10) unsigned NOT NULL DEFAULT 0,
  received text NULL,
  status varchar(12) NOT NULL DEFAULT 'open',
  created_at datetime NOT NULL,
  expires_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY upload_key (upload_key),
  KEY user_id (user_id),
  KEY expires_at (expires_at)
) {$charset};";

        $sql['quota'] = "CREATE TABLE {$p}quota (
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  root varchar(16) NOT NULL DEFAULT 'shared',
  used_bytes bigint(20) unsigned NOT NULL DEFAULT 0,
  file_count int(10) unsigned NOT NULL DEFAULT 0,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (user_id,root)
) {$charset};";

        return $sql;
    }

    /**
     * 是否存在全部数据表。
     */
    public static function is_installed(): bool
    {
        return self::missing() === [];
    }

    /**
     * 供设置页 / 通知展示：返回缺失的表。
     *
     * @return string[]
     */
    public static function missing(): array
    {
        global $wpdb;

        if (self::$missing_cache !== null) {
            return self::$missing_cache;
        }

        $missing = [];

        foreach (self::names() as $name) {
            $table = self::table($name);
            $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));

            if ($found !== $table) {
                $missing[] = $name;
            }
        }

        self::$missing_cache = $missing;

        return $missing;
    }
}
