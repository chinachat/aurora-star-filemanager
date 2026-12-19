=== Aurora Star 文件管理器 ===
Contributors: chinachat
Tags: file manager, download, file upload, download manager
Requires at least: 6.5
Tested up to: 6.8
Requires PHP: 8.1
Stable tag: 1.0.28
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

沙箱化的文件管理器 + 前台下载站：权限、文件类型管控、限速、分流线路与下载统计。

GitHub 仓库：https://github.com/chinachat/aurora-star-filemanager

== Description ==

Aurora Star 文件管理器把文件访问限制在 `wp-content/uploads/aurora-star-filemanager/` 沙箱内，不会暴露主题、插件或 `wp-config.php`。

主要能力（按里程碑逐步交付）：

* 后台文件浏览、分片上传、下载、回收站、压缩解压
* 类型白名单 + MIME 双重校验，危险扩展名硬禁
* 下载限速、按 IP 每日流量上限、匿名下载
* 下载条目：说明、版本、标签、自动大小与 SHA256
* exe / msi / dmg 等安装包受控发布（PE 头校验、强制附件）
* 主下载 + 分流线路（站内镜像 / 网盘外链，支持提取码）

== Installation ==

1. 上传 `aurora-star-filemanager` 目录到 `/wp-content/plugins/`。
2. 在后台「插件」中启用。
3. 进入「文件管理器 → 设置」确认沙箱目录与上传上限。
4. 若有固定链接，保存一次固定链接设置以刷新 `/downloads/` 规则。

== Frequently Asked Questions ==

= 为什么只能看到 uploads 下的目录？ =

这是安全设计：插件永远不提供整站文件浏览，避免后台账号被盗后直接拿到站点源码或配置。

= 上传后文件存放在哪里？ =

`wp-content/uploads/aurora-star-filemanager/`，目录内自动写入 `.htaccess` 禁止脚本执行与目录列表。

= 限速为什么不生效？ =

若开启了 X-Sendfile / X-Accel-Redirect，PHP 不参与传输，限速会失效。两者只能二选一。

== Changelog ==

= 1.0.28 =
* 首页内容区最大宽度从 1464px（内容 1400px）收窄到默认 1200px，与站点导航/主题容器更协调。
* 新增「首页内容最大宽度（px）」设置（范围 640–1920），可按主题导航宽度调整；单条详情页不受影响。

= 1.0.27 =
* 修复设置页 slug 为 asfm-settings 时未加载后台 app.js / admin.css 的问题，首页大分类排序的拖拽与上下移动按钮现已可用。

= 1.0.26 =
* 下载中心首页新版式：渐变 Hero、搜索框与平台胶囊、分类快捷导航、编号彩色分区卡片。
* 子分类改为无方括号胶囊标签，标签胶囊统一为圆角；悬停仅保留渐变填充与轻浮起，支持减少动态效果。
* 新增后台「首页大分类排序」：拖动/上下按钮调整顶级分类顺序，保存后首页导航与分区同步。

= 1.0.25 =
* 新增「首页展示下载中心」设置：启用后站点首页使用下载中心归档模板，保留主题页眉页脚与站点筛选。

= 1.0.24 =
* 浏览器标题统一为「页面名称 - 站点名称」：聚合页、软件详情页、分类/标签页。

= 1.0.23 =
* 插件说明、作者与页面链接指向 GitHub 仓库。

= 1.0.22 =
* 下载站名称、面包屑与浏览器标题使用后台「下载站标题」设置。

= 1.0.21 =
* 软件截图统一 460:294 画幅并自动裁切。

= 0.9.0 =
* 关联文件改为下拉选择；截图改为媒体库多选；下载地址名称可编辑；标签前缀；下载区底部化。

= 0.8.0 =
* 下载主页按分类分区；主页标题/副标题可在设置编辑；单页新增文件截图；下载区移到底部。

= 0.7.1 =
* 文件浏览器新增「发布」：从文件路径自动创建下载条目并跳转编辑。

= 0.7.0 =
* M7：前台下载站模板、列表/单页、标签归档、短代码、分流线路（含提取码）、JSON-LD。

= 0.6.0 =
* M5：分享链接、审计日志、下载记录页、控制面板真实统计。

= 0.5.0 =
* M3：新建文件夹、重命名、移动、复制、回收站（删除 / 列表 / 恢复 / 彻底删除）、多选与行内操作、按路径签发下载令牌。

= 0.4.0 =
* M2：分片上传（init / chunk / complete / 取消）、七步类型校验、配额、流式下载（令牌 / Range / HEAD / 限速）、下载记录、上传 UI。

= 0.3.0 =
* 更名 Aurora Star 文件管理器（slug：aurora-star-filemanager）。
* 命名空间改为 AuroraStar\FileManager，常量 ASFM_*，表前缀 asfm_*，CPT asfm_download，REST 命名空间 aurora-star-filemanager/v1。

= 0.2.0 =
* M1：路径沙箱 PathGuard、目录列举 Storage、文件索引与重建、文件浏览界面（目录树 / 面包屑 / 列表 / 搜索 / 排序 / 分页）。
* REST：GET /files、GET /files/tree、POST /files/reindex。

= 0.1.0 =
* M0：插件骨架、8 张数据表、后台菜单、设置页、下载条目类型与分类法、元框。
