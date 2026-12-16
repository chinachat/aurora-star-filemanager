# Aurora Star 文件管理器

WordPress 插件：**沙箱化文件管理器 + 前台下载站**。

- GitHub 仓库：<https://github.com/chinachat/aurora-star-filemanager>
- 插件作者：[chinachat](<https://github.com/chinachat/aurora-star-filemanager>)

- 后台：文件浏览、上传、下载、类型管控、审计
- 前台：下载条目（说明 / 标签 / 大小 / SHA256 / 分流线路）
- 安全：只挂载 `uploads/aurora-star-filemanager/`，不暴露主题与插件源码

完整设计与排期见 [`计划书.md`](计划书.md)。

## 当前进度（M0–M7）

已完成：

- [x] 插件引导、命名空间自动加载
- [x] 8 张数据表（files / acl / shares / mirrors / downloads / audit / uploads / quota）
- [x] 激活流程：建表、默认选项、沙箱目录与 `.htaccess` 硬化、能力授权
- [x] 后台顶级菜单 + 9 个子页
- [x] 设置页（Settings API，7 组设置）
- [x] 下载条目 CPT + 分类法 + 元框 + 列表列
- [x] 卸载清理（可选删除数据）
- [x] 路径沙箱 `PathGuard`（穿越拦截、符号链接拒绝、realpath 前缀校验）
- [x] 存储读写 `Storage`（列举、原子落盘、递归复制、临时目录）
- [x] 文件索引 `FilesRepo` / `Indexer`（重建索引 + 搜索）
- [x] 文件浏览界面：目录树、面包屑、列表、搜索、排序、分页
- [x] 分片上传：init / chunk / complete / 取消，断点查询接口
- [x] 七步类型校验：扩展名策略、硬禁、finfo、交叉校验、PE 头、图片重编码、SVG 净化
- [x] 配额：单文件上限、用户容量、文件数
- [x] 流式下载：令牌、Range、ETag、HEAD、限速、下载记录
- [x] 上传 UI：按钮、拖拽、队列、进度、错误提示
- [x] 文件操作：新建文件夹、重命名、移动、复制（目录递归）
- [x] 回收站：删除、列表、恢复、彻底删除
- [x] 多选、行内操作、下载选中项
- [x] 文件浏览器「发布」：按路径自动建下载条目（标题 / 版本 / 平台 / 大小 / SHA256）并跳转编辑
- [x] 下载主页按分类分组、标题/副标题可在设置里改、单页支持截图、下载区固定在底部
- [x] 下载页：关联文件下拉选择、截图从媒体库多选、下载地址名称（默认本地下载）、标签前缀、分流有则显示
- [x] 分享链接：创建、一次性显示、有效期、次数上限、撤回、公开下载
- [x] 审计日志：上传/移动/删除/分享等写入，后台可筛选查看
- [x] 下载记录页：累计/今日统计 + 最近 50 条明细
- [x] 控制面板真实统计：文件数/总容量/今日下载/有效分享/回收站


- [x] 前台下载站：模板、列表/单页、标签归档、短代码、主下载 + 分流线路（提取码）、JSON-LD
- [x] 元框支持分流线路编辑与自动大小/SHA256

未开始：压缩/解压、预览与缩略图、回收站自动清理 cron。

前台模板可覆盖：把 single-asfm_download.php、rchive-asfm_download.php、	axonomy-asfm_download_tag.php 放到主题目录即可。

## 目录结构

```
aurora-star-filemanager/
├─ aurora-star-filemanager.php     插件入口
├─ uninstall.php            卸载清理
├─ includes/
│  ├─ Plugin.php            钩子注册
│  ├─ Activation.php        激活 / 升级
│  ├─ Capabilities.php      能力定义
│  ├─ Settings.php          设置与清洗
│  ├─ DB/
│  │  ├─ Schema.php         建表 SQL
│  │  ├─ FilesRepo.php      索引读写与搜索
│  │  ├─ UploadRepo.php     上传会话
│  │  └─ DownloadRepo.php   下载记录
│  ├─ Services/
│  │  ├─ PathGuard.php      路径沙箱
│  │  ├─ Storage.php        目录读写与原子落盘
│  │  ├─ Indexer.php        重建索引
│  │  ├─ TypeGuard.php      七步类型校验
│  │  ├─ Quota.php          配额
│  │  ├─ Uploader.php       分片上传
│  │  ├─ Token.php          下载令牌
│  │  └─ Downloader.php     流式下载与 Range
│  ├─ Rest/                 files / uploads / downloads 接口
│  ├─ Admin/                菜单、资源、视图与上传 UI
│  └─ Cpt/                  下载条目与元框
├─ assets/                  css / js
└─ tests/                   smoke.php / lint.ps1
```

## 本地校验

没有 WordPress 环境也能跑：

```powershell
# 1. 语法检查（使用仓库自带的 PHP 8.3）
tools\php\php.exe -l aurora-star-filemanager\aurora-star-filemanager.php
Get-ChildItem aurora-star-filemanager -Recurse -Filter *.php | ForEach-Object {
    & tools\php\php.exe -l $_.FullName
}

# 2. 冒烟测试（用 WP 函数桩跑通激活、菜单、CPT、设置与视图）
tools\php\php.exe aurora-star-filemanager\tests\smoke.php
```

冒烟测试覆盖（201 项）：

- 表结构 SQL 生成（8 张表）
- 激活后的默认选项、沙箱目录、`.htaccess`、能力授权
- `init` 后 CPT 与两个分类法注册
- `admin_menu` 后 9 个子页
- 设置页字段、元框保存与非法值过滤
- 路径穿越、反斜杠、空字节、超长路径拦截
- 目录列举、系统文件隐藏、MIME 与大小格式化
- `/files` 列表、分页、搜索、目录树、越权与穿越拦截
- `POST /files/reindex` 索引统计
- 类型校验：伪装图片、PHP 双扩展名、SVG、PE 头、安装包开关
- 上传全链路：会话初始化、分片哈希、越界拒绝、合并落盘、同名加序号
- 下载令牌：签发、验签、篡改与过期拒绝、Range 解析
- 文件操作：新建、重命名（禁止改成 PHP）、移动、复制、回收站、恢复、彻底删除、越界拒绝

## 安全约束

1. 所有路径必须经过 `PathGuard`，禁止拼接用户输入。
2. 沙箱目录写入 `.htaccess` 禁止脚本执行与目录列表。
3. 危险扩展名硬禁，安装包走独立管线。
4. 下载必须凭短时令牌，不暴露真实存储路径。

## License

GPL-2.0-or-later

## 仓库

<https://github.com/chinachat/aurora-star-filemanager>
