/* Bảng điều khiển học viên (demo V32): thông báo, từ vựng, lịch, mục tiêu, khung chat. */
(function () {
    'use strict';

    var source = document.getElementById('sdData');
    if (!source) return;

    var data = JSON.parse(source.textContent);
    var lang = data.lang;
    var BASE = '/panel/student-dashboard';

    function $(selector, root) { return (root || document).querySelector(selector); }
    function $$(selector, root) { return Array.prototype.slice.call((root || document).querySelectorAll(selector)); }
    function t(key, values) {
        var text = lang[key] || '';
        Object.keys(values || {}).forEach(function (name) { text = text.split(':' + name).join(values[name]); });
        return text;
    }
    // Tạo phần tử bằng textContent: tên bài, thông báo... không bao giờ được chèn như HTML
    function el(tag, className, text) {
        var node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined && text !== null) node.textContent = text;
        return node;
    }
    function icon(name) {
        var svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        var use = document.createElementNS('http://www.w3.org/2000/svg', 'use');
        svg.setAttribute('class', 'sd-ico');
        svg.setAttribute('aria-hidden', 'true');
        use.setAttribute('href', '#sd-i-' + name);
        svg.appendChild(use);
        return svg;
    }

    function request(method, url, body) {
        var options = {
            method: method,
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': data.csrf, 'X-Requested-With': 'XMLHttpRequest' }
        };
        if (body) {
            options.headers['Content-Type'] = 'application/json';
            options.body = JSON.stringify(body);
        }
        return fetch(url, options).then(function (response) {
            return response.json().catch(function () { return {}; }).then(function (json) {
                if (!response.ok || json.success === false) {
                    // Chỉ hiện câu báo lỗi dành cho người dùng (422/400), còn lại dùng câu chung
                    var known = response.status === 422 || response.status === 400;
                    throw new Error((known && json.message) || t('error'));
                }
                return json;
            });
        }, function () { throw new Error(t('error')); });
    }

    /* ---------------- Popup + toast ---------------- */
    var toastTimer;
    function toast(message) {
        var node = $('.js-sd-toast');
        // Popup <dialog> luôn nằm trên cùng nên toast phải nằm trong popup đang mở
        ($('dialog[open]') || $('.sd-layer')).appendChild(node);
        node.textContent = message;
        node.hidden = false;
        clearTimeout(toastTimer);
        toastTimer = setTimeout(function () { node.hidden = true; }, 3200);
    }
    function showError(modal, message) {
        var node = $('.js-sd-error', modal);
        node.textContent = message || '';
        node.hidden = !message;
    }
    function openModal(id) {
        var modal = document.getElementById(id);
        if (!modal.open) modal.showModal();
        return modal;
    }
    $$('.sd-modal').forEach(function (modal) {
        modal.addEventListener('click', function (event) {
            if (event.target === modal || event.target.closest('.js-sd-close')) modal.close();
        });
    });
    $$('.js-sd-open').forEach(function (button) {
        button.addEventListener('click', function () { openModal(button.dataset.modal); });
    });
    function openInfo(eyebrow, title, content) {
        var modal = document.getElementById('sdInfoModal');
        $('.js-sd-info-eyebrow', modal).textContent = eyebrow;
        $('#sdInfoTitle').textContent = title;
        var body = $('.js-sd-info-body', modal);
        body.textContent = '';
        content.forEach(function (node) { body.appendChild(node); });
        openModal('sdInfoModal');
    }

    /* ---------------- Thông báo ---------------- */
    var noticePop = document.getElementById('sdNoticePop');
    function toggleNotices(open) {
        noticePop.hidden = !open;
        $('.sd-notice-bell').setAttribute('aria-expanded', String(open));
    }
    $$('.js-sd-notice-toggle').forEach(function (button) {
        button.addEventListener('click', function () { toggleNotices(noticePop.hidden); });
    });
    document.addEventListener('click', function (event) {
        if (!noticePop.hidden && !event.target.closest('#sdNotice')) toggleNotices(false);
    });
    $$('.js-sd-notice').forEach(function (button) {
        button.addEventListener('click', function () { openNotice(Number(button.dataset.index)); });
    });

    function openNotice(index) {
        var notice = data.notices[index];
        if (!notice) return;

        var content = [el('p', 'sd-modal-text', notice.message || notice.title)];
        if (notice.url) {
            var foot = el('div', 'sd-modal-foot');
            var link = el('a', 'sd-btn is-primary', t('view_detail'));
            link.href = notice.url;
            foot.appendChild(link);
            content.push(foot);
        }
        toggleNotices(false);
        openInfo(notice.time, notice.title, content);

        if (notice.unread) {
            request('POST', BASE + '/notices/' + notice.id + '/read').then(function () {
                notice.unread = false;
                var dot = $('.sd-pop-row[data-index="' + index + '"] .sd-dot');
                if (dot) dot.remove();
                $('.js-sd-notice-dot').hidden = !data.notices.some(function (item) { return item.unread; });
            }).catch(function () { /* giữ chưa đọc, lần sau mở lại sẽ ghi */ });
        }
    }

    /* ---------------- Từ vựng hôm nay ---------------- */
    var words = data.vocabulary;
    var wordIndex = 0;
    var wordNode = document.getElementById('sdWord');
    var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function placeholderArt() {
        // Hình minh họa chung khi từ chưa có ảnh
        return '<svg viewBox="0 0 186 124" aria-hidden="true"><circle cx="138" cy="30" r="13" fill="#DCCBEC"/>' +
            '<path d="M0 124V96c34-22 66-20 93-4 30-18 62-17 93 2v30z" fill="#E3D5F0"/>' +
            '<path d="M93 48c-13-9-29-11-46-8v46c17-3 33-1 46 8z" fill="#5A2B81"/><path d="M93 48c13-9 29-11 46-8v46c-17-3-33-1-46 8z" fill="#7E53A6"/>' +
            '<path d="M57 53c9-1 18 0 26 4M57 63c9-1 18 0 26 4M103 57c8-4 17-5 26-4M103 67c8-4 17-5 26-4" stroke="#fff" stroke-width="2.4" stroke-linecap="round" fill="none" opacity=".8"/></svg>';
    }
    function highlight(node, text, word) {
        node.textContent = '';
        var at = text.toLowerCase().indexOf(word.toLowerCase());
        if (at < 0) { node.textContent = text; return; }
        node.appendChild(document.createTextNode(text.slice(0, at)));
        node.appendChild(el('mark', '', text.slice(at, at + word.length)));
        node.appendChild(document.createTextNode(text.slice(at + word.length)));
    }
    function renderWord() {
        var word = words[wordIndex];
        var art = $('.js-sd-word-art');
        art.innerHTML = placeholderArt();
        if (word.image) {
            var image = new Image();
            image.alt = '';
            image.onload = function () { if (words[wordIndex] === word) { art.textContent = ''; art.appendChild(image); } };
            image.src = word.image;
        }
        $('.js-sd-word-word').textContent = word.word;
        $('.js-sd-word-phon').textContent = word.phonetic;
        $('.js-sd-word-pos').textContent = word.pos;
        $('.js-sd-word-pos').hidden = !word.pos;
        $('.js-sd-word-mean').textContent = word.meaning || word.definition;
        $('.js-sd-word-colloc-wrap').hidden = !word.collocation;
        highlight($('.js-sd-word-colloc'), word.collocation, word.word);
        $('.js-sd-word-example-wrap').hidden = !word.example;
        highlight($('.js-sd-word-example'), word.example, word.word);
        $$('.js-sd-word-dot').forEach(function (dot, index) {
            dot.classList.toggle('is-active', index === wordIndex);
            if (index === wordIndex) dot.setAttribute('aria-current', 'true'); else dot.removeAttribute('aria-current');
        });
        renderSaved();
    }
    function renderSaved() {
        var button = $('.js-sd-word-save');
        var saved = words[wordIndex].saved;
        var label = t(saved ? 'edit_saved_word' : 'save_word');
        button.classList.toggle('is-saved', saved);
        button.setAttribute('aria-label', label);
        button.title = label;
    }
    function goToWord(index) {
        if (reduceMotion) { wordIndex = index; renderWord(); return; }
        wordNode.classList.add('is-turning');
        setTimeout(function () {
            wordIndex = index;
            renderWord();
            wordNode.classList.remove('is-turning');
        }, 220);
    }
    function speak(word) {
        var fallback = function () {
            if (!window.speechSynthesis) return;
            var utterance = new SpeechSynthesisUtterance(word.word);
            utterance.lang = 'en-GB';
            utterance.rate = .9;
            window.speechSynthesis.cancel();
            window.speechSynthesis.speak(utterance);
        };
        if (!word.audio) { fallback(); return; }
        new Audio(word.audio).play().catch(fallback);
    }

    if (wordNode && words.length) {
        renderWord();
        $('.js-sd-word-audio').addEventListener('click', function () { speak(words[wordIndex]); });
        $('.js-sd-word-save').addEventListener('click', openWordModal);

        var section = document.getElementById('sdVocab');
        var timer = null;
        var stopped = false;
        $$('.js-sd-word-dot').forEach(function (dot) {
            dot.addEventListener('click', function () {
                stopped = true; // học viên tự chọn từ thì không tự đổi nữa
                goToWord(Number(dot.dataset.index));
            });
        });
        if (words.length > 1 && !reduceMotion) {
            timer = setInterval(function () {
                if (stopped) { clearInterval(timer); return; }
                var busy = document.hidden || section.matches(':hover') || section.contains(document.activeElement) || $('dialog[open]');
                if (!busy) goToWord((wordIndex + 1) % words.length);
            }, 10000);
        }
    }

    /* Lưu từ vào Word List */
    var editingWord = null;
    function wordQuery(word) { return { source: word.source, id: word.id }; }
    function openWordModal() {
        editingWord = words[wordIndex];
        var modal = document.getElementById('sdWordModal');
        $('#sdWordTitle').textContent = editingWord.word;
        $('.js-sd-lists', modal).textContent = '…';
        $('.js-sd-word-sync', modal).disabled = true;
        showError(modal, '');
        openModal('sdWordModal');

        request('GET', BASE + '/word-lists?source=' + editingWord.source + '&id=' + editingWord.id).then(function (json) {
            var lists = $('.js-sd-lists', modal);
            lists.textContent = '';
            // Từ chưa lưu ở đâu: chọn sẵn list mặc định cho nhanh
            var any = json.lists.some(function (list) { return list.checked; });
            json.lists.forEach(function (list, index) { addListRow(list, any ? list.checked : index === 0); });
            $('.js-sd-word-sync', modal).disabled = false;
        }).catch(function (error) {
            $('.js-sd-lists', modal).textContent = '';
            showError(modal, error.message);
        });
    }
    function addListRow(list, checked) {
        var row = el('label');
        var input = el('input');
        input.type = 'checkbox';
        input.value = list.id;
        input.checked = checked;
        row.appendChild(input);
        row.appendChild(el('span', '', list.name));
        row.appendChild(el('small', '', t('words_count', { count: list.word_count })));
        $('.js-sd-lists').appendChild(row);
    }
    $('.js-sd-new-list').addEventListener('submit', function (event) {
        event.preventDefault();
        var form = event.target;
        var modal = document.getElementById('sdWordModal');
        var button = $('button', form);
        button.disabled = true;
        showError(modal, '');
        request('POST', '/panel/dictionary/folders/create', { name: form.elements.name.value }).then(function (json) {
            addListRow(json.data, true);
            form.reset();
        }).catch(function (error) { showError(modal, error.message); })
            .then(function () { button.disabled = false; });
    });
    $('.js-sd-word-sync').addEventListener('click', function (event) {
        var modal = document.getElementById('sdWordModal');
        var button = event.currentTarget;
        var word = editingWord;
        var body = wordQuery(word);
        body.lists = $$('.js-sd-lists input:checked').map(function (input) { return Number(input.value); });
        button.disabled = true;
        showError(modal, '');
        request('POST', BASE + '/word-lists/sync', body).then(function (json) {
            word.saved = json.saved;
            renderSaved();
            modal.close();
            toast(json.message);
        }).catch(function (error) { showError(modal, error.message); })
            .then(function () { button.disabled = false; });
    });

    /* ---------------- Lịch sự kiện ---------------- */
    var calendar = data.calendar;
    function renderCalendar() {
        var grid = $('.js-sd-cal-grid');
        grid.textContent = '';
        $('.js-sd-cal-label').textContent = calendar.label;

        for (var blank = 0; blank < calendar.offset; blank++) grid.appendChild(el('span'));
        for (var day = 1; day <= calendar.days; day++) grid.appendChild(dayCell(day));
        $('.js-sd-cal-none').hidden = Object.keys(calendar.events).length > 0;
    }
    function dayCell(day) {
        var events = calendar.events[day] || [];
        var cell = el(events.length ? 'button' : 'span', 'sd-day' + (calendar.today === day ? ' is-today' : ''));
        cell.appendChild(el('span', '', day));
        if (calendar.today === day) cell.setAttribute('aria-current', 'date');
        if (events.length) {
            cell.type = 'button';
            cell.setAttribute('aria-label', t('events_on', { date: events[0].date }) + ': ' + events.map(function (event) { return event.title; }).join(', '));
            cell.appendChild(events.length > 1 ? el('em', '', events.length) : icon(events[0].type === 'workshop' ? 'presentation' : 'video'));
            cell.addEventListener('click', function () { openEvents(events); });
        }
        return cell;
    }
    // Một sự kiện: mở thẳng chi tiết. Nhiều sự kiện trong ngày: hiện danh sách để chọn.
    function openEvents(events) {
        if (events.length === 1) { viewEvent(events[0]); return; }
        openInfo(t('calendar_title'), t('events_on', { date: events[0].date }), [el('div', 'sd-rows')].concat(modalFoot([closeButton()])));
        events.forEach(function (event) {
            var row = el('div', 'sd-row');
            var text = el('div');
            var button = el('button', 'sd-btn', t('event_detail'));
            text.appendChild(el('b', '', event.title));
            text.appendChild(el('small', '', [event.time, eventLabel(event), event.course].filter(Boolean).join(' · ')));
            button.type = 'button';
            button.addEventListener('click', function () { viewEvent(event, events); });
            row.appendChild(text);
            row.appendChild(button);
            $('#sdInfoModal .sd-rows').appendChild(row);
        });
    }
    function eventLabel(event) {
        if (event.type !== 'workshop') return t('event_live');
        return t(event.has_link ? 'event_workshop_online' : 'event_workshop');
    }
    function closeButton() {
        var button = el('button', 'sd-btn js-sd-close', t('close'));
        button.type = 'button';
        return button;
    }
    function modalFoot(buttons) {
        var foot = el('div', 'sd-modal-foot');
        buttons.forEach(function (button) { if (button) foot.appendChild(button); });
        return foot;
    }

    // Chi tiết sự kiện theo mẫu V32. siblings: các sự kiện cùng ngày, để quay lại danh sách
    function viewEvent(event, siblings, reloaded) {
        var now = Date.now() / 1000;

        // Trang mở từ trước giờ học: đến giờ thì tải lại để lấy link vào lớp
        if (!reloaded && event.state === 'upcoming' && now >= event.start - data.joinMinutes * 60) {
            request('GET', BASE + '/calendar?month=' + calendar.month).then(function (json) {
                var fresh = null;
                calendar = json;
                renderCalendar();
                Object.keys(json.events).forEach(function (day) {
                    json.events[day].forEach(function (item) {
                        if (item.id === event.id && item.type === event.type) { fresh = item; siblings = siblings && json.events[day]; }
                    });
                });
                if (fresh) viewEvent(fresh, siblings, true); else toast(t('event_gone'));
            }).catch(function () { viewEvent(event, siblings, true); });
            return;
        }

        var rows = el('div', 'sd-rows');
        var isLive = event.state === 'open' && now >= event.start;
        var status = event.state === 'ended' ? el('span', 'sd-pill is-gray', t('event_status_ended'))
            : isLive ? el('span', 'sd-pill is-live', '● LIVE')
                : el('span', 'sd-pill', t('event_status_upcoming'));

        [['event_date', event.date], ['event_time', event.time], ['event_teacher', event.teacher], ['event_status', status]].forEach(function (item) {
            if (!item[1]) return;
            var row = el('div', 'sd-row');
            row.appendChild(el('span', '', t(item[0])));
            row.appendChild(item[1].nodeType ? item[1] : el('b', '', item[1]));
            rows.appendChild(row);
        });

        var content = [rows];
        if (event.description) content.push(el('p', 'sd-event-desc', event.description));

        var back = null;
        if (siblings) {
            back = el('button', 'sd-btn sd-foot-back', t('event_back'));
            back.type = 'button';
            back.addEventListener('click', function () { openEvents(siblings); });
        }
        content.push(modalFoot([back, closeButton(), joinButton(event)]));
        openInfo(eventLabel(event), event.title, content);
    }
    function joinButton(event) {
        if (event.join_url) {
            var link = el('a', 'sd-btn is-primary', t('event_join'));
            link.href = event.join_url;
            link.target = '_blank';
            link.rel = 'noopener';
            return link;
        }
        if (event.type === 'workshop' && !event.has_link) return null; // workshop tại chỗ: không có link để vào

        var button = el('button', 'sd-btn is-primary', t({ upcoming: 'event_not_yet', ended: 'event_ended', open: 'event_no_link' }[event.state]));
        button.type = 'button';
        button.disabled = true;
        return button;
    }
    var calendarRequest = 0;
    $$('.js-sd-cal-nav').forEach(function (button) {
        button.addEventListener('click', function () {
            var id = ++calendarRequest;
            var grid = $('.js-sd-cal-grid');
            grid.classList.add('is-loading');
            request('GET', BASE + '/calendar?month=' + calendar[button.dataset.dir]).then(function (json) {
                if (id !== calendarRequest) return; // bấm nhanh nhiều lần: chỉ nhận kết quả cuối
                calendar = json;
                renderCalendar();
            }).catch(function (error) { toast(error.message); })
                .then(function () { if (id === calendarRequest) grid.classList.remove('is-loading'); });
        });
    });
    renderCalendar();

    // Mở từ thông báo: /panel?event=12&month=2026-12
    (function () {
        var params = new URLSearchParams(window.location.search);
        var id = Number(params.get('event'));
        if (!id) return;
        history.replaceState(null, '', window.location.pathname);
        request('GET', BASE + '/calendar?month=' + encodeURIComponent(params.get('month') || '')).then(function (json) {
            calendar = json;
            renderCalendar();
            var day = Object.keys(calendar.events).filter(function (key) {
                return calendar.events[key].some(function (event) { return event.id === id && event.type !== 'session'; });
            })[0];
            if (day) openEvents(calendar.events[day]); else toast(t('event_gone'));
        }).catch(function (error) { toast(error.message); });
    })();

    /* ---------------- Thống kê học tập ---------------- */
    $$('.js-sd-day').forEach(function (button) {
        button.addEventListener('click', function () {
            var day = JSON.parse(button.dataset.day);
            var list = el('div', 'sd-break');
            ['wordlist', 'video', 'practice'].forEach(function (type) {
                var row = el('div');
                row.appendChild(el('span', '', t('activity_' + type)));
                row.appendChild(el('b', '', day[type]));
                list.appendChild(row);
            });
            openInfo(t('stats_title'), t('stats_day', { day: day.label, count: day.value }), [list]);
        });
    });
    function loadYear(year) {
        request('GET', BASE + '/activity' + (year ? '?year=' + year : '')).then(function (json) {
            var body = el('div');
            body.innerHTML = json.html; // HTML do blade year_chart của mình render, chỉ gồm số và nhãn
            openInfo(t('stats_title'), t('stats_month_desc'), [body]);
        }).catch(function (error) { toast(error.message); });
    }
    if ($('.js-sd-year-open')) $('.js-sd-year-open').addEventListener('click', function () { loadYear(); });
    $('.js-sd-info-body').addEventListener('click', function (event) {
        var link = event.target.closest('.js-sd-year');
        if (!link) return;
        event.preventDefault();
        loadYear(link.dataset.year);
    });

    /* ---------------- Mục tiêu ---------------- */
    $('.js-sd-goal').addEventListener('submit', function (event) {
        event.preventDefault();
        var form = event.target;
        var modal = document.getElementById('sdGoalModal');
        var button = $('[type=submit]', form);
        button.disabled = true;
        showError(modal, '');
        request('POST', '/panel/dashboard/save-settings', {
            aim_band: form.elements.aim_band.value || null,
            mock_test_date: form.elements.mock_test_date.value || null
        }).then(function () {
            window.location.reload();
        }).catch(function (error) {
            button.disabled = false;
            showError(modal, error.message);
        });
    });

    /* ---------------- Tin nhắn dùng chung ---------------- */
    function messageNode(message) {
        var node = el('div', 'sd-msg' + (message.mine ? ' is-mine' : ''));
        node.dataset.id = message.id;
        if (!message.mine) node.appendChild(el('strong', '', message.name));
        node.appendChild(document.createTextNode(message.text));
        if (message.attach) {
            var link = el('a', '', t('attachment'));
            link.href = message.attach;
            link.target = '_blank';
            link.rel = 'noopener';
            node.appendChild(document.createElement('br'));
            node.appendChild(link);
        }
        node.appendChild(el('small', '', message.time));
        return node;
    }
    // Thêm tin mới, bỏ qua tin đã có (vừa gửi vừa có lượt tải định kỳ)
    function addMessages(box, messages) {
        var atBottom = box.scrollHeight - box.scrollTop - box.clientHeight < 60;
        messages.forEach(function (message) {
            if ($('[data-id="' + message.id + '"]', box)) return;
            var none = $('.sd-msgs-none', box);
            if (none) none.remove();
            box.appendChild(messageNode(message));
            if (message.mine) atBottom = true;
        });
        if (atBottom) box.scrollTop = box.scrollHeight;
    }
    function lastId(box) {
        return $$('[data-id]', box).reduce(function (max, node) { return Math.max(max, Number(node.dataset.id)); }, 0);
    }
    // Enter để gửi, Shift+Enter xuống dòng. isComposing: đang gõ dấu tiếng Việt thì không gửi
    function bindMessageForm(form, send, errorRoot) {
        var input = form.elements.message;
        var button = $('[type=submit]', form);
        function resize() { input.style.height = 'auto'; input.style.height = Math.min(input.scrollHeight + 2, 110) + 'px'; }
        input.addEventListener('input', resize);
        input.addEventListener('keydown', function (event) {
            if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) { event.preventDefault(); form.requestSubmit(); }
        });
        form.addEventListener('submit', function (event) {
            event.preventDefault();
            if (button.disabled || !input.value.trim()) return;
            button.disabled = true;
            showError(errorRoot, '');
            send(input.value.trim()).then(function () { input.value = ''; resize(); })
                .catch(function (error) { showError(errorRoot, error.message); })
                .then(function () { button.disabled = false; input.focus(); });
        });
    }
    function setBadge(node, count) {
        if (!node) return;
        node.textContent = count > 99 ? '99+' : count;
        node.hidden = !count;
    }

    /* ---------------- Chat Mentor ---------------- */
    var chat = document.getElementById('sdChat');
    var bubble = $('.sd-bubble');
    var chatTimer = null;
    function toggleChat(open) {
        chat.hidden = !open;
        bubble.setAttribute('aria-expanded', String(open));
        clearInterval(chatTimer);
        if (open) {
            loadChat();
            chatTimer = setInterval(function () { if (!document.hidden) loadChat(); }, 6000);
            $('textarea', chat).focus();
        } else {
            bubble.focus();
        }
    }
    function loadChat() {
        var box = $('.js-sd-chat-msgs', chat);
        request('GET', BASE + '/chat?after=' + lastId(box)).then(function (json) {
            if (!json.messages.length && !box.children.length) {
                box.appendChild(el('p', 'sd-msgs-none', t(json.can_send ? 'chat_empty' : 'chat_no_mentor')));
            }
            $('.js-sd-chat-form textarea').disabled = !json.can_send;
            $('.js-sd-chat-form button').disabled = !json.can_send;
            addMessages(box, json.messages);
            setBadge($('.js-sd-chat-badge'), 0);
        }).catch(function (error) { if (!box.children.length) showError(chat, error.message); });
    }
    if (chat) {
        $$('.js-sd-chat-toggle').forEach(function (button) {
            button.addEventListener('click', function () { if (!dragged) toggleChat(chat.hidden); });
        });
        bindMessageForm($('.js-sd-chat-form'), function (message) {
            return request('POST', BASE + '/chat', { message: message }).then(function (json) {
                addMessages($('.js-sd-chat-msgs'), [json.item]);
            });
        }, chat);
        // Đếm tin chưa đọc khi khung chat đang đóng
        setInterval(function () {
            if (document.hidden) return;
            request('GET', BASE + '/unread').then(function (json) {
                if (chat.hidden) setBadge($('.js-sd-chat-badge'), json.chat);
                setBadge($('.js-support-badge'), json.support);
            }).catch(function () { /* lần sau thử lại */ });
        }, 60000);
    }

    /* Kéo thả bong bóng chat, nhớ vị trí trên máy này */
    var dragged = false;
    if (bubble) {
        var drag = null;
        var place = function (right, bottom) {
            bubble.style.right = Math.max(4, Math.min(window.innerWidth - bubble.offsetWidth - 4, right)) + 'px';
            bubble.style.bottom = Math.max(4, Math.min(window.innerHeight - bubble.offsetHeight - 4, bottom)) + 'px';
        };
        try {
            var stored = JSON.parse(localStorage.getItem('sdBubble'));
            if (stored) place(stored[0], stored[1]);
        } catch (error) { /* không có localStorage thì dùng vị trí mặc định */ }
        bubble.addEventListener('pointerdown', function (event) {
            var box = bubble.getBoundingClientRect();
            drag = { x: event.clientX, y: event.clientY, right: window.innerWidth - box.right, bottom: window.innerHeight - box.bottom };
            dragged = false;
            bubble.setPointerCapture(event.pointerId);
        });
        bubble.addEventListener('pointermove', function (event) {
            if (!drag) return;
            var dx = event.clientX - drag.x, dy = event.clientY - drag.y;
            if (!dragged && Math.abs(dx) + Math.abs(dy) < 6) return;
            dragged = true;
            place(drag.right - dx, drag.bottom - dy);
        });
        bubble.addEventListener('pointerup', function () {
            drag = null;
            if (!dragged) return;
            try { localStorage.setItem('sdBubble', JSON.stringify([parseInt(bubble.style.right, 10), parseInt(bubble.style.bottom, 10)])); } catch (error) { /* bỏ qua */ }
            setTimeout(function () { dragged = false; }, 0); // sau sự kiện click của lần thả này
        });
        bubble.addEventListener('pointercancel', function () { drag = null; });
    }

    /* ---------------- Hỗ trợ ---------------- */
    var supportModal = document.getElementById('sdSupportModal');
    var openTicketId = null;
    function openSupport() {
        showTicketPane(false);
        openModal('sdSupportModal');
        loadTickets();
    }
    function showTicketPane(detail) {
        $('.js-sd-support-home').hidden = detail;
        $('.js-sd-support-detail').hidden = !detail;
    }
    function loadTickets() {
        request('GET', BASE + '/support').then(function (json) {
            var select = $('.js-sd-support-form select');
            var current = select.value;
            select.textContent = '';
            json.targets.forEach(function (target) {
                var option = el('option', '', target.label);
                option.value = target.value;
                select.appendChild(option);
            });
            if (current) select.value = current;
            renderTickets(json.tickets);
        }).catch(function (error) { showError($('.js-sd-support-form'), error.message); });
    }
    function renderTickets(tickets) {
        var list = $('.js-sd-tickets');
        list.textContent = '';
        if (!tickets.length) list.appendChild(el('p', '', t('support_empty')));
        tickets.forEach(function (ticket) {
            var row = el('button', 'sd-ticket');
            var text = el('span');
            row.type = 'button';
            text.appendChild(el('b', '', ticket.title));
            text.appendChild(el('small', '', [ticket.code, ticket.date, ticket.to].filter(Boolean).join(' · ')));
            row.appendChild(text);
            if (ticket.unread) row.appendChild(el('span', 'sd-ticket-new', ticket.unread));
            row.appendChild(el('span', statusClass(ticket), ticket.status_text));
            row.addEventListener('click', function () { openTicket(ticket.id); });
            list.appendChild(row);
        });
        setBadge($('.js-support-badge'), tickets.reduce(function (sum, ticket) { return sum + ticket.unread; }, 0));
    }
    function statusClass(ticket) {
        return 'sd-pill' + ({ replied: ' is-green', closed: ' is-gray' }[ticket.status] || '');
    }
    function openTicket(id) {
        request('GET', BASE + '/support/' + id).then(function (json) {
            var box = $('.js-sd-ticket-msgs');
            var status = $('.js-sd-ticket-status');
            openTicketId = id;
            $('.js-sd-ticket-title').textContent = json.ticket.title;
            $('.js-sd-ticket-meta').textContent = [json.ticket.code, json.ticket.date, json.ticket.to].filter(Boolean).join(' · ');
            status.className = statusClass(json.ticket) + ' js-sd-ticket-status';
            status.textContent = json.ticket.status_text;
            box.textContent = '';
            showTicketPane(true);
            addMessages(box, json.messages);
            box.scrollTop = box.scrollHeight;
            setBadge($('.js-support-badge'), json.unread.support);
        }).catch(function (error) { toast(error.message); });
    }
    if (supportModal) {
        $('.js-sd-support-back').addEventListener('click', function () { showTicketPane(false); loadTickets(); });
        $('.js-sd-support-form').addEventListener('submit', function (event) {
            event.preventDefault();
            var form = event.target;
            var button = $('[type=submit]', form);
            button.disabled = true;
            showError(form, '');
            request('POST', BASE + '/support', {
                target: form.elements.target.value, title: form.elements.title.value, message: form.elements.message.value
            }).then(function (json) {
                form.elements.title.value = '';
                form.elements.message.value = '';
                renderTickets(json.tickets);
                toast(json.message);
            }).catch(function (error) { showError(form, error.message); })
                .then(function () { button.disabled = false; });
        });
        bindMessageForm($('.js-sd-ticket-form'), function (message) {
            var id = openTicketId;
            return request('POST', BASE + '/support/' + id + '/reply', { message: message }).then(function (json) {
                if (id === openTicketId) addMessages($('.js-sd-ticket-msgs'), [json.item]);
            });
        }, $('.js-sd-support-detail'));

        // Mục "Hỗ trợ" ở sidebar: đang ở dashboard thì mở popup ngay, trang khác thì về /panel?support=1
        document.addEventListener('click', function (event) {
            var link = event.target.closest('a[href="/panel?support=1"]');
            if (!link || event.ctrlKey || event.metaKey || event.shiftKey) return;
            event.preventDefault();
            document.getElementById('panelSidebar').classList.remove('show-sidebar');
            openSupport();
        });
        if (new URLSearchParams(window.location.search).has('support')) {
            history.replaceState(null, '', window.location.pathname);
            openSupport();
        }
    }

    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape' || $('dialog[open]')) return;
        if (!noticePop.hidden) { toggleNotices(false); $('.sd-notice-bell').focus(); }
        else if (chat && !chat.hidden) toggleChat(false);
    });
})();
