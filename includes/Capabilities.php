<?php
/**
 * 能力（capability）定义与默认授权。
 *
 * v1 只有管理员使用，所有能力默认授予 administrator；
 * 多用户 ACL 的配置界面延后，但引擎与能力常量保持稳定。
 *
 * @package AuroraStar\FileManager
 */

declare(strict_types=1);

namespace AuroraStar\FileManager;

if (!defined('ABSPATH')) {
    exit;
}

final class Capabilities
{
    /** 查看目录与文件列表 */
    public const VIEW = 'asfm_view';

    /** 下载 */
    public const DOWNLOAD = 'asfm_download';

    /** 上传、新建文件夹 */
    public const UPLOAD = 'asfm_upload';

    /** 重命名、移动、复制 */
    public const EDIT = 'asfm_edit';

    /** 在线编辑文本 */
    public const EDIT_TEXT = 'asfm_edit_text';

    /** 删除到回收站 */
    public const DELETE = 'asfm_delete';

    /** 回收站还原 */
    public const RESTORE = 'asfm_restore';

    /** 彻底删除 */
    public const DELETE_FOREVER = 'asfm_delete_forever';

    /** 压缩 / 解压 */
    public const ZIP = 'asfm_zip';

    /** 创建分享 */
    public const SHARE = 'asfm_share';

    /** 发布 / 编辑下载条目 */
    public const PUBLISH = 'asfm_publish';

    /** 查看下载记录与审计 */
    public const VIEW_AUDIT = 'asfm_view_audit';

    /** 插件设置、分流与全局策略 */
    public const MANAGE = 'asfm_manage';

    /**
     * @return string[]
     */
    public static function all(): array
    {
        return [
            self::VIEW,
            self::DOWNLOAD,
            self::UPLOAD,
            self::EDIT,
            self::EDIT_TEXT,
            self::DELETE,
            self::RESTORE,
            self::DELETE_FOREVER,
            self::ZIP,
            self::SHARE,
            self::PUBLISH,
            self::VIEW_AUDIT,
            self::MANAGE,
        ];
    }

    /**
     * 写操作能力，用于"只读模式"拦截。
     *
     * @return string[]
     */
    public static function write_caps(): array
    {
        return [
            self::UPLOAD,
            self::EDIT,
            self::EDIT_TEXT,
            self::DELETE,
            self::RESTORE,
            self::DELETE_FOREVER,
            self::ZIP,
            self::SHARE,
            self::PUBLISH,
        ];
    }

    /**
     * 激活时把全部能力授予管理员。
     */
    public static function grant_defaults(): void
    {
        $role = get_role('administrator');

        if ($role === null) {
            return;
        }

        foreach (self::all() as $cap) {
            $role->add_cap($cap);
        }
    }

    /**
     * 停用时移除能力，保持站点干净。
     */
    public static function revoke_defaults(): void
    {
        $role = get_role('administrator');

        if ($role === null) {
            return;
        }

        foreach (self::all() as $cap) {
            $role->remove_cap($cap);
        }
    }
}
