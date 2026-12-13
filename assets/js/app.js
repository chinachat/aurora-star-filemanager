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
})();
