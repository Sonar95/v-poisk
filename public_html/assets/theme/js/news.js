(function () {
    'use strict';
    var key = 'vpoisk.savedNews';
    var saved = new Set();
    try {
        var stored = JSON.parse(localStorage.getItem(key) || '[]');
        if (Array.isArray(stored)) saved = new Set(stored.filter(function (id) { return /^\d+$/.test(id); }));
    } catch (_) {}

    var page = new URL(location.href);
    var link = document.querySelector('[data-news-saved-link]');
    function renderLink() {
        var url = new URL(link.href, location.href);
        url.search = '';
        var isSaved = page.searchParams.get('view') === 'saved';
        url.searchParams.set('view', 'saved');
        url.searchParams.set('ids', Array.from(saved).join(','));
        link.querySelector('span').textContent = saved.size ? 'Сохранённые (' + saved.size + ')' : 'Сохранённые';
        (isSaved ? link : document.querySelector('[data-news-all]')).setAttribute('aria-current', 'page');
        link.href = url.href;
    }
    if (link) {
        renderLink();
    }
    // A view belongs to an article, whether it was read here or opened directly.
    var candidates = new Set();
    var viewTimers = new Map();
    var viewObserver = 'IntersectionObserver' in window ? new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
            if (entry.isIntersecting && entry.intersectionRatio >= 0.5) candidates.add(entry.target);
            else {
                candidates.delete(entry.target);
                cancelView(entry.target);
            }
        });
        checkViews();
    }, { threshold: 0.5 }) : null;

    function cancelView(card) {
        clearTimeout(viewTimers.get(card));
        viewTimers.delete(card);
    }
    function visibleBounds() {
        var header = document.querySelector('header.site-header');
        var ticker = document.querySelector('.ticker-slot .ticker');
        var nav = document.querySelector('.mobile-bottom-nav');
        var top = Math.max(0, header ? header.getBoundingClientRect().bottom : 0,
            ticker ? ticker.getBoundingClientRect().bottom : 0);
        var bottom = nav && nav.offsetHeight ? nav.getBoundingClientRect().top : window.innerHeight;
        return { top: top, bottom: bottom };
    }
    function halfVisible(card, bounds) {
        if (!card.isConnected || document.hidden || document.querySelector('dialog[open]')) return false;
        var r = card.getBoundingClientRect();
        var w = Math.min(r.right, window.innerWidth) - Math.max(0, r.left);
        var h = Math.min(r.bottom, bounds.bottom) - Math.max(bounds.top, r.top);
        return w > 0 && h > 0 && w * h >= r.width * r.height / 2;
    }
    function checkViews() {
        if (!candidates.size) return;
        var bounds = visibleBounds();
        candidates.forEach(function (card) {
            if (!halfVisible(card, bounds)) return cancelView(card);
            if (viewTimers.has(card)) return;
            viewTimers.set(card, setTimeout(function () {
                viewTimers.delete(card);
                if (!halfVisible(card, visibleBounds())) return;
                candidates.delete(card);
                if (viewObserver) viewObserver.unobserve(card);
                recordView(card.querySelector('[data-news-engagement]'));
            }, 1000));
        });
    }
    // Sticky navigation can cover part of a card without changing its intersection ratio.
    var frame = 0;
    function scheduleCheck() {
        if (!frame && candidates.size) frame = requestAnimationFrame(function () {
            frame = 0;
            checkViews();
        });
    }
    window.addEventListener('scroll', scheduleCheck, { passive: true });
    window.addEventListener('resize', scheduleCheck);
    document.addEventListener('transitionend', scheduleCheck);
    document.addEventListener('toggle', scheduleCheck, true);
    document.addEventListener('close', scheduleCheck, true);
    document.addEventListener('visibilitychange', checkViews);
    window.addEventListener('pagehide', function () { candidates.forEach(cancelView); });
    window.addEventListener('pageshow', checkViews);

    function updateViews(bar, count) {
        var value = bar.querySelector('[data-news-views]');
        // A reaction and a view can finish out of order.
        if (count > Number(value.textContent)) value.textContent = count;
    }
    async function recordView(bar, retry) {
        if (!bar || !bar.isConnected || bar.hasAttribute('data-news-no-view')) return;
        try {
            var response = await fetch('/assets/theme/news-engagement.php', {
                method: 'POST',
                keepalive: true,
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: new URLSearchParams({ id: bar.dataset.newsEngagement, action: 'view' })
            });
            var data = await response.json();
            if (!response.ok || !data.success) throw new Error();
            updateViews(bar, data.views);
        } catch (_) {
            if (!retry) setTimeout(function () { recordView(bar, true); }, 3000);
        }
    }
    function watchViews(bar) {
        if (bar.hasAttribute('data-news-no-view')) return;
        if (bar.closest('[data-news-article]')) {
            if (!document.hidden) return recordView(bar);
            document.addEventListener('visibilitychange', function onVisible() {
                if (document.hidden) return;
                document.removeEventListener('visibilitychange', onVisible);
                recordView(bar);
            });
            return;
        }
        var card = bar.closest('[data-news-id]');
        if (!card) return;
        if (viewObserver) viewObserver.observe(card);
        else {
            candidates.add(card);
            scheduleCheck();
        }
    }

    // Measure the original paragraphs, including their spacing. Only the wrapper
    // is clipped, so the same text stays in place when the reader expands it.
    function initStory(story) {
        var body = story.querySelector('.portal-news__body');
        var button = story.querySelector('.portal-news__toggle');
        if (!body || !button || body.querySelector('a, input, button, iframe, video, img')) return;
        var expanded = false;
        function fit() {
            var rect = body.getBoundingClientRect();
            if (!rect.width) return;
            var line = parseFloat(getComputedStyle(body).lineHeight);
            var lines = rect.width < 380 ? 5 : (rect.width < 550 ? 4 : 3);
            var height = line * lines;
            var paragraph = body.firstElementChild || body;
            for (var i = 1; i < body.children.length; i++) {
                var block = body.children[i];
                if (block.getBoundingClientRect().top - rect.top >= height) break;
                height += parseFloat(getComputedStyle(block).marginTop) || 0;
                paragraph = block;
            }
            var long = rect.height > height + 1;
            var folded = long && !expanded;
            story.classList.toggle('is-folded', folded);
            button.hidden = !long;
            button.setAttribute('aria-expanded', String(!folded));
            button.textContent = folded ? 'Показать ещё' : 'Свернуть';
            if (!folded) return;
            // A short final line may end well before the right edge of the card.
            var range = document.createRange();
            range.selectNodeContents(paragraph);
            var fragments = range.getClientRects();
            var end = rect.width;
            for (var j = 0; j < fragments.length; j++) {
                if (fragments[j].top - rect.top >= height) break;
                if (fragments[j].width) end = fragments[j].right - rect.left;
            }
            var left = Math.max(0, Math.min(end, rect.width - button.offsetWidth));
            story.style.setProperty('--preview-height', height + 'px');
            story.style.setProperty('--toggle-left', left + 'px');
        }
        button.addEventListener('click', function () {
            expanded = !expanded;
            fit();
            if (!expanded) {
                var top = story.getBoundingClientRect().top;
                var offset = visibleBounds().top + 12;
                if (top < offset) window.scrollBy(0, top - offset);
            }
            scheduleCheck();
        });
        if ('ResizeObserver' in window) new ResizeObserver(fit).observe(body);
        else window.addEventListener('resize', fit);
        if (story.isConnected) fit();
        else requestAnimationFrame(fit);
    }

    function initCards(root) {
        root.querySelectorAll('[data-news-story]').forEach(initStory);
        root.querySelectorAll('[data-news-save]').forEach(function (button) {
            var id = button.dataset.newsSave;
            function update() {
                var active = saved.has(id);
                button.setAttribute('aria-pressed', String(active));
                button.setAttribute('aria-label', active ? 'Убрать из сохранённых' : 'Сохранить новость');
            }
            update();
            button.hidden = false;
            button.addEventListener('click', function () {
                if (saved.has(id)) saved.delete(id);
                else saved.add(id);
                try { localStorage.setItem(key, JSON.stringify(Array.from(saved))); } catch (_) {}
                update();
                if (link) renderLink();
                if (page.searchParams.get('view') === 'saved') {
                    page.searchParams.set('ids', Array.from(saved).join(','));
                    page.searchParams.delete('page');
                    location.replace(page.href);
                }
            });
        });

        root.querySelectorAll('[data-news-share]').forEach(function (button) {
            if (!navigator.share && !navigator.clipboard) return;
            button.hidden = false;
            button.addEventListener('click', async function () {
                var url = new URL(button.dataset.newsShare, document.baseURI).href;
                try {
                    if (navigator.share) await navigator.share({ url: url });
                    else {
                        await navigator.clipboard.writeText(url);
                        button.title = 'Ссылка скопирована';
                        button.setAttribute('aria-label', button.title);
                    }
                } catch (_) {}
            });
        });

        root.querySelectorAll('[data-news-engagement]').forEach(function (bar) {
            var button = bar.querySelector('[data-news-like]');
            var counter = bar.querySelector('[data-news-like-count]');
            var error = bar.querySelector('[role="status"]');
            function showLike(liked, count) {
                button.setAttribute('aria-pressed', String(liked));
                counter.textContent = count;
            }
            if (button) button.addEventListener('click', async function () {
                if (button.hasAttribute('aria-busy')) return;
                var liked = button.getAttribute('aria-pressed') === 'true';
                var count = Number(counter.textContent);
                button.setAttribute('aria-busy', 'true');
                error.textContent = '';
                showLike(!liked, Math.max(0, count + (liked ? -1 : 1)));
                try {
                    var response = await fetch('/assets/theme/news-engagement.php', {
                        method: 'POST',
                        credentials: 'same-origin',
                        keepalive: true,
                        headers: { 'X-Requested-With': 'XMLHttpRequest' },
                        body: new URLSearchParams({ id: bar.dataset.newsEngagement, action: 'like', liked: liked ? '0' : '1' })
                    });
                    var data = await response.json();
                    if (!response.ok || !data.success || typeof data.liked !== 'boolean' || !Number.isInteger(data.likes)) throw new Error();
                    updateViews(bar, data.views);
                    showLike(data.liked, data.likes);
                } catch (_) {
                    showLike(liked, count);
                    error.textContent = 'Не удалось сохранить отметку «Нравится». Попробуйте ещё раз.';
                } finally {
                    button.removeAttribute('aria-busy');
                }
            });
            watchViews(bar);
        });

    }
    initCards(document);

    document.querySelectorAll('[data-news-uploads]').forEach(function (uploader) {
        var input = uploader.querySelector('input[type="file"]');
        var preview = uploader.querySelector('[data-news-upload-preview]');
        var hint = uploader.querySelector('.portal-news__upload-hint');
        var files = [];
        var urls = [];
        function render() {
            urls.forEach(function (url) { URL.revokeObjectURL(url); });
            urls = [];
            preview.replaceChildren();
            files.forEach(function (file, index) {
                var url = URL.createObjectURL(file);
                urls.push(url);
                var card = document.createElement('div');
                card.className = 'portal-news__attachment';
                var media = document.createElement(file.type.startsWith('video/') ? 'video' : 'img');
                if (media.tagName === 'VIDEO') {
                    media.controls = true;
                    media.playsInline = true;
                    media.preload = 'metadata';
                } else media.alt = file.name;
                media.src = url;
                card.append(media);
                if (typeof DataTransfer === 'function') {
                    var remove = document.createElement('button');
                    remove.type = 'button';
                    remove.textContent = '×';
                    remove.setAttribute('aria-label', 'Убрать ' + file.name);
                    remove.addEventListener('click', function () {
                        files.splice(index, 1);
                        sync();
                    });
                    card.append(remove);
                }
                preview.append(card);
            });
        }
        function sync() {
            var transfer = new DataTransfer();
            files.forEach(function (file) { transfer.items.add(file); });
            input.files = transfer.files;
            render();
        }
        input.addEventListener('change', function () {
            var picked = Array.from(input.files);
            if (typeof DataTransfer !== 'function') {
                files = picked;
                render();
                return;
            }
            var saved = uploader.querySelectorAll('input[name="remove_media[]"]:not(:checked)').length;
            var combined = files.concat(picked.filter(function (file) {
                return !files.some(function (old) { return old.name === file.name && old.size === file.size && old.lastModified === file.lastModified; });
            }));
            if (combined.length + saved > 5 || combined.some(function (file) { return file.size > 20 * 1024 * 1024; })) {
                hint.textContent = 'Можно добавить до 5 вложений, размер каждого — до 20 МБ.';
            } else {
                hint.textContent = 'До 5 вложений, до 20 МБ каждое.';
                files = combined;
            }
            sync();
        });
    });

    var filters = document.querySelector('[data-news-filters]');
    if (filters && filters.requestSubmit) {
        filters.querySelector('[data-news-apply]').hidden = true;
        filters.querySelectorAll('select').forEach(function (select) {
            select.addEventListener('change', function () { filters.requestSubmit(); });
        });
        var search = filters.elements.news_search;
        var searchTimer;
        search.addEventListener('input', function (event) {
            clearTimeout(searchTimer);
            if (!event.isComposing) searchTimer = setTimeout(function () { filters.requestSubmit(); }, 500);
        });
    }

    // A draft in the mobile dialog must not trigger the sidebar's automatic GET.
    function initFilterSheet(source, sheet) {
        var section = source.closest('.portal-news');
        var trigger = section.querySelector('[data-news-open-filters]');
        var summary = section.querySelector('.portal-news__selection');
        var results = section.querySelector('[data-news-results]');
        var mobile = window.matchMedia('(max-width: 780px)');
        var form = sheet.querySelector('form');
        var apply = form.querySelector('[data-sheet-apply]');
        var close = form.querySelector('[data-sheet-close]');
        var categories = form.querySelector('.news-sheet__categories');
        var choices = new Map();
        var selected = new Map();
        var timer, request;
        var fields = ['period', 'format'];
        var current = {
            saved: page.searchParams.get('view') === 'saved',
            category: source.elements.category.value,
            query: source.elements.news_search.defaultValue
        };
        // Use the server-rendered labels, icon paths and supported filter values.
        source.querySelectorAll('.portal-news__category-link').forEach(function (a) {
            var key = new URL(a.href).searchParams.get('category') || '';
            var button = document.createElement('button');
            button.type = 'button';
            button.dataset.sheetCategory = key;
            button.append(a.querySelector('svg').cloneNode(true), a.textContent.trim());
            button.addEventListener('click', function () {
                setCategory(key);
                preview();
            });
            categories.append(button);
            choices.set(key, button);
        });
        fields.forEach(function (name) {
            var original = source.elements[name];
            var control = form.elements[name];
            Array.from(original.options).forEach(function (opt) {
                control.append(opt.cloneNode(true));
            });
            current[name] = original.value;
            if (current[name]) selected.set(name, original.selectedOptions[0].textContent);
        });
        if (current.category && choices.has(current.category)) selected.set('category', choices.get(current.category).textContent);
        if (current.query) selected.set('query', '«' + current.query + '»');
        if (current.saved) selected.set('view', 'Сохранённые');
        if (selected.size) {
            var badge = trigger.querySelector('[data-news-filter-badge]');
            badge.textContent = selected.size;
            badge.hidden = false;
            trigger.setAttribute('aria-label', 'Поиск и фильтры. Выбрано условий: ' + selected.size);
            summary.querySelector('span').textContent = Array.from(selected.values()).reverse().join(' · ');
            summary.hidden = false;
            section.classList.add('has-news-selection');
        }
        var savedOnly, category;
        function setCategory(key) {
            category = key;
            choices.forEach(function (button, value) {
                button.setAttribute('aria-pressed', String(value === key));
            });
        }
        var tabs = form.querySelectorAll('[data-sheet-view]');
        function setView(enabled) {
            savedOnly = enabled;
            tabs.forEach(function (tab) {
                tab.setAttribute('aria-pressed', String((tab.dataset.sheetView === 'saved') === enabled));
            });
        }
        function target() {
            var url = new URL(source.action, document.baseURI);
            var query = form.elements.news_search.value.trim();
            if (savedOnly) {
                url.searchParams.set('view', 'saved');
                var ids = current.saved ? page.searchParams.get('ids') : Array.from(saved).join(',');
                if (ids) url.searchParams.set('ids', ids);
            }
            if (query) url.searchParams.set('news_search', query);
            if (category) url.searchParams.set('category', category);
            fields.forEach(function (name) {
                if (form.elements[name].value) url.searchParams.set(name, form.elements[name].value);
            });
            return url.href;
        }
        function countLabel(count) {
            if (!Number.isInteger(count) || count < 0) return 'Показать результаты';
            if (!count) return 'Нет новостей';
            var last = count % 10, pair = count % 100;
            var word = pair >= 11 && pair <= 14 ? 'новостей'
                : last === 1 ? 'новость' : last >= 2 && last <= 4 ? 'новости' : 'новостей';
            return 'Показать ' + count + ' ' + word;
        }
        function cancelPreview() {
            clearTimeout(timer);
            if (request) request.abort();
            request = null;
        }
        function preview() {
            cancelPreview();
            var url = target();
            apply.textContent = countLabel();
            timer = setTimeout(async function () {
                var pending = new AbortController();
                request = pending;
                try {
                    var response = await fetch(url, {
                        signal: pending.signal, cache: 'no-store',
                        headers: { 'X-Vpoisk-News': 'count' }
                    });
                    if (!response.ok) return;
                    var data = await response.json();
                    if (request === pending && sheet.open) apply.textContent = countLabel(data.count);
                } catch (_) {
                    // Submitting the GET still works when the preview is unavailable.
                }
            }, 300);
        }
        function fill(values) {
            setView(!!values.saved);
            setCategory(values.category || '');
            form.elements.news_search.value = values.query || '';
            fields.forEach(function (name) { form.elements[name].value = values[name] || ''; });
        }
        tabs.forEach(function (tab) {
            tab.addEventListener('click', function () {
                setView(tab.dataset.sheetView === 'saved');
                preview();
            });
        });
        form.elements.news_search.addEventListener('input', function (event) {
            if (!event.isComposing) preview();
        });
        fields.forEach(function (name) { form.elements[name].addEventListener('change', preview); });
        form.querySelector('[data-sheet-reset]').addEventListener('click', function () {
            fill({});
            preview();
        });
        form.addEventListener('submit', function (event) {
            event.preventDefault();
            var url = target();
            sheet.close();
            if (url !== location.href) location.assign(url);
        });
        trigger.addEventListener('click', function () {
            if (sheet.open || !mobile.matches) return;
            fill(current);
            apply.textContent = countLabel(Number(results.dataset.newsTotal));
            sheet.showModal();
            document.documentElement.classList.add('news-sheet-open');
            trigger.setAttribute('aria-expanded', 'true');
            form.querySelector('.news-sheet__body').scrollTop = 0;
            scheduleCheck();
        });
        function dismiss() { if (sheet.open) sheet.close(); }
        close.addEventListener('click', dismiss);
        sheet.addEventListener('click', function (event) { if (event.target === sheet) dismiss(); });
        sheet.addEventListener('close', function () {
            if (sheet.open) return;
            cancelPreview();
            document.documentElement.classList.remove('news-sheet-open');
            trigger.setAttribute('aria-expanded', 'false');
        });
        window.addEventListener('pagehide', dismiss);
        mobile.addEventListener('change', function () {
            clearTimeout(searchTimer);
            if (!mobile.matches) dismiss();
        });
        section.classList.add('has-news-sheet');
    }

    var filterSheet = document.getElementById('newsFilterSheet');
    if (filters && filterSheet && typeof filterSheet.showModal === 'function') {
        initFilterSheet(filters, filterSheet);
    }

    var more = document.querySelector('[data-news-more]');
    if (more) {
        var grid = document.querySelector('[data-news-results]');
        var status = document.querySelector('[data-news-status]');
        var loader = document.querySelector('[data-news-loader]');
        var end = document.querySelector('[data-news-end]');
        var observer;
        var busy = false;
        async function loadMore() {
            if (busy || more.hidden) return;
            busy = true;
            if (observer) observer.unobserve(more);
            status.textContent = '';
            loader.hidden = false;
            loader.classList.add('active');
            more.hidden = true;
            try {
                var response = await fetch(more.href, { headers: { 'X-Vpoisk-News': 'more' } });
                if (!response.ok) throw new Error();
                var result = await response.json();
                var items = document.createElement('template');
                items.innerHTML = result.html;
                var loaded = new Set(Array.from(grid.children, function (card) { return card.dataset.newsId; }));
                items.content.querySelectorAll('[data-news-id]').forEach(function (card) {
                    if (loaded.has(card.dataset.newsId)) card.remove();
                });
                initCards(items.content);
                grid.append(items.content);
                more.hidden = !result.next;
                end.hidden = Boolean(result.next);
                if (result.next) more.href = result.next;
                status.textContent = '';
                if (observer && result.next) observer.observe(more);
            } catch (_) {
                more.hidden = false;
                status.textContent = 'Не удалось загрузить новости. Нажмите «Показать ещё», чтобы повторить.';
            } finally {
                loader.classList.remove('active');
                loader.hidden = true;
                busy = false;
            }
        }
        more.addEventListener('click', function (event) {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            loadMore();
        });
        if ('IntersectionObserver' in window) {
            observer = new IntersectionObserver(function (entries) {
                if (entries[0].isIntersecting) loadMore();
            }, { rootMargin: '0px 0px 900px 0px' });
            observer.observe(more);
        }
    }

    var about = document.querySelector('.portal-news__about-dialog');
    if (about) {
        document.querySelector('[data-news-about]').addEventListener('click', function () { about.showModal(); });
        about.addEventListener('click', function (event) { if (event.target === about) about.close(); });
    }
})();
