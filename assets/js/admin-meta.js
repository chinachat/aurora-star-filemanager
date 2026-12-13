/* 媒体库截图选择器 */
(function ($) {
    'use strict';

    $(function () {
        var frame = null;
        var input = $('#asfm_screenshots');

        $('#asfm-shots-add').on('click', function (event) {
            event.preventDefault();

            if (!frame) {
                frame = wp.media({
                    title: '选择文件截图',
                    button: {text: '使用这些图片'},
                    multiple: 'add',
                    library: {type: 'image'}
                });

                frame.on('select', function () {
                    var ids = input.val() ? input.val().split(',') : [];
                    var html = '';

                    frame.state().get('selection').each(function (attachment) {
                        var data = attachment.toJSON();
                        var thumb = data.sizes && data.sizes.thumbnail ? data.sizes.thumbnail.url : data.url;

                        ids.push(data.id);
                        html += '<img src="' + thumb + '" alt="">';
                    });

                    input.val(ids.join(','));
                    $('.asfm-shots-preview').append(html);
                });
            }

            frame.open();
        });

        $('#asfm-shots-clear').on('click', function (event) {
            event.preventDefault();
            input.val('');
            $('.asfm-shots-preview').empty();
        });
        var drives = ['百度网盘', '阿里云盘', '夸克网盘', '天翼云盘', '迅雷云盘', '115网盘', '蓝奏云', '123云盘', '自定义链接'];

        function mirrorRow() {
            var options = '<option value="">— 选择网盘 —</option>';

            drives.forEach(function (name) {
                options += '<option value="' + name + '">' + name + '</option>';
            });

            return '<tr class="asfm-mirror-row">' +
                '<td><select name="asfm_mirror_label[]">' + options + '</select></td>' +
                '<td><input type="text" class="regular-text asfm-mirror-custom" name="asfm_mirror_custom[]" placeholder="如：公司网盘" style="display:none"></td>' +
                '<td><input type="url" class="large-text" name="asfm_mirror_url[]" placeholder="https://pan.baidu.com/s/..."></td>' +
                '<td><input type="text" class="regular-text" name="asfm_mirror_code[]" placeholder="如 abcd"></td>' +
                '<td><button type="button" class="button-link asfm-mirror-remove">移除</button></td>' +
                '</tr>';
        }

        $('#asfm-mirror-add').on('click', function (event) {
            event.preventDefault();
            $('#asfm-mirror-rows').append(mirrorRow());
        });

        $(document).on('change', '.asfm-mirror-row select', function () {
            $(this).closest('tr').find('.asfm-mirror-custom').toggle(this.value === '自定义链接');
        });

        $(document).on('click', '.asfm-mirror-remove', function (event) {
            event.preventDefault();
            $(this).closest('tr').remove();
        });
    });
})(jQuery);
