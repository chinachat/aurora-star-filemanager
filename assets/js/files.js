/**
 * Aurora Star 文件管理器 —— 文件浏览（M1）。
 *
 * 纯原生脚本，无构建：目录树、面包屑、列表、搜索、排序、分页。
 */
(function () {
    'use strict';

    var cfg = window.asfmData || {};
    var mount = document.getElementById('asfm-files');

    if (!mount) {
        return;
    }

    var state = {
        root: mount.dataset.root || 'shared',
        path: mount.dataset.path || '/',
        page: 1,
        perPage: 50,
        sort: 'name',
        order: 'asc',
        q: '',
        entries: [],
        breadcrumb: [],
        total: 0,
        totalPages: 1,
        canWrite: false,
        loading: false,
        error: ''
    };

    var els = {};

    function esc(value) {
        return String(value == null ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function toast(message, type) {
        if (typeof window.asfmToast === 'function') {
            window.asfmToast(message, type);
        }
    }

    function rootLabel(root) {
        return root === 'personal' ? '个人空间' : '共享空间';
    }

    function iconFor(entry) {
        if (entry.type === 'dir') {
            return 'dashicons-category';
        }

        if (entry.is_image) {
            return 'dashicons-format-image';
        }

        var ext = (entry.ext || '').toLowerCase();
        var groups = {
            'pdf': 'dashicons-media-document',
            'doc': 'dashicons-media-document',
            'docx': 'dashicons-media-document',
            'txt': 'dashicons-media-text',
            'md': 'dashicons-media-text',
            'csv': 'dashicons-media-spreadsheet',
            'xls': 'dashicons-media-spreadsheet',
            'xlsx': 'dashicons-media-spreadsheet',
            'zip': 'dashicons-archive',
            'rar': 'dashicons-archive',
            '7z': 'dashicons-archive',
            'gz': 'dashicons-archive',
            'mp3': 'dashicons-format-audio',
            'wav': 'dashicons-format-audio',
            'ogg': 'dashicons-format-audio',
            'mp4': 'dashicons-format-video',
            'webm': 'dashicons-format-video',
            'mov': 'dashicons-format-video',
            'exe': 'dashicons-download',
            'msi': 'dashicons-download',
            'dmg': 'dashicons-download'
        };

        return groups[ext] || 'dashicons-media-default';
    }

    function buildSkeleton() {
        mount.innerHTML = [
            '<div class="asfm-browser__sidebar">',
            '  <div class="asfm-roots">',
            '    <button type="button" class="asfm-root" data-root="shared">共享空间</button>',
            '    <button type="button" class="asfm-root" data-root="personal">个人空间</button>',
            '  </div>',
            '  <div class="asfm-tree" data-role="tree"></div>',
            '</div>',
            '<div class="asfm-browser__main">',
            '  <nav class="asfm-breadcrumb" data-role="breadcrumb" aria-label="路径"></nav>',
            '  <div class="asfm-toolbar">',
            '    <input type="search" class="asfm-search" data-role="search" placeholder="搜索当前空间的文件名…" aria-label="搜索文件">',
            '    <button type="button" class="button" data-role="refresh">刷新</button>',
            '    <button type="button" class="button" data-role="folder">新建文件夹</button>',
            '    <button type="button" class="button button-primary" data-role="upload">上传文件</button>',
            '    <button type="button" class="button" data-role="download" disabled>下载</button>',
            '    <button type="button" class="button" data-role="trash-selected" disabled>删除</button>',
            '    <button type="button" class="button" data-role="open-trash">回收站</button>',
            '    <button type="button" class="button" data-role="reindex" title="重建搜索索引">重建索引</button>',
            '    <input type="file" multiple hidden data-role="file-input">',
            '    <span class="asfm-toolbar__spacer"></span>',
            '    <span class="asfm-muted" data-role="summary"></span>',
            '  </div>',
            '  <div class="asfm-alert" data-role="alert" hidden></div>',
            '  <div class="asfm-uploads" data-role="uploads" hidden></div>',
            '  <div class="asfm-trash" data-role="trash-panel" hidden></div>',
            '  <div class="asfm-list" data-role="list"></div>',
            '  <div class="asfm-pager" data-role="pager"></div>',
            '</div>'
        ].join('');

        els.tree = mount.querySelector('[data-role="tree"]');
        els.breadcrumb = mount.querySelector('[data-role="breadcrumb"]');
        els.search = mount.querySelector('[data-role="search"]');
        els.refresh = mount.querySelector('[data-role="refresh"]');
        els.folder = mount.querySelector('[data-role="folder"]');
        els.upload = mount.querySelector('[data-role="upload"]');
        els.fileInput = mount.querySelector('[data-role="file-input"]');
        els.download = mount.querySelector('[data-role="download"]');
        els.trashSelected = mount.querySelector('[data-role="trash-selected"]');
        els.openTrash = mount.querySelector('[data-role="open-trash"]');
        els.trashPanel = mount.querySelector('[data-role="trash-panel"]');
        els.reindex = mount.querySelector('[data-role="reindex"]');
        els.summary = mount.querySelector('[data-role="summary"]');
        els.alert = mount.querySelector('[data-role="alert"]');
        els.uploads = mount.querySelector('[data-role="uploads"]');
        els.list = mount.querySelector('[data-role="list"]');
        els.pager = mount.querySelector('[data-role="pager"]');
        els.queue = [];
        els.selected = {};
        els.upload.disabled = true;

        els.folder.addEventListener('click', function () {
            createFolder();
        });

        els.download.addEventListener('click', function () {
            downloadSelected();
        });

        els.trashSelected.addEventListener('click', function () {
            trashSelected();
        });

        els.openTrash.addEventListener('click', function () {
            toggleTrash();
        });

        els.search.addEventListener('input', debounce(function () {
            state.q = els.search.value.trim();
            state.page = 1;
            load();
        }, 350));

        els.refresh.addEventListener('click', function () {
            load();
            loadTree();
        });

        els.upload.addEventListener('click', function () {
            els.fileInput.click();
        });

        els.fileInput.addEventListener('change', function () {
            uploadFiles(els.fileInput.files);
            els.fileInput.value = '';
        });

        els.reindex.addEventListener('click', function () {
            reindex();
        });

        els.list.addEventListener('dragover', function (event) {
            if (!state.canWrite) {
                return;
            }

            event.preventDefault();
            els.list.classList.add('is-dropping');
        });

        els.list.addEventListener('dragleave', function () {
            els.list.classList.remove('is-dropping');
        });

        els.list.addEventListener('drop', function (event) {
            if (!state.canWrite) {
                return;
            }

            event.preventDefault();
            els.list.classList.remove('is-dropping');

            if (event.dataTransfer && event.dataTransfer.files) {
                uploadFiles(event.dataTransfer.files);
            }
        });

        mount.querySelectorAll('[data-root]').forEach(function (button) {
            button.addEventListener('click', function () {
                if (state.root === button.dataset.root) {
                    return;
                }

                state.root = button.dataset.root;
                state.path = '/';
                state.page = 1;
                state.q = '';
                els.search.value = '';
                updateRootButtons();
                load();
                loadTree();
            });
        });

        updateRootButtons();
    }

    function updateRootButtons() {
        mount.querySelectorAll('[data-root]').forEach(function (button) {
            button.classList.toggle('is-active', button.dataset.root === state.root);
        });
    }

    function debounce(fn, wait) {
        var timer = null;

        return function () {
            window.clearTimeout(timer);
            timer = window.setTimeout(fn, wait);
        };
    }

    function api(path, params, method, body, extraHeaders) {
        var url = new URL(cfg.restUrl + path);
        var verb = method || 'GET';

        if (verb === 'GET' || verb === 'DELETE') {
            Object.keys(params || {}).forEach(function (key) {
                if (params[key] !== '' && params[key] != null) {
                    url.searchParams.set(key, params[key]);
                }
            });
        }

        var headers = {'X-WP-Nonce': cfg.nonce || ''};

        Object.keys(extraHeaders || {}).forEach(function (key) {
            headers[key] = extraHeaders[key];
        });

        var options = {
            method: verb,
            credentials: 'same-origin',
            headers: headers
        };

        if (body !== undefined && body !== null) {
            options.body = body;
        }

        return fetch(url.toString(), options).then(function (response) {
            return response.json().catch(function () {
                return null;
            }).then(function (payload) {
                if (!response.ok) {
                    var message = payload && payload.message ? payload.message : '请求失败（' + response.status + '）';
                    throw new Error(message);
                }

                return payload;
            });
        });
    }

    function sha256Hex(buffer) {
        if (!window.crypto || !window.crypto.subtle) {
            return Promise.resolve('');
        }

        return window.crypto.subtle.digest('SHA-256', buffer).then(function (digest) {
            return Array.prototype.map.call(new Uint8Array(digest), function (byte) {
                return byte.toString(16).padStart(2, '0');
            }).join('');
        }).catch(function () {
            return '';
        });
    }

    function uploadFiles(fileList) {
        var files = Array.prototype.slice.call(fileList || []);

        if (!files.length || !state.canWrite) {
            return;
        }

        files.forEach(function (file) {
            els.queue.push({name: file.name, size: file.size, progress: 0, status: '等待中', error: ''});
        });

        renderUploads();

        var chain = Promise.resolve();

        files.forEach(function (file, index) {
            chain = chain.then(function () {
                return uploadOne(file, els.queue[els.queue.length - files.length + index]);
            });
        });
    }

    function uploadOne(file, item) {
        item.status = '准备中';
        renderUploads();

        return api('/uploads/init', {}, 'POST', JSON.stringify({
            root: state.root,
            path: state.path,
            name: file.name,
            size: file.size
        }), {'Content-Type': 'application/json'}).then(function (session) {
            var chunkSize = session.chunk_size;
            var chunks = session.chunks;

            function next(index) {
                if (index >= chunks) {
                    return Promise.resolve();
                }

                var start = index * chunkSize;
                var end = Math.min(start + chunkSize, file.size);
                var blob = file.slice(start, end);

                item.status = '上传中';
                renderUploads();

                return blob.arrayBuffer().then(function (buffer) {
                    return sha256Hex(buffer).then(function (hash) {
                        var headers = {'Content-Type': 'application/octet-stream'};

                        if (hash) {
                            headers['X-Chunk-Sha256'] = hash;
                        }

                        return api('/uploads/' + session.key + '/chunks/' + index, {}, 'PUT', buffer, headers);
                    });
                }).then(function () {
                    item.progress = Math.round(((index + 1) / chunks) * 100);
                    renderUploads();

                    return next(index + 1);
                });
            }

            return next(0).then(function () {
                item.status = '校验中';
                renderUploads();

                return api('/uploads/' + session.key + '/complete', {}, 'POST', '');
            });
        }).then(function (done) {
            item.progress = 100;
            item.status = '完成';
            item.fileId = done && done.id ? done.id : 0;
            renderUploads();
            load();
        }).catch(function (error) {
            item.status = '失败';
            item.error = error.message;
            renderUploads();
        });
    }

    function renderUploads() {
        if (!els.uploads) {
            return;
        }

        if (!els.queue.length) {
            els.uploads.hidden = true;
            els.uploads.innerHTML = '';
            return;
        }

        els.uploads.hidden = false;
        els.uploads.innerHTML = '<div class="asfm-uploads__head"><strong>上传队列</strong>' +
            '<button type="button" class="button-link" data-role="clear-uploads">清空已完成</button></div>' +
            els.queue.map(function (item, index) {
                var meta = item.status + (item.error ? '：' + item.error : '');

                return '<div class="asfm-upload' + (item.status === '失败' ? ' is-error' : '') + '" data-index="' + index + '">' +
                    '<div class="asfm-upload__row">' +
                    '<span class="asfm-upload__name">' + esc(item.name) + '</span>' +
                    '<span class="asfm-upload__size">' + humanSize(item.size) + '</span>' +
                    '<span class="asfm-upload__status">' + esc(meta) + '</span>' +
                    '</div>' +
                    '<div class="asfm-upload__bar"><span style="width:' + Math.max(0, Math.min(100, item.progress)) + '%"></span></div>' +
                    '</div>';
            }).join('');

        var clear = els.uploads.querySelector('[data-role="clear-uploads"]');

        if (clear) {
            clear.addEventListener('click', function () {
                els.queue = els.queue.filter(function (item) {
                    return item.status !== '完成';
                });
                renderUploads();
            });
        }
    }

    function humanSize(bytes) {
        if (!bytes) {
            return '0 B';
        }

        var units = ['B', 'KB', 'MB', 'GB'];
        var value = bytes;
        var unit = 0;

        while (value >= 1024 && unit < units.length - 1) {
            value /= 1024;
            unit++;
        }

        return (unit === 0 ? value : value.toFixed(1)) + ' ' + units[unit];
    }

    function load() {
        state.loading = true;
        state.error = '';
        els.selected = {};
        renderList();

        var params = {
            root: state.root,
            path: state.path,
            page: state.page,
            per_page: state.perPage,
            sort: state.sort,
            order: state.order,
            q: state.q
        };

        api('/files', params).then(function (data) {
            state.entries = data.entries || [];
            state.breadcrumb = data.breadcrumb || [];
            state.total = data.total || 0;
            state.totalPages = data.total_pages || 1;
            state.canWrite = !!data.can_write;
            state.loading = false;
            els.upload.disabled = !state.canWrite;
            els.upload.title = state.canWrite ? '' : '当前不可上传（只读模式或权限不足）';
            renderBreadcrumb();
            renderSummary();
            renderList();
            renderPager();
            highlightTree();
        }).catch(function (error) {
            state.loading = false;
            state.error = error.message;
            state.entries = [];
            renderList();
            renderSummary();
        });
    }

    function loadTree() {
        els.tree.innerHTML = '';

        var wrap = document.createElement('div');
        wrap.className = 'asfm-tree-root';

        var head = document.createElement('button');
        head.type = 'button';
        head.className = 'asfm-tree-label asfm-tree-label--root';
        head.innerHTML = '<span class="dashicons dashicons-portfolio"></span> ' + esc(rootLabel(state.root));
        head.addEventListener('click', function () {
            navigate('/');
        });

        var children = document.createElement('div');
        children.className = 'asfm-tree-children';
        children.innerHTML = '<div class="asfm-muted">加载中…</div>';

        wrap.appendChild(head);
        wrap.appendChild(children);
        els.tree.appendChild(wrap);

        loadTreeChildren(children, '/', 1);
    }

    function loadTreeChildren(container, path, depth) {
        api('/files/tree', {root: state.root, path: path}).then(function (data) {
            container.innerHTML = '';

            if (!data.dirs || !data.dirs.length) {
                container.innerHTML = '<div class="asfm-muted">没有子目录</div>';
                return;
            }

            data.dirs.forEach(function (dir) {
                container.appendChild(buildNode(dir, depth));
            });
        }).catch(function (error) {
            container.innerHTML = '<div class="asfm-alert">' + esc(error.message) + '</div>';
        });
    }

    function buildNode(dir, depth) {
        var node = document.createElement('div');
        node.className = 'asfm-tree-node';
        node.style.paddingLeft = (depth * 14) + 'px';

        var toggle = document.createElement('button');
        toggle.type = 'button';
        toggle.className = 'asfm-tree-toggle';
        toggle.setAttribute('aria-label', '展开目录');
        toggle.textContent = dir.has_children ? '▸' : '';

        var label = document.createElement('button');
        label.type = 'button';
        label.className = 'asfm-tree-label';
        label.dataset.path = dir.path;
        label.innerHTML = '<span class="dashicons dashicons-category"></span> ' + esc(dir.name);
        label.addEventListener('click', function () {
            navigate(dir.path);
        });

        var children = document.createElement('div');
        children.className = 'asfm-tree-children';
        children.hidden = true;

        toggle.addEventListener('click', function () {
            if (!dir.has_children) {
                return;
            }

            var expanded = !children.hidden;

            if (expanded) {
                children.hidden = true;
                toggle.textContent = '▸';
                return;
            }

            children.hidden = false;
            toggle.textContent = '▾';

            if (!children.dataset.loaded) {
                children.dataset.loaded = '1';
                children.innerHTML = '<div class="asfm-muted">加载中…</div>';
                loadTreeChildren(children, dir.path, depth + 1);
            }
        });

        node.appendChild(toggle);
        node.appendChild(label);
        node.appendChild(children);

        return node;
    }

    function highlightTree() {
        mount.querySelectorAll('.asfm-tree-label[data-path]').forEach(function (label) {
            label.classList.toggle('is-active', label.dataset.path === state.path);
        });
    }

    function navigate(path) {
        state.path = path || '/';
        state.page = 1;
        state.q = '';
        els.search.value = '';
        load();
    }

    function renderBreadcrumb() {
        var parts = state.breadcrumb.length
            ? state.breadcrumb
            : [{name: rootLabel(state.root), path: '/'}];

        els.breadcrumb.innerHTML = '';

        parts.forEach(function (item, index) {
            if (index > 0) {
                var sep = document.createElement('span');
                sep.className = 'asfm-breadcrumb__sep';
                sep.textContent = '/';
                els.breadcrumb.appendChild(sep);
            }

            var button = document.createElement('button');
            button.type = 'button';
            button.className = 'asfm-breadcrumb__item';
            button.textContent = item.name;

            if (index === parts.length - 1) {
                button.classList.add('is-current');
                button.disabled = true;
            } else {
                button.addEventListener('click', function () {
                    navigate(item.path);
                });
            }

            els.breadcrumb.appendChild(button);
        });
    }

    function renderSummary() {
        if (state.loading) {
            els.summary.textContent = '加载中…';
            return;
        }

        if (state.q) {
            els.summary.textContent = '搜索“' + state.q + '” · ' + state.total + ' 条结果';
            return;
        }

        els.summary.textContent = state.total + ' 项' + (state.totalPages > 1 ? ' · 第 ' + state.page + '/' + state.totalPages + ' 页' : '');
    }

    function renderList() {
        if (state.loading) {
            els.list.innerHTML = '<div class="asfm-loading">加载中…</div>';
            return;
        }

        if (state.error) {
            els.alert.hidden = false;
            els.alert.textContent = state.error;
            els.list.innerHTML = '';
            return;
        }

        els.alert.hidden = true;

        if (!state.entries.length) {
            els.list.innerHTML = '<div class="asfm-empty-inline"><span class="dashicons dashicons-category"></span><p>' +
                (state.q ? '没有匹配的文件。' : '这个目录是空的。') + '</p></div>';
            return;
        }

        var rows = state.entries.map(function (entry) {
            var checked = els.selected[entry.path] ? ' checked' : '';

            return '<tr class="' + (entry.type === 'dir' ? 'is-dir' : '') + '" data-path="' + esc(entry.path) + '" data-type="' + esc(entry.type) + '">' +
                '<td class="asfm-check"><input type="checkbox" data-check="' + esc(entry.path) + '"' + checked + ' aria-label="选择"></td>' +
                '<td class="asfm-name"><span class="dashicons ' + iconFor(entry) + '"></span> <span class="asfm-name__text">' + esc(entry.name) + '</span></td>' +
                '<td>' + (entry.type === 'dir' ? '文件夹' : esc(entry.ext || '—')) + '</td>' +
                '<td class="asfm-num">' + esc(entry.size_human) + '</td>' +
                '<td>' + esc(entry.mtime_human || '—') + '</td>' +
                '<td class="asfm-row-actions">' +
                (entry.type === 'dir' ? '' : '<button type="button" class="button-link" data-act="publish">发布</button> ') +
                '<button type="button" class="button-link" data-act="rename">重命名</button> ' +
                '<button type="button" class="button-link" data-act="move">移动</button> ' +
                '<button type="button" class="button-link" data-act="copy">复制</button> ' +
                '<button type="button" class="button-link asfm-danger" data-act="trash">删除</button>' +
                '</td>' +
                '</tr>';
        }).join('');

        els.list.innerHTML = '<table class="widefat asfm-list-table"><thead><tr>' +
            '<th class="asfm-check"><input type="checkbox" data-role="check-all" aria-label="全选"></th>' +
            sortHeader('name', '名称') +
            sortHeader('type', '类型') +
            sortHeader('size', '大小') +
            sortHeader('mtime', '修改时间') +
            '<th>操作</th>' +
            '</tr></thead><tbody>' + rows + '</tbody></table>';

        els.list.querySelectorAll('tbody tr').forEach(function (row) {
            row.addEventListener('click', function (event) {
                if (event.target.closest('button, input')) {
                    return;
                }

                if (row.dataset.type === 'dir') {
                    navigate(row.dataset.path);
                    return;
                }

                toggleSelect(row.dataset.path);
            });
        });

        els.list.querySelectorAll('[data-check]').forEach(function (box) {
            box.addEventListener('change', function () {
                setSelected(box.dataset.check, box.checked);
            });
        });

        var checkAll = els.list.querySelector('[data-role="check-all"]');

        if (checkAll) {
            checkAll.addEventListener('change', function () {
                state.entries.forEach(function (entry) {
                    setSelected(entry.path, checkAll.checked);
                });
                renderList();
            });
        }

        els.list.querySelectorAll('[data-act]').forEach(function (button) {
            button.addEventListener('click', function () {
                var row = button.closest('tr');
                var path = row ? row.dataset.path : '';

                if (!path) {
                    return;
                }

                if (button.dataset.act === 'publish') {
                    publishPath(path);
                } else if (button.dataset.act === 'rename') {
                    renamePath(path);
                } else if (button.dataset.act === 'move') {
                    movePaths([path]);
                } else if (button.dataset.act === 'copy') {
                    copyPaths([path]);
                } else if (button.dataset.act === 'trash') {
                    trashPaths([path]);
                }
            });
        });

        updateSelectionUI();

        els.list.querySelectorAll('[data-sort]').forEach(function (header) {
            header.addEventListener('click', function () {
                var field = header.dataset.sort;

                if (state.sort === field) {
                    state.order = state.order === 'asc' ? 'desc' : 'asc';
                } else {
                    state.sort = field;
                    state.order = 'asc';
                }

                state.page = 1;
                load();
            });
        });
    }

    function setSelected(path, checked) {
        if (checked) {
            els.selected[path] = true;
        } else {
            delete els.selected[path];
        }

        updateSelectionUI();
    }

    function toggleSelect(path) {
        setSelected(path, !els.selected[path]);
        renderList();
    }

    function selectedPaths() {
        return Object.keys(els.selected);
    }

    function updateSelectionUI() {
        var count = selectedPaths().length;

        if (els.download) {
            els.download.disabled = count === 0;
        }

        if (els.trashSelected) {
            els.trashSelected.disabled = count === 0;
        }

        var all = els.list.querySelector('[data-role="check-all"]');

        if (all) {
            all.checked = count > 0 && count >= state.entries.length;
        }
    }

    function sortHeader(field, label) {
        var arrow = state.sort === field ? (state.order === 'asc' ? ' ▲' : ' ▼') : '';

        return '<th class="asfm-sortable" data-sort="' + field + '">' + label + arrow + '</th>';
    }

    function postJson(path, data) {
        return api(path, {}, 'POST', JSON.stringify(data), {'Content-Type': 'application/json'});
    }

    function createFolder() {
        var name = window.prompt('新文件夹名称');

        if (!name) {
            return;
        }

        postJson('/files/folder', {root: state.root, path: state.path, name: name}).then(function () {
            toast('已创建文件夹');
            load();
        }).catch(function (error) {
            toast(error.message, 'error');
        });
    }

    function publishPath(path) {
        if (!window.confirm('用这个文件创建下载页面？会自动填写标题、版本、平台、大小与 SHA256。')) {
            return;
        }

        postJson('/files/publish', {root: state.root, paths: [path]}).then(function (result) {
            var item = result.items && result.items[0];

            if (item && item.edit_url) {
                window.location.href = item.edit_url;
                return;
            }

            toast('已创建下载条目');
        }).catch(function (error) {
            toast(error.message, 'error');
        });
    }

    function renamePath(path) {
        var current = path.split('/').pop();
        var name = window.prompt('新名称', current);

        if (!name || name === current) {
            return;
        }

        postJson('/files/rename', {root: state.root, path: path, name: name}).then(function () {
            toast('已重命名');
            load();
        }).catch(function (error) {
            toast(error.message, 'error');
        });
    }

    function movePaths(paths) {
        var dest = window.prompt('目标目录（如 / 或 /sub）', state.path);

        if (dest === null) {
            return;
        }

        postJson('/files/move', {root: state.root, paths: paths, dest: dest}).then(function (result) {
            toast('已移动 ' + (result.count || 0) + ' 项');
            load();
        }).catch(function (error) {
            toast(error.message, 'error');
        });
    }

    function copyPaths(paths) {
        var dest = window.prompt('复制到目录（如 / 或 /sub）', state.path);

        if (dest === null) {
            return;
        }

        postJson('/files/copy', {root: state.root, paths: paths, dest: dest}).then(function (result) {
            toast('已复制 ' + (result.count || 0) + ' 项');
            load();
        }).catch(function (error) {
            toast(error.message, 'error');
        });
    }

    function trashPaths(paths) {
        if (!window.confirm('移入回收站？')) {
            return;
        }

        postJson('/files/trash', {root: state.root, paths: paths}).then(function (result) {
            toast('已移入回收站 ' + (result.count || 0) + ' 项');
            load();
        }).catch(function (error) {
            toast(error.message, 'error');
        });
    }

    function downloadSelected() {
        var paths = selectedPaths();

        if (!paths.length) {
            return;
        }

        postJson('/files/download', {root: state.root, paths: paths}).then(function (result) {
            (result.tokens || []).forEach(function (token) {
                var frame = document.createElement('iframe');
                frame.style.display = 'none';
                frame.src = token.url;
                document.body.appendChild(frame);
                window.setTimeout(function () {
                    frame.remove();
                }, 60000);
            });
            toast('已开始下载');
        }).catch(function (error) {
            toast(error.message, 'error');
        });
    }

    function toggleTrash() {
        if (!els.trashPanel.hidden) {
            els.trashPanel.hidden = true;
            return;
        }

        els.trashPanel.hidden = false;
        loadTrash();
    }

    function loadTrash() {
        els.trashPanel.innerHTML = '<div class="asfm-muted">加载中…</div>';

        api('/files/trash', {root: state.root}).then(function (result) {
            renderTrash(result.items || []);
        }).catch(function (error) {
            els.trashPanel.innerHTML = '<div class="asfm-alert">' + esc(error.message) + '</div>';
        });
    }

    function renderTrash(items) {
        var rows = items.map(function (item) {
            return '<div class="asfm-trash__row" data-id="' + esc(item.id) + '">' +
                '<span class="asfm-trash__name">' + esc(item.name) + '</span>' +
                '<span class="asfm-trash__path">' + esc(item.path) + '</span>' +
                '<span class="asfm-muted">' + esc(item.deleted_at) + '</span>' +
                '<button type="button" class="button button-small" data-act="restore">恢复</button>' +
                '<button type="button" class="button button-small asfm-danger" data-act="purge">彻底删除</button>' +
                '</div>';
        }).join('');

        els.trashPanel.innerHTML = '<div class="asfm-trash__head"><strong>回收站</strong>' +
            '<button type="button" class="button-link" data-role="close-trash">关闭</button></div>' +
            (items.length ? rows : '<div class="asfm-muted">回收站是空的。</div>');

        var close = els.trashPanel.querySelector('[data-role="close-trash"]');

        if (close) {
            close.addEventListener('click', function () {
                els.trashPanel.hidden = true;
            });
        }

        els.trashPanel.querySelectorAll('[data-act="restore"]').forEach(function (button) {
            button.addEventListener('click', function () {
                var id = button.closest('.asfm-trash__row').dataset.id;

                postJson('/files/restore', {root: state.root, id: id}).then(function () {
                    toast('已恢复');
                    loadTrash();
                    load();
                }).catch(function (error) {
                    toast(error.message, 'error');
                });
            });
        });

        els.trashPanel.querySelectorAll('[data-act="purge"]').forEach(function (button) {
            button.addEventListener('click', function () {
                var id = button.closest('.asfm-trash__row').dataset.id;

                if (!window.confirm('彻底删除后不可恢复，确定继续？')) {
                    return;
                }

                api('/files/trash/' + id, {root: state.root}, 'DELETE').then(function () {
                    toast('已彻底删除');
                    loadTrash();
                }).catch(function (error) {
                    toast(error.message, 'error');
                });
            });
        });
    }

    function renderPager() {
        els.pager.innerHTML = '';

        if (state.totalPages <= 1 || state.q) {
            return;
        }

        var prev = document.createElement('button');
        prev.type = 'button';
        prev.className = 'button';
        prev.textContent = '上一页';
        prev.disabled = state.page <= 1;
        prev.addEventListener('click', function () {
            state.page = Math.max(1, state.page - 1);
            load();
        });

        var next = document.createElement('button');
        next.type = 'button';
        next.className = 'button';
        next.textContent = '下一页';
        next.disabled = state.page >= state.totalPages;
        next.addEventListener('click', function () {
            state.page = Math.min(state.totalPages, state.page + 1);
            load();
        });

        var info = document.createElement('span');
        info.className = 'asfm-muted';
        info.textContent = '第 ' + state.page + ' / ' + state.totalPages + ' 页';

        els.pager.appendChild(prev);
        els.pager.appendChild(info);
        els.pager.appendChild(next);
    }

    function reindex() {
        if (!window.confirm('重建索引会重新扫描当前存储空间，确定继续？')) {
            return;
        }

        var body = new URLSearchParams({root: state.root});

        fetch(new URL(cfg.restUrl + '/files/reindex').toString(), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'X-WP-Nonce': cfg.nonce || '',
                'Content-Type': 'application/x-www-form-urlencoded'
            },
            body: body.toString()
        }).then(function (response) {
            return response.json().then(function (json) {
                if (!response.ok) {
                    throw new Error(json && json.message ? json.message : '重建失败');
                }

                toast('已索引 ' + json.indexed + ' 个文件');
            });
        }).catch(function (error) {
            toast(error.message, 'error');
        });
    }

    buildSkeleton();
    load();
    loadTree();
})();
