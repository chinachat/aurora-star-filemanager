/* 文件截图灯箱：点击缩略图弹出大图，支持左右切换与 Esc 关闭 */
(function () {
    'use strict';

    // 提取码 / SHA256 点击复制
    document.addEventListener('click', function (event) {
        var button = event.target.closest('[data-copy-code], [data-copy]');

        if (!button) {
            return;
        }

        var text = button.getAttribute('data-copy-code') || button.getAttribute('data-copy') || '';

        if (!text) {
            return;
        }

        event.preventDefault();

        var done = function () {
            var original = button.textContent;
            button.textContent = '已复制';
            window.setTimeout(function () {
                button.textContent = original;
            }, 1200);
        };

        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(done).catch(function () {});
        } else {
            var area = document.createElement('textarea');
            area.value = text;
            document.body.appendChild(area);
            area.select();
            document.execCommand('copy');
            area.remove();
            done();
        }
    });

    // 评分
    document.querySelectorAll('.asfm-rating').forEach(function (box) {
        var postId = box.getAttribute('data-post-id');
        var stars = box.querySelectorAll('.asfm-star');
        var text = box.querySelector('.asfm-rating__text');
        var average = box.querySelector('.asfm-rating__average');
        var summary = document.querySelector('[data-asfm-rating-summary]');
        var heroStars = document.querySelector('.asfm-hero__stars');
        var summaryStars = box.querySelector('[data-asfm-rating-stars]');
        var api = (window.asfmFront && window.asfmFront.restUrl) || '';

        if (!text) {
            return;
        }

        function paint(avg) {
            stars.forEach(function (star, index) {
                star.classList.toggle('is-filled', index < Math.round(avg));
            });
        }

        paint(parseFloat(text.getAttribute('data-avg')) || 0);

        stars.forEach(function (star) {
            star.addEventListener('click', function () {
                if (!api) {
                    return;
                }

                var value = parseInt(star.getAttribute('data-value'), 10);

                fetch(api.replace(/\/$/, '') + '/downloads/' + encodeURIComponent(postId) + '/rate', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({rating: value})
                }).then(function (response) {
                    return response.json().then(function (data) {
                        if (!response.ok) {
                            throw new Error(data && data.message ? data.message : '评分失败');
                        }

                        return data;
                    });
                }).then(function (data) {
                    paint(data.average);

                    if (average) {
                        average.textContent = data.average;
                    }

                    if (summaryStars) {
                        summaryStars.classList.remove('is-empty');
                    }

                    if (heroStars) {
                        heroStars.classList.remove('is-empty');
                    }

                    if (summary) {
                        summary.textContent = data.average + ' 分 · ' + data.count + ' 人评分';
                    }

                    text.setAttribute('data-avg', data.average);
                    text.setAttribute('data-count', data.count);
                    text.textContent = data.average + ' 分 · ' + data.count + ' 人评分';
                }).catch(function (error) {
                    window.alert(error.message);
                });
            });
        });
    });
    // 截图横向滑动
    document.querySelectorAll('[data-asfm-slider]').forEach(function (slider) {
        var track = slider.querySelector('.asfm-shots__track');
        var prev = slider.querySelector('.asfm-shots__prev');
        var next = slider.querySelector('.asfm-shots__next');

        if (!track || !prev || !next) {
            return;
        }

        var slides = track.querySelectorAll('.asfm-shot');
        var thumbs = Array.prototype.slice.call(slider.querySelectorAll('[data-asfm-thumb]'));
        var counter = slider.querySelector('[data-asfm-counter]');

        function step() {
            var first = slides[0];

            return first ? first.getBoundingClientRect().width + 10 : track.clientWidth * 0.8;
        }

        function currentIndex() {
            if (!slides.length || step() <= 0) {
                return 0;
            }

            return Math.min(slides.length - 1, Math.max(0, Math.round(track.scrollLeft / step())));
        }

        function update() {
            var max = track.scrollWidth - track.clientWidth - 4;
            var active = currentIndex();

            slider.classList.toggle('is-static', track.scrollWidth <= track.clientWidth + 4);
            prev.disabled = track.scrollLeft <= 4;
            next.disabled = track.scrollLeft >= max;

            if (counter) {
                counter.textContent = (active + 1) + ' / ' + slides.length;
            }

            thumbs.forEach(function (thumb, i) {
                thumb.classList.toggle('is-active', i === active);
                thumb.setAttribute('aria-current', i === active ? 'true' : 'false');
            });
        }

        prev.addEventListener('click', function () {
            track.scrollBy({left: -step(), behavior: 'smooth'});
        });

        next.addEventListener('click', function () {
            track.scrollBy({left: step(), behavior: 'smooth'});
        });

        thumbs.forEach(function (thumb, i) {
            thumb.addEventListener('click', function () {
                track.scrollTo({left: i * step(), behavior: 'smooth'});
            });
        });

        track.addEventListener('scroll', update);
        window.addEventListener('resize', update);
        update();
    });
    // 下载中心首页：分类快捷导航高亮
    (function () {
        var links = Array.prototype.slice.call(document.querySelectorAll('.asfm-home-cats__item'));

        if (!links.length) {
            return;
        }

        var sections = links.map(function (link) {
            var id = (link.getAttribute('href') || '').replace(/^#/, '');

            return id ? document.getElementById(id) : null;
        });

        function setActive(index) {
            links.forEach(function (link, i) {
                link.classList.toggle('is-active', i === index);
            });
        }

        links.forEach(function (link, index) {
            link.addEventListener('click', function () {
                setActive(index);
            });
        });

        if ('IntersectionObserver' in window) {
            var visible = {};
            var observer = new IntersectionObserver(function (entries) {
                entries.forEach(function (entry) {
                    visible[entry.target.id] = entry.isIntersecting ? 1 : 0;
                });

                var firstVisible = -1;

                sections.forEach(function (section, index) {
                    if (firstVisible < 0 && section && visible[section.id]) {
                        firstVisible = index;
                    }
                });

                if (firstVisible >= 0) {
                    setActive(firstVisible);
                }
            }, {rootMargin: '-20% 0px -70% 0px', threshold: 0});

            sections.forEach(function (section) {
                if (section) {
                    observer.observe(section);
                }
            });
        }
    })();
    var links = Array.prototype.slice.call(document.querySelectorAll('[data-asfm-lightbox]'));

    if (!links.length) {
        return;
    }

    var overlay = null;
    var image = null;
    var counter = null;
    var index = 0;

    function build() {
        overlay = document.createElement('div');
        overlay.className = 'asfm-lightbox';
        overlay.setAttribute('role', 'dialog');
        overlay.setAttribute('aria-modal', 'true');
        overlay.innerHTML = '<button type="button" class="asfm-lightbox__close" aria-label="关闭">×</button>' +
            '<button type="button" class="asfm-lightbox__prev" aria-label="上一张">‹</button>' +
            '<button type="button" class="asfm-lightbox__next" aria-label="下一张">›</button>' +
            '<figure><img alt=""><figcaption></figcaption></figure>';

        document.body.appendChild(overlay);

        image = overlay.querySelector('img');
        counter = overlay.querySelector('figcaption');

        overlay.querySelector('.asfm-lightbox__close').addEventListener('click', close);
        overlay.querySelector('.asfm-lightbox__prev').addEventListener('click', function (event) {
            event.stopPropagation();
            show(index - 1);
        });
        overlay.querySelector('.asfm-lightbox__next').addEventListener('click', function (event) {
            event.stopPropagation();
            show(index + 1);
        });
        overlay.addEventListener('click', function (event) {
            if (event.target === overlay) {
                close();
            }
        });

        document.addEventListener('keydown', function (event) {
            if (!overlay.classList.contains('is-open')) {
                return;
            }

            if (event.key === 'Escape') {
                close();
            } else if (event.key === 'ArrowLeft') {
                show(index - 1);
            } else if (event.key === 'ArrowRight') {
                show(index + 1);
            }
        });
    }

    function show(next) {
        index = (next + links.length) % links.length;

        var link = links[index];
        var img = link.querySelector('img');

        image.src = link.getAttribute('data-full') || link.getAttribute('href');
        image.alt = img ? img.alt : '';
        counter.textContent = (index + 1) + ' / ' + links.length;

        overlay.classList.add('is-open');
        document.documentElement.classList.add('asfm-lightbox-open');
    }

    function close() {
        overlay.classList.remove('is-open');
        document.documentElement.classList.remove('asfm-lightbox-open');
    }

    links.forEach(function (link, i) {
        link.addEventListener('click', function (event) {
            event.preventDefault();

            if (!overlay) {
                build();
            }

            show(i);
        });
    });
})();
