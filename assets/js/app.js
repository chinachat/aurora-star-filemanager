/**
 * Aurora Star 文件管理器 —— 后台脚本（M0 骨架）。
 *
 * 只做两件事：
 * 1. 危险操作二次确认（data-asfm-confirm）。
 * 2. 复制文本按钮（data-asfm-copy），供校验值 / 下载链接复用。
 */
(function () {
    'use strict';

    var data = window.asfmData || {};

    function toast(message, type) {
        var el = document.createElement('div');
        el.className = 'asfm-toast' + (type === 'error' ? ' is-error' : '');
        el.textContent = message;
        el.style.cssText = [
            'position:fixed',
            'right:24px',
            'bottom:24px',
            'z-index:100000',
            'padding:10px 14px',
            'border-radius:6px',
            'background:' + (type === 'error' ? '#d63638' : '#1d2327'),
            'color:#fff',
            'font-size:13px',
            'box-shadow:0 4px 14px rgba(0,0,0,.2)'
        ].join(';');
        document.body.appendChild(el);
        window.setTimeout(function () {
            el.remove();
        }, 2600);
    }

    function copyText(text) {
        if (navigator.clipboard && navigator.clipboard.writeText) {
            return navigator.clipboard.writeText(text);
        }

        var area = document.createElement('textarea');
        area.value = text;
        area.style.position = 'fixed';
        area.style.opacity = '0';
        document.body.appendChild(area);
        area.select();
        document.execCommand('copy');
        area.remove();

        return Promise.resolve();
    }

    // 供其他脚本复用。
    window.asfmToast = toast;

    document.addEventListener('click', function (event) {
        var confirmTarget = event.target.closest('[data-asfm-confirm]');

        if (confirmTarget) {
            var message = confirmTarget.getAttribute('data-asfm-confirm') || data.i18n?.confirm || '确定执行该操作？';

            if (!window.confirm(message)) {
                event.preventDefault();
            }

            return;
        }

        var copyTarget = event.target.closest('[data-asfm-copy]');

        if (!copyTarget) {
            return;
        }

        event.preventDefault();
        var value = copyTarget.getAttribute('data-asfm-copy') || '';

        copyText(value).then(function () {
            toast('已复制');
        }).catch(function () {
            toast('复制失败', 'error');
        });
    });
    // 设置页：首页大分类排序（拖动 / 上下按钮）
    document.querySelectorAll('[data-asfm-cat-order]').forEach(function (root) {
        var list = root.querySelector('.asfm-cat-order__list');
        var input = root.querySelector('[data-asfm-cat-order-input]');

        if (!list || !input) {
            return;
        }

        var dragged = null;

        function syncOrder() {
            var items = Array.prototype.slice.call(list.children);
            var ids = [];

            items.forEach(function (item, index) {
                ids.push(item.getAttribute('data-term-id') || '');

                var num = item.querySelector('.asfm-cat-order__num');
                if (num) {
                    num.textContent = ('0' + (index + 1)).slice(-2);
                }

                var up = item.querySelector('[data-dir="up"]');
                var down = item.querySelector('[data-dir="down"]');

                if (up) {
                    up.disabled = index === 0;
                }

                if (down) {
                    down.disabled = index === items.length - 1;
                }
            });

            input.value = ids.join(',');
        }

        list.addEventListener('click', function (event) {
            var button = event.target.closest('[data-dir]');

            if (!button) {
                return;
            }

            event.preventDefault();

            var item = button.closest('.asfm-cat-order__item');

            if (!item) {
                return;
            }

            if (button.getAttribute('data-dir') === 'up' && item.previousElementSibling) {
                list.insertBefore(item, item.previousElementSibling);
            } else if (button.getAttribute('data-dir') === 'down' && item.nextElementSibling) {
                list.insertBefore(item.nextElementSibling, item);
            }

            syncOrder();
            button.focus();
        });

        list.addEventListener('dragstart', function (event) {
            var item = event.target.closest('.asfm-cat-order__item');

            if (!item) {
                return;
            }

            dragged = item;
            item.classList.add('is-dragging');

            if (event.dataTransfer) {
                event.dataTransfer.effectAllowed = 'move';

                try {
                    event.dataTransfer.setData('text/plain', item.getAttribute('data-term-id') || '');
                } catch (error) {
                    // 某些浏览器不允许写入 dataTransfer；排序不依赖它。
                }
            }
        });

        list.addEventListener('dragover', function (event) {
            if (!dragged) {
                return;
            }

            event.preventDefault();

            if (event.dataTransfer) {
                event.dataTransfer.dropEffect = 'move';
            }

            var target = event.target.closest('.asfm-cat-order__item');

            if (!target || target === dragged) {
                return;
            }

            var rect = target.getBoundingClientRect();
            var after = event.clientY > rect.top + rect.height / 2;

            list.insertBefore(dragged, after ? target.nextElementSibling : target);
            syncOrder();
        });

        list.addEventListener('drop', function (event) {
            if (dragged) {
                event.preventDefault();
            }
        });

        list.addEventListener('dragend', function () {
            if (dragged) {
                dragged.classList.remove('is-dragging');
            }

            dragged = null;
            syncOrder();
        });

        syncOrder();
    });
})();
