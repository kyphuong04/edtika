/* Trang Kiến thức & Tin tức: slider bài viết ở /blog và chia sẻ ở trang chi tiết */
(function () {
    'use strict';

    /* ---------------- Slider ----------------
       Cuộn ngang bằng CSS scroll-snap nên vuốt được trên điện thoại và vẫn dùng được khi JS lỗi.
       JS chỉ thêm mũi tên và chấm tròn. */
    function initSlider(root) {
        var track = root.querySelector('.js-blog-slider-track');
        if (!track) return;

        var prev = root.querySelector('.js-blog-slider-prev');
        var next = root.querySelector('.js-blog-slider-next');
        var dots = root.querySelector('.js-blog-slider-dots');
        var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        var cards = track.children;
        var perPage = 1;
        var pages = 1;

        function page() {
            // Đã cuộn hết thì luôn là trang cuối (trang cuối có thể không đủ thẻ)
            if (track.scrollLeft + track.clientWidth >= track.scrollWidth - 4) return pages - 1;
            var step = cards.length > 1 ? cards[1].offsetLeft - cards[0].offsetLeft : track.clientWidth;
            return Math.min(pages - 1, Math.round(track.scrollLeft / (step * perPage)));
        }

        function goTo(index) {
            var card = cards[Math.max(0, Math.min(pages - 1, index)) * perPage];
            track.scrollTo({
                left: card.offsetLeft - cards[0].offsetLeft,
                behavior: reduceMotion ? 'auto' : 'smooth'
            });
        }

        function update() {
            var current = page();
            prev.disabled = current === 0;
            next.disabled = current === pages - 1;
            Array.prototype.forEach.call(dots.children, function (dot, index) {
                dot.setAttribute('aria-current', String(index === current));
            });
        }

        function layout() {
            var step = cards.length > 1 ? cards[1].offsetLeft - cards[0].offsetLeft : track.clientWidth;
            perPage = Math.max(1, Math.floor((track.clientWidth + 20) / step));
            pages = Math.ceil(cards.length / perPage);

            // Luôn hiện, kể cả khi chỉ có một trang (mũi tên tự mờ đi ở hàm update)
            prev.hidden = next.hidden = dots.hidden = false;

            if (dots.children.length !== pages) {
                dots.textContent = '';
                for (var i = 0; i < pages; i++) {
                    var dot = document.createElement('button');
                    dot.type = 'button';
                    dot.setAttribute('aria-label', dots.dataset.label + ' ' + (i + 1));
                    dot.addEventListener('click', goTo.bind(null, i));
                    dots.appendChild(dot);
                }
            }
            update();
        }

        prev.addEventListener('click', function () { goTo(page() - 1); });
        next.addEventListener('click', function () { goTo(page() + 1); });

        var frame = 0;
        track.addEventListener('scroll', function () {
            cancelAnimationFrame(frame);
            frame = requestAnimationFrame(update);
        }, { passive: true });
        window.addEventListener('resize', layout);
        layout();
    }

    /* ---------------- Chia sẻ ---------------- */
    function copyText(text) {
        // navigator.clipboard chỉ có trên HTTPS / localhost
        if (navigator.clipboard && window.isSecureContext) {
            return navigator.clipboard.writeText(text).catch(function () { return legacyCopy(text); });
        }
        return legacyCopy(text);
    }

    function legacyCopy(text) {
        var input = document.createElement('textarea');
        input.value = text;
        input.style.cssText = 'position:fixed;left:-9999px;top:0';
        document.body.appendChild(input);
        input.select();
        var ok = false;
        try { ok = document.execCommand('copy'); } catch (error) { /* trình duyệt chặn */ }
        input.remove();
        return ok ? Promise.resolve() : Promise.reject(new Error('copy'));
    }

    function initShare(root) {
        var status = root.querySelector('.js-blog-share-status');

        function copyWith(message) {
            copyText(root.dataset.url).then(function () {
                status.textContent = message;
            }).catch(function () {
                status.textContent = root.dataset.failed + ' ' + root.dataset.url;
            });
        }

        root.querySelector('.js-blog-share-copy').addEventListener('click', function () { copyWith(root.dataset.copied); });
        // Zalo không có link chia sẻ trực tiếp cho web: chép sẵn liên kết rồi mở Zalo để dán
        root.querySelector('.js-blog-share-zalo').addEventListener('click', function () { copyWith(root.dataset.zalo); });
    }

    /* Bảng trong bài viết: bọc lại để cuộn ngang khi rộng hơn màn hình */
    document.querySelectorAll('.edtika-news-show__article table').forEach(function (table) {
        if (table.parentElement.closest('table')) return;
        var wrap = document.createElement('div');
        wrap.className = 'ed-blog-table';
        table.parentNode.insertBefore(wrap, table);
        wrap.appendChild(table);
    });

    document.querySelectorAll('.js-blog-slider').forEach(initSlider);
    document.querySelectorAll('.js-blog-share').forEach(initShare);
})();
