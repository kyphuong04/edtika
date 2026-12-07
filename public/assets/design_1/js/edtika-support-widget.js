/**
 * Widget "Hỗ trợ" nổi (mascot Edti) — resources/views/design_1/web/includes/support_widget.blade.php
 * - Bấm nút "Hỗ trợ" hoặc mascot: thu gọn / mở rộng danh sách kênh.
 * - Icon điện thoại: mở popover "Gọi ngay" + "Nhắn tin SMS" (điện thoại) / "Sao chép số" (máy tính).
 * - Zalo / Facebook / Gọi / SMS là link trực tiếp, không qua trang trung gian.
 */
(function () {
    'use strict';

    var root = document.getElementById('edtikaSupport');
    if (!root) {
        return;
    }

    var channels = document.getElementById('edtikaSupportChannels');
    var toggleBtn = root.querySelector('.edtika-support__toggle');
    var phoneItem = root.querySelector('.edtika-support__item--phone');
    var phoneBtn = root.querySelector('[data-support-phone]');
    var copyBtn = root.querySelector('[data-support-copy]');

    document.body.classList.add('has-edtika-support');

    // Link sms: chỉ hoạt động trên điện thoại / máy tính bảng
    var ua = navigator.userAgent || '';
    var isTouchDevice = /Android|iPhone|iPad|iPod|Mobile|Windows Phone/i.test(ua)
        || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1); // iPadOS báo là Mac
    if (isTouchDevice) {
        root.classList.add('is-touch');
    }

    var setPhoneOpen = function (open) {
        root.classList.toggle('is-phone-open', open);
        if (phoneItem) {
            phoneItem.classList.toggle('is-active', open);
        }
        if (phoneBtn) {
            phoneBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
        }
    };

    var setOpen = function (open) {
        root.classList.toggle('is-open', open);
        toggleBtn.setAttribute('aria-expanded', open ? 'true' : 'false');

        if (channels) {
            channels.setAttribute('aria-hidden', open ? 'false' : 'true');
            // inert: không tab được vào các kênh khi đang thu gọn
            if (open) {
                channels.removeAttribute('inert');
            } else {
                channels.setAttribute('inert', '');
            }
        }

        if (!open) {
            setPhoneOpen(false);
        }
    };

    var isOpen = function () {
        return root.classList.contains('is-open');
    };

    root.querySelectorAll('[data-support-toggle]').forEach(function (el) {
        el.addEventListener('click', function (event) {
            event.stopPropagation();
            setOpen(!isOpen());
        });
    });

    if (phoneBtn) {
        phoneBtn.addEventListener('click', function (event) {
            event.stopPropagation();
            setPhoneOpen(!root.classList.contains('is-phone-open'));
        });
    }

    // Đã chọn kênh -> thu gọn lại (link vẫn mở bình thường)
    root.querySelectorAll('[data-support-close]').forEach(function (link) {
        link.addEventListener('click', function () {
            window.setTimeout(function () {
                setOpen(false);
            }, 150);
        });
    });

    var copyText = function (text) {
        if (navigator.clipboard && window.isSecureContext) {
            return navigator.clipboard.writeText(text);
        }

        return new Promise(function (resolve, reject) {
            var field = document.createElement('textarea');
            field.value = text;
            field.setAttribute('readonly', '');
            field.style.position = 'fixed';
            field.style.opacity = '0';
            document.body.appendChild(field);
            field.select();
            try {
                document.execCommand('copy') ? resolve() : reject();
            } catch (e) {
                reject(e);
            }
            document.body.removeChild(field);
        });
    };

    if (copyBtn) {
        var copyResetTimer = null;

        copyBtn.addEventListener('click', function (event) {
            event.stopPropagation();

            copyText(copyBtn.getAttribute('data-support-copy') || '').then(function () {
                copyBtn.textContent = root.getAttribute('data-copied-text') || 'Copied';
                copyBtn.classList.add('is-done');

                window.clearTimeout(copyResetTimer);
                copyResetTimer = window.setTimeout(function () {
                    copyBtn.textContent = root.getAttribute('data-copy-text') || 'Copy';
                    copyBtn.classList.remove('is-done');
                }, 1800);
            }).catch(function () {
                // Không sao chép được (trình duyệt chặn): số điện thoại vẫn hiển thị để người dùng tự chép
            });
        });
    }

    // Bấm ra ngoài: đóng popover trước, rồi đến danh sách kênh
    document.addEventListener('click', function (event) {
        if (root.contains(event.target)) {
            if (root.classList.contains('is-phone-open') && phoneItem && !phoneItem.contains(event.target)) {
                setPhoneOpen(false);
            }
            return;
        }

        setOpen(false);
    });

    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape') {
            return;
        }

        if (root.classList.contains('is-phone-open')) {
            setPhoneOpen(false);
            if (phoneBtn) {
                phoneBtn.focus();
            }
        } else if (isOpen()) {
            setOpen(false);
            toggleBtn.focus();
        }
    });
})();
