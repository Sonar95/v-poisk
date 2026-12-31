/* Feed page only. Existing header/footer scripts remain in main.js. */
(function () {
    'use strict';
    var root = document.getElementById('feedPage');
    if (!root) return;
    var helpDetails = document.getElementById('search-help');
    function openHelpFromHash() {
        if (window.location.hash === '#search-help' && helpDetails) {
            helpDetails.open = true;
        }
    }
    openHelpFromHash();
    window.addEventListener('hashchange', openHelpFromHash);
    var toggleFilters = document.getElementById('feedToggleFilters');
    var content = document.getElementById('feedContent');
    var loader = document.getElementById('feedLoader');
    var end = document.getElementById('feedEnd');
    var errorBox = document.getElementById('feedError');
    var more = document.getElementById('feedMore');
    var search = document.getElementById('feedSearch');
    var requestedSearch = new URLSearchParams(window.location.search).get('search');
    if (requestedSearch) search.value = requestedSearch.slice(0, 120);
    function openSearchFromHash() {
        if (window.location.hash !== '#feedSearch') return;
        root.classList.remove('feed-filters-collapsed');
        toggleFilters.setAttribute('aria-expanded', 'true');
        window.requestAnimationFrame(function () { search.focus(); });
    }
    openSearchFromHash();
    window.addEventListener('hashchange', openSearchFromHash);
    var region = document.getElementById('feedRegion');
    var date = document.getElementById('feedDate');
    var savedCount = document.getElementById('feedSavedCount');
    var userId = Number(root.dataset.userId) || 0;
    var initialState = document.getElementById('feedInitialState');
    if (initialState && initialState.content) {
        Array.prototype.slice.call(initialState.content.querySelectorAll('option')).forEach(function (option) {
            region.appendChild(option.cloneNode(true));
        });
    }
    var requestedCategory = new URLSearchParams(window.location.search).get('category') || 'all';
    if (['all', 'svo', 'children', 'civilian', 'found'].indexOf(requestedCategory) === -1) requestedCategory = 'all';
    var state = {
        type: 'all',
        category: requestedCategory,
        page: 0,
        hasMore: initialState ? initialState.dataset.hasMore === '1' : content.querySelectorAll('.feed-card').length >= 12
    };
    var controller = null;
    var requestId = 0;
    var loading = false;
    var failedPage = null;
    var debounce;
    var noticeTimer;
    var saved = [];
    try {
        var stored = JSON.parse(localStorage.getItem('vpoisk.savedReports') || '[]');
        if (Array.isArray(stored)) saved = stored.map(String).filter(function (id) { return /^\d+$/.test(id); });
    } catch (_) { /* Storage may be unavailable in private browsers. */ }
    function updateSavedCount() {
        savedCount.textContent = String(saved.length);
        savedCount.hidden = saved.length === 0;
    }
    updateSavedCount();

    function notice(message) {
        var box = document.getElementById('feedNotice');
        clearTimeout(noticeTimer);
        box.textContent = message;
        box.hidden = false;
        noticeTimer = setTimeout(function () { box.hidden = true; }, 5000);
    }
    function updatePagination() {
        more.hidden = !state.hasMore || loading || failedPage !== null;
        end.hidden = state.hasMore || loading || !content.querySelector('.feed-card');
        root.setAttribute('aria-busy', String(loading));
    }

    // Only the feed label changes. The ISO timestamp remains the source of truth.
    var shortMonths = ['янв', 'фев', 'мар', 'апр', 'мая', 'июн', 'июл', 'авг', 'сен', 'окт', 'ноя', 'дек'];
    function publicationLabel(iso, now) {
        var elapsed = now - Date.parse(iso);
        if (!Number.isFinite(elapsed)) return '';
        var minutes = Math.floor(elapsed / 60000);
        if (minutes < 1) return 'Только что';
        if (minutes < 60) return minutes + ' мин назад';
        if (minutes < 1440) return Math.floor(minutes / 60) + ' ч назад';

        var days = Math.floor(minutes / 1440);
        // Use the site's calendar instead of the viewer's local time zone.
        var start = new Date(iso.slice(0, 19) + 'Z');
        var end = new Date(start.getTime() + elapsed);
        if (days === 1) {
            // Two midnights can pass in less than 48 hours.
            var yesterday = new Date(end.getTime() - 86400000);
            return yesterday.getUTCDate() === start.getUTCDate() ? 'Вчера' : '1 день назад';
        }
        if (days < 7) return days + (days < 5 ? ' дня назад' : ' дней назад');

        // Count completed months, including shorter months and leap years.
        var months = (end.getUTCFullYear() - start.getUTCFullYear()) * 12 + end.getUTCMonth() - start.getUTCMonth();
        var anniversary = new Date(start.getTime());
        anniversary.setUTCMonth(start.getUTCMonth() + months);
        // Clamp dates like January 31 to the last day of the target month.
        if (anniversary.getUTCDate() !== start.getUTCDate()) anniversary.setUTCDate(0);
        if (end < anniversary) months--;

        if (months < 1) {
            var weeks = Math.floor(days / 7);
            return weeks === 1 ? '1 неделю назад' : weeks + ' недели назад';
        }
        if (months === 1) return '1 месяц назад';
        if (months < 12) return months + (months < 5 ? ' месяца назад' : ' месяцев назад');
        return start.getUTCDate() + ' ' + shortMonths[start.getUTCMonth()] + ' ' + start.getUTCFullYear();
    }

    function updatePublicationTimes() {
        if (document.hidden) return;
        var now = Date.now();
        content.querySelectorAll('.feed-post-time[datetime]').forEach(function (time) {
            var label = publicationLabel(time.dateTime, now);
            if (label && label !== time.textContent) time.textContent = label;
        });
    }
    updatePublicationTimes();
    window.setInterval(updatePublicationTimes, 60000);
    document.addEventListener('visibilitychange', updatePublicationTimes);

    function updateCards() {
        content.querySelectorAll('.feed-card').forEach(function (card) {
            var button = card.querySelector('[data-feed-save]');
            var isSaved = saved.indexOf(card.dataset.id) !== -1;
            var saveLabel = isSaved ? 'Сохранено' : 'Сохранить';
            button.setAttribute('aria-pressed', String(isSaved));
            button.setAttribute('aria-label', saveLabel);
            button.setAttribute('title', saveLabel);
            button.querySelector('span').textContent = saveLabel;
            var actions = card.querySelector('.feed-card-actions');
            actions.hidden = !userId || Number(actions.dataset.createdby) !== userId;
            var bump = actions.querySelector('[data-feed-bump]');
            if (!actions.hidden && !bump.dataset.checked) {
                bump.dataset.checked = '1';
                fetch('/assets/handlers/check_bump.php?id=' + encodeURIComponent(card.dataset.id))
                    .then(function (response) { if (!response.ok) throw new Error(); return response.json(); })
                    .then(function (data) {
                        if (!card.isConnected || data.can_bump === undefined) return;
                        if (!data.can_bump) {
                            bump.disabled = true;
                            bump.textContent = 'Через ' + (data.bump_time || 'некоторое время');
                        }
                    }).catch(function () { /* The mutation endpoint still checks eligibility. */ });
            }
        });
    }
    function emptyState() {
        if (state.type === 'saved') {
            content.innerHTML = '<div class="feed-empty"><i class="far fa-bookmark" aria-hidden="true"></i><h2>Нет сохранённых публикаций</h2><p>Нажмите на значок закладки в карточке, чтобы добавить публикацию сюда.</p></div>';
            return;
        }
        content.innerHTML = '<div class="feed-empty"><i class="fas fa-search" aria-hidden="true"></i><h2>Публикаций не найдено</h2><p>Попробуйте изменить запрос или сбросить фильтры.</p></div>';
    }
    async function load(page, replace) {
        if (loading && !replace) return;
        if (controller) controller.abort();
        controller = new AbortController();
        var current = ++requestId;
        var helpTop = null;
        loading = true;
        failedPage = null;
        errorBox.hidden = true;
        loader.classList.add('active');
        updatePagination();
        var data = new URLSearchParams();
        data.set('action', 'get_feed');
        data.set('type', state.type);
        data.set('saved', state.type === 'saved' ? saved.join(',') : '');
        data.set('category', state.category);
        data.set('search', search.value.trim());
        Array.from(region.selectedOptions).forEach(function(option) {
            if (option.value) data.append('regions[]', option.value);
        });
        data.set('date', date.value);
        data.set('page', String(page));
        try {
            var response = await fetch('/assets/theme/feed-handler.php', {
                method: 'POST', headers: {'X-Requested-With': 'XMLHttpRequest'},
                body: data, signal: controller.signal
            });
            if (!response.ok) throw new Error('HTTP ' + response.status);
            var result = await response.json();
            if (current !== requestId) return;
            if (!result.success || typeof result.html !== 'string') throw new Error('Invalid feed response');
            // On smaller screens new posts are inserted above the help being read.
            if (page > 0 && helpDetails && helpDetails.open && window.innerWidth <= 1200) {
                var bounds = helpDetails.getBoundingClientRect();
                if (bounds.top < window.innerHeight && bounds.bottom > 0) helpTop = bounds.top;
            }
            if (page === 0) content.innerHTML = result.html;
            else content.insertAdjacentHTML('beforeend', result.html);
            updatePublicationTimes();
            if (!content.querySelector('.feed-card')) emptyState();
            state.page = page;
            state.hasMore = Boolean(result.has_more);
            updateCards();
        } catch (error) {
            if (error.name === 'AbortError' || current !== requestId) return;
            failedPage = page;
            errorBox.hidden = false;
        } finally {
            if (current === requestId) {
                loading = false;
                loader.classList.remove('active');
                updatePagination();
                if (helpTop !== null) {
                    var shift = helpDetails.getBoundingClientRect().top - helpTop;
                    if (Math.abs(shift) > 1) window.scrollBy({ top: shift, behavior: 'instant' });
                }
            }
        }
    }
    function refresh() {
        clearTimeout(debounce);
        state.page = 0;
        state.hasMore = true;
        load(0, true);
    }
    root.querySelectorAll('[data-tab]').forEach(function (button) {
        button.addEventListener('click', function () {
            state.type = button.dataset.tab;
            root.querySelectorAll('[data-tab]').forEach(function (tab) {
                var selected = tab.dataset.tab === state.type;
                tab.classList.toggle('active', selected);
                tab.setAttribute('aria-pressed', String(selected));
            });
            refresh();
        });
    });
    function selectCategory(value) {
        state.category = value;
        root.querySelectorAll('[data-category]').forEach(function (button) {
            var selected = button.dataset.category === value;
            button.classList.toggle('is-active', selected);
            button.setAttribute('aria-pressed', String(selected));
        });
    }
    root.querySelectorAll('[data-category]').forEach(function (button) {
        button.addEventListener('click', function () { selectCategory(button.dataset.category); refresh(); });
    });
    search.addEventListener('input', function () {
        clearTimeout(debounce);
        debounce = setTimeout(refresh, 350);
    });
    document.getElementById('feedSearchForm').addEventListener('submit', function (event) { event.preventDefault(); refresh(); });
    region.addEventListener('change', refresh);
    date.addEventListener('change', refresh);
    document.getElementById('feedFilters').addEventListener('submit', function (event) { event.preventDefault(); refresh(); });
    document.getElementById('feedFilters').addEventListener('reset', function (event) {
        event.preventDefault();
        search.value = ''; Array.from(region.options).forEach(function(option) { option.selected = false; }); date.value = '';
        selectCategory('all');
        refresh();
    });
    more.addEventListener('click', function () { load(state.page + 1, false); });
    document.getElementById('feedRetry').addEventListener('click', function () {
        var page = failedPage === null ? 0 : failedPage;
        load(page, page === 0);
    });
    if ('IntersectionObserver' in window) {
        new IntersectionObserver(function (entries) {
            if (entries[0].isIntersecting && state.hasMore && !loading && failedPage === null) load(state.page + 1, false);
        }, {rootMargin: '0px 0px 900px 0px'}).observe(document.getElementById('feedSentinel'));
    }

    var contactDialog = document.getElementById('feedContactDialog');
    var shareDialog = document.getElementById('feedShareDialog');
    [contactDialog, shareDialog].forEach(function (dialog) {
        dialog.querySelector('.feed-dialog-close').addEventListener('click', function () { dialog.close(); });
        dialog.addEventListener('click', function (event) { if (event.target === dialog) dialog.close(); });
    });
    var shareUrlInput = document.getElementById('feedShareUrl');
    var shareCopy = document.getElementById('feedShareCopy');
    shareCopy.addEventListener('click', async function () {
        var copied = false;
        try {
            if (navigator.clipboard && window.isSecureContext) {
                await navigator.clipboard.writeText(shareUrlInput.value);
                copied = true;
            }
        } catch (_) { /* Use the selection fallback below. */ }
        if (!copied) {
            shareUrlInput.focus();
            shareUrlInput.select();
            shareUrlInput.setSelectionRange(0, shareUrlInput.value.length);
            try { copied = document.execCommand('copy'); } catch (_) { copied = false; }
        }
        if (copied) {
            shareCopy.querySelector('span').textContent = 'Скопировано';
            notice('Ссылка на объявление скопирована');
            setTimeout(function () { shareCopy.querySelector('span').textContent = 'Копировать'; }, 1800);
        } else {
            window.prompt('Скопируйте ссылку на объявление:', shareUrlInput.value);
        }
    });
    function openFeedPhoto(gallery, link) {
        var photos = [];
        try { photos = JSON.parse(gallery.dataset.feedPhotos || '[]'); } catch (_) {}
        if (!Array.isArray(photos)) photos = [];
        if (!photos.length) photos = [gallery.querySelector('.feed-photo').src];
        var current = Number(gallery.dataset.photoIndex) || 0;
        var title = gallery.querySelector('.feed-photo').alt;

        var lightbox = document.createElement('dialog');
        lightbox.className = 'detail-lightbox';
        lightbox.setAttribute('aria-label', 'Просмотр фотографий: ' + title);
        lightbox.innerHTML = '<div class="detail-lightbox__inner">' +
            '<button type="button" class="detail-lightbox__close" aria-label="Закрыть просмотр"><i class="fas fa-times" aria-hidden="true"></i></button>' +
            '<div class="detail-lightbox__image-wrap">' +
            '<img class="detail-lightbox__image" alt="">' +
            '<button type="button" class="detail-lightbox__arrow detail-lightbox__arrow--prev" aria-label="Предыдущее фото"><i class="fas fa-chevron-left" aria-hidden="true"></i></button>' +
            '<button type="button" class="detail-lightbox__arrow detail-lightbox__arrow--next" aria-label="Следующее фото"><i class="fas fa-chevron-right" aria-hidden="true"></i></button>' +
            '</div><span class="detail-lightbox__count" aria-live="polite"></span></div>';
        document.body.appendChild(lightbox);
        var image = lightbox.querySelector('.detail-lightbox__image');
        var counter = lightbox.querySelector('.detail-lightbox__count');
        lightbox.querySelectorAll('.detail-lightbox__arrow').forEach(function (arrow) {
            arrow.hidden = photos.length < 2;
        });

        function show(index) {
            current = (index + photos.length) % photos.length;
            image.src = photos[current];
            image.alt = title + (photos.length > 1 ? ', фото ' + (current + 1) : '');
            counter.textContent = photos.length > 1 ? (current + 1) + ' / ' + photos.length : '';
            gallery.dataset.photoIndex = String(current);
            gallery.querySelector('.feed-photo').src = photos[current];
            gallery.querySelector('.feed-photo-backdrop').src = photos[current];
            var cardCount = gallery.querySelector('.feed-gallery__count');
            if (cardCount) cardCount.textContent = (current + 1) + ' / ' + photos.length;
        }
        lightbox.querySelector('.detail-lightbox__close').addEventListener('click', function () { lightbox.close(); });
        lightbox.querySelector('.detail-lightbox__arrow--prev').addEventListener('click', function () { show(current - 1); });
        lightbox.querySelector('.detail-lightbox__arrow--next').addEventListener('click', function () { show(current + 1); });
        var imageWrap = lightbox.querySelector('.detail-lightbox__image-wrap');
        var ignoreWrapClick = false;
        lightbox.addEventListener('click', function (event) {
            if (event.target === lightbox || (!ignoreWrapClick && (event.target === imageWrap || event.target === image))) lightbox.close();
        });
        lightbox.addEventListener('keydown', function (event) {
            if (photos.length < 2) return;
            if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
                event.preventDefault();
                show(current + (event.key === 'ArrowRight' ? 1 : -1));
            }
        });
        var touchX = null;
        lightbox.addEventListener('touchstart', function (event) {
            touchX = event.changedTouches[0].clientX;
        }, { passive: true });
        lightbox.addEventListener('touchend', function (event) {
            if (touchX === null || photos.length < 2) return;
            var distance = event.changedTouches[0].clientX - touchX;
            if (Math.abs(distance) > 50) {
                ignoreWrapClick = true;
                show(current + (distance < 0 ? 1 : -1));
                setTimeout(function () { ignoreWrapClick = false; }, 350);
            }
            touchX = null;
        }, { passive: true });
        lightbox.addEventListener('close', function () {
            document.body.classList.remove('detail-lightbox-open');
            lightbox.remove();
            if (link.isConnected) link.focus();
        });
        lightbox.showModal();
        document.body.classList.add('detail-lightbox-open');
        show(current);
        lightbox.querySelector('.detail-lightbox__close').focus();
    }

    root.addEventListener('click', async function (event) {
        var photoLink = event.target.closest('[data-feed-photo-open]');
        if (photoLink && event.button === 0 && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey) {
            event.preventDefault();
            openFeedPhoto(photoLink.closest('.feed-gallery'), photoLink);
            return;
        }
        var button = event.target.closest('button');
        if (!button) return;
        var card = button.closest('.feed-card');
        var id = card ? card.dataset.id : '';
        var title = card ? card.querySelector('.feed-post-title').textContent.trim() : '';
        var url = card ? card.querySelector('.feed-photo-link').href : window.location.href;
        if (button.hasAttribute('data-feed-gallery-prev') || button.hasAttribute('data-feed-gallery-next')) {
            var gallery = button.closest('.feed-gallery');
            var photos = [];
            try { photos = JSON.parse(gallery.dataset.feedPhotos || '[]'); } catch (_) {}
            if (photos.length < 2) return;
            var current = Number(gallery.dataset.photoIndex) || 0;
            var step = button.hasAttribute('data-feed-gallery-next') ? 1 : -1;
            current = (current + step + photos.length) % photos.length;
            gallery.dataset.photoIndex = String(current);
            gallery.querySelector('.feed-photo').src = photos[current];
            gallery.querySelector('.feed-photo-backdrop').src = photos[current];
            gallery.querySelector('.feed-gallery__count').textContent = (current + 1) + ' / ' + photos.length;
            return;
        }
        if (button.hasAttribute('data-feed-contact')) {
            document.getElementById('feedContactPerson').textContent = title;
            document.getElementById('feedContactMail').href = 'mailto:support@v-poisk.ru?subject='
                + encodeURIComponent('Сведения о пропавшем человеке' + (title ? ': ' + title : ''))
                + '&body=' + encodeURIComponent((title ? title + '\n' + url + '\n\n' : '') + 'Что мне известно:\n\nКак со мной связаться:\n');
            contactDialog.showModal();
        } else if (button.hasAttribute('data-feed-share')) {
            var shareText = title ? title + ' — Поиск пропавших людей' : 'Поиск пропавших людей';
            document.getElementById('feedSharePerson').textContent = title;
            shareUrlInput.value = url;
            shareDialog.querySelector('[data-share-network="vk"]').href = 'https://vk.com/share.php?url='
                + encodeURIComponent(url) + '&title=' + encodeURIComponent(shareText);
            shareDialog.querySelector('[data-share-network="max"]').href = 'https://max.ru/:share?text='
                + encodeURIComponent(shareText + '\n' + url);
            shareDialog.querySelector('[data-share-network="telegram"]').href = 'https://t.me/share/url?url='
                + encodeURIComponent(url) + '&text=' + encodeURIComponent(shareText);
            shareDialog.querySelector('[data-share-network="ok"]').href = 'https://connect.ok.ru/offer?url='
                + encodeURIComponent(url) + '&title=' + encodeURIComponent(shareText);
            shareDialog.showModal();
        } else if (button.hasAttribute('data-feed-save')) {
            var next = saved.indexOf(id) === -1 ? saved.concat(id) : saved.filter(function (item) { return item !== id; });
            try {
                localStorage.setItem('vpoisk.savedReports', JSON.stringify(next));
                saved = next;
                updateSavedCount();
                if (state.type === 'saved') refresh();
                else updateCards();
                notice(saved.indexOf(id) !== -1 ? 'Публикация сохранена в этом браузере' : 'Отметка сохранения удалена');
            } catch (_) { notice('Браузер не разрешает сохранение. Вы можете скопировать ссылку.'); }
        } else if (button.hasAttribute('data-feed-edit')) {
            window.location.href = '/index.php?id=47&report_id=' + encodeURIComponent(id);
        } else if (button.hasAttribute('data-feed-hide')) {
            if (typeof window.hideReport === 'function') window.hideReport(Number(id));
        } else if (button.hasAttribute('data-feed-bump')) {
            if (!window.confirm('Поднять эту заявку в начало ленты?')) return;
            button.disabled = true;
            try {
                var response = await fetch('/assets/handlers/bump_report.php', {
                    method: 'POST', headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                    body: 'id=' + encodeURIComponent(id)
                });
                if (!response.ok) throw new Error();
                var result = await response.json();
                notice(result.message || (result.success ? 'Заявка поднята' : 'Не удалось поднять заявку'));
                if (result.success) refresh();
            } catch (_) { notice('Не удалось поднять заявку. Попробуйте ещё раз.'); }
            finally { button.disabled = false; }
        }
    });
    selectCategory(state.category);
    if (state.category !== 'all' || requestedSearch) {
        state.hasMore = true;
        load(0, true);
    } else if (content.querySelector('.feed-card')) {
        updateCards();
        updatePagination();
    } else {
        // The MODX page cache can be older than the static template. Always
        // populate an empty initial stream without waiting for a filter click.
        state.hasMore = true;
        load(0, true);
    }
})();
