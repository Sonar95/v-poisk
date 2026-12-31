// main.js - инициализация всех скриптов

// ========== ДАННЫЕ ДЛЯ КАРТЫ ==========
var mapPoints = [];
var mapInstance = null;
var currentClusterer = null;

// ========== БЕГУЩАЯ СТРОКА ==========
function initTicker() {
    var ticker = document.querySelector('.ticker');
    var content = ticker ? ticker.querySelector('.ticker-content') : null;
    var source = content ? content.querySelector('[data-ticker-text]') : null;
    if (!ticker || !content || !source) return;

    var cookieName = 'vpoisk_ticker_closed';
    var isClosed = document.cookie.split(';').some(function(part) {
        return part.trim() === cookieName + '=1';
    });
    if (isClosed) document.documentElement.classList.add('ticker-dismissed');
    var closeButton = ticker.querySelector('.ticker-close');
    if (closeButton) {
        closeButton.addEventListener('click', function() {
            document.cookie = cookieName + '=1; Max-Age=2592000; Path=/; SameSite=Lax; Secure';
            document.documentElement.classList.add('ticker-dismissed');
        });
    }
    var restoreButton = document.querySelector('.ticker-restore');
    if (restoreButton) {
        restoreButton.addEventListener('click', function() {
            document.cookie = cookieName + '=; Max-Age=0; Path=/; SameSite=Lax; Secure';
            document.documentElement.classList.remove('ticker-dismissed');
            if (messages && messages.length) render();
        });
    }

    var messages = source.textContent.split(/\r?\n/).map(function(message) {
        return message.trim();
    }).filter(Boolean);
    if (!messages.length) return;

    function appendMessages(group, duplicate) {
        messages.forEach(function(message) {
            var item = document.createElement('span');
            item.textContent = message;
            if (duplicate) item.setAttribute('aria-hidden', 'true');
            group.appendChild(item);
        });
    }

    function render() {
        content.classList.remove('is-ready');
        content.textContent = '';
        var group = document.createElement('div');
        group.className = 'ticker-content__group';
        appendMessages(group);
        content.appendChild(group);
        while (group.getBoundingClientRect().width < ticker.clientWidth && group.children.length < 100) {
            appendMessages(group, true);
        }
        var copy = group.cloneNode(true);
        copy.setAttribute('aria-hidden', 'true');
        content.appendChild(copy);
        content.style.setProperty('--ticker-offset', '-' + group.getBoundingClientRect().width + 'px');
        content.classList.add('is-ready');
    }

    if (!isClosed) render();
    var resizeTimer;
    window.addEventListener('resize', function() {
        window.clearTimeout(resizeTimer);
        resizeTimer = window.setTimeout(function() {
            if (!document.documentElement.classList.contains('ticker-dismissed')) render();
        }, 150);
    });
}

// ========== БУРГЕР МЕНЮ ==========
function initBurgerMenu() {
    var burgerBtn = document.getElementById('burgerBtn');
    var menuLinks = document.getElementById('menuLinks');
    
    if (burgerBtn && menuLinks) {
        function setOpen(open) {
            menuLinks.classList.toggle('active', open);
            burgerBtn.setAttribute('aria-expanded', String(open));
            burgerBtn.setAttribute('aria-label', open ? 'Закрыть меню' : 'Открыть меню');
            var icon = burgerBtn.querySelector('i');
            icon.classList.toggle('fa-bars', !open);
            icon.classList.toggle('fa-times', open);
        }
        burgerBtn.addEventListener('click', function() {
            setOpen(!menuLinks.classList.contains('active'));
        });
        
        document.querySelectorAll('.menu-links a').forEach(function(link) {
            link.addEventListener('click', function() {
                setOpen(false);
            });
        });
        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') setOpen(false);
        });
    }
}

function initHeaderNavigation() {
    var header = document.querySelector('.site-header');
    if (!header) return;
    function updateActiveLink() {
        var current = '';
        var mobileCurrent = '';
        if (header.dataset.resourceId === '1') {
            if (location.hash === '#news') current = 'news';
            else if (location.hash === '#missing-map') current = 'map';
            else current = 'home';
            mobileCurrent = current === 'news' ? 'news' : 'home';
        } else if (header.dataset.resourceId === '342' || location.pathname.startsWith('/novosti/')) {
            current = 'news';
            mobileCurrent = 'news';
        } else if (header.dataset.resourceId === '119') {
            current = new URLSearchParams(location.search).get('category') === 'found' ? 'found' : 'feed';
            mobileCurrent = 'feed';
        } else if (header.dataset.resourceId === '3' && new URLSearchParams(location.search).get('tab') === 'publish') {
            mobileCurrent = 'publish';
        }
        header.querySelectorAll('[data-header-link]').forEach(function(link) {
            var active = link.dataset.headerLink === current;
            link.classList.toggle('is-active', active);
            if (active) link.setAttribute('aria-current', 'page');
            else link.removeAttribute('aria-current');
        });
        document.querySelectorAll('[data-mobile-link]').forEach(function(link) {
            var active = link.dataset.mobileLink === mobileCurrent;
            link.classList.toggle('is-active', active);
            if (active) link.setAttribute('aria-current', 'page');
            else link.removeAttribute('aria-current');
        });
    }
    updateActiveLink();
    window.addEventListener('hashchange', updateActiveLink);
    window.addEventListener('popstate', updateActiveLink);
}

function initHeaderScroll() {
    var header = document.querySelector('.site-header');
    if (!header) return;
    var menu = document.getElementById('menuLinks');
    var previousY = window.scrollY;
    var scheduled = false;

    function updateHeader() {
        var currentY = window.scrollY;
        var difference = currentY - previousY;
        if (currentY <= 24 || (menu && menu.classList.contains('active'))) {
            header.classList.remove('is-hidden');
        } else if (Math.abs(difference) >= 6) {
            header.classList.toggle('is-hidden', difference > 0 && currentY > 40);
        }
        if (Math.abs(difference) >= 6 || currentY <= 24) previousY = currentY;
        scheduled = false;
    }

    window.addEventListener('scroll', function() {
        if (scheduled) return;
        scheduled = true;
        window.requestAnimationFrame(updateHeader);
    }, { passive: true });
}

// ========== SWIPER ==========
function initSwiper() {
    var recentSection = document.querySelector('.recent-missing');
    var recentSwiper = recentSection && recentSection.querySelector('.mySwiper');
    if (recentSwiper) {
        new Swiper(recentSwiper, {
            slidesPerView: 'auto',
            centeredSlides: false,
            spaceBetween: 24,
            navigation: { 
                nextEl: recentSection.querySelector('.swiper-button-next'),
                prevEl: recentSection.querySelector('.swiper-button-prev')
            },
            pagination: { 
                el: '.swiper-pagination', 
                clickable: true 
            },
            breakpoints: {
                320: { spaceBetween: 16, slidesPerView: 1.1 },
                480: { spaceBetween: 18, slidesPerView: 1.4 },
                640: { spaceBetween: 20, slidesPerView: 2 },
                900: { spaceBetween: 24, slidesPerView: 3 },
                1200: { spaceBetween: 24, slidesPerView: 3 }
            }
        });
    }
}

// ========== КАРТА ==========
function initHomeMap() {
    var container = document.getElementById('yandexMap');
    if (!container) return;
    var selectedType = 'all';
    var filters = document.querySelectorAll('#missing-map .filter-btn');
    filters.forEach(function (button) {
        button.addEventListener('click', function () {
            selectedType = button.dataset.type;
            filters.forEach(function (item) { item.classList.toggle('active', item === button); });
            buildMapByType(selectedType);
        });
    });

    window.loadMapOnView(container, async function () {
        var results = await Promise.all([
            window.loadYandexMaps(),
            fetch('/assets/handlers/map_points.php', { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (response) {
                    if (!response.ok) throw new Error('Map points request failed');
                    return response.json();
                })
        ]);
        var api = results[0];
        var data = results[1];
        if (!data.success || !Array.isArray(data.points)) throw new Error('Map points unavailable');
        mapPoints = data.points;
        container.textContent = '';
        mapInstance = new api.Map(container, {
            center: [55.751574, 37.573856],
            zoom: 10,
            controls: ['zoomControl']
        });
        buildMapByType(selectedType);
    });
}

function initDetailMap() {
    var container = document.getElementById('detailMap');
    if (!container || !container.dataset.latitude || !container.dataset.longitude) return;
    window.loadMapOnView(container, async function () {
        var api = await window.loadYandexMaps();
        var coords = [Number(container.dataset.latitude), Number(container.dataset.longitude)];
        var name = document.createElement('strong');
        name.textContent = container.dataset.person;
        container.textContent = '';
        var map = new api.Map(container, {
            center: coords,
            zoom: 14,
            controls: ['zoomControl']
        });
        var placemark = new api.Placemark(coords, {
            balloonContent: name.outerHTML + '<br>Место пропажи<br>Координаты: ' + coords.join(', '),
            iconContent: '📍'
        }, {
            preset: 'islands#redCircleIcon',
            balloonLayout: 'default#image',
            balloonPanelMaxMapArea: 0
        });
        map.geoObjects.add(placemark);
        placemark.balloon.open();
    });
}

function buildMapByType(filterType) {
    if (!mapInstance) return;
    if (currentClusterer) {
        mapInstance.geoObjects.remove(currentClusterer);
    }
    
    var filtered = mapPoints;
    if (filterType !== 'all') {
        filtered = mapPoints.filter(function(p) { return p.type === filterType; });
    }
    
    if (filtered.length === 0) {
        return;
    }
    
    var geoObjects = filtered.map(function(point) {
        var iconColor = '#FF6D00';
        if (point.type === 'children') iconColor = '#00B4D8';
        if (point.type === 'svo') iconColor = '#e74c3c';
        if (point.type === 'oper') iconColor = '#023E8A';
        if (point.type === 'adult') iconColor = '#FF6D00';
        
        return new ymaps.Placemark(point.coords, { 
            balloonContent: point.balloon 
        }, {
            preset: 'islands#circleIcon', 
            iconColor: iconColor
        });
    });
    
    currentClusterer = new ymaps.Clusterer({ 
        preset: 'islands#invertedVioletClusterIcons', 
        gridSize: 60 
    });
    currentClusterer.add(geoObjects);
    mapInstance.geoObjects.add(currentClusterer);
}

// ========== МОДАЛЬНОЕ ОКНО АВТОРИЗАЦИИ ==========
function initAuthModal() {
    window.showAjaxLogin = function() {
        var existingModal = document.getElementById('ajaxLoginModal');
        if (existingModal) {
            existingModal.remove();
        }
        
        var modal = document.createElement('div');
        modal.id = 'ajaxLoginModal';
        modal.className = 'al-modal';
        modal.innerHTML = 
            '<div class="al-container">' +
                '<span class="al-close" onclick="closeAjaxModal()">&times;</span>' +
                '<div class="al-tabs">' +
                    '<div class="al-tab active" data-tab="login">Вход</div>' +
                    '<div class="al-tab" data-tab="register">Регистрация</div>' +
                '</div>' +
                '<div id="ajaxLoginFormContainer"></div>' +
                '<div id="ajaxRegisterFormContainer" style="display:none;"></div>' +
            '</div>';
        
        document.body.appendChild(modal);
        modal.classList.add('active');
        
        loadLoginForm();
        
        modal.querySelectorAll('.al-tab').forEach(function(tab) {
            tab.addEventListener('click', function() {
                modal.querySelectorAll('.al-tab').forEach(function(t) {
                    t.classList.remove('active');
                });
                this.classList.add('active');
                var tabType = this.dataset.tab;
                if (tabType === 'login') {
                    document.getElementById('ajaxLoginFormContainer').style.display = 'block';
                    document.getElementById('ajaxRegisterFormContainer').style.display = 'none';
                    loadLoginForm();
                } else {
                    document.getElementById('ajaxLoginFormContainer').style.display = 'none';
                    document.getElementById('ajaxRegisterFormContainer').style.display = 'block';
                    loadRegisterForm();
                }
            });
        });
        
        modal.addEventListener('click', function(e) {
            if (e.target === modal) {
                closeAjaxModal();
            }
        });
    };
    
    window.closeAjaxModal = function() {
        var modal = document.getElementById('ajaxLoginModal');
        if (modal) {
            modal.remove();
        }
    };
    
    window.showForgotPassword = function() {
        showPasswordRecovery('');
    };
    
    function showPasswordRecovery(token) {
        if (!document.getElementById('ajaxLoginModal')) window.showAjaxLogin();
        var container = document.getElementById('ajaxLoginFormContainer');
        container.style.display = 'block';
        document.getElementById('ajaxRegisterFormContainer').style.display = 'none';
        var modal = document.getElementById('ajaxLoginModal');
        modal.querySelectorAll('.al-tab').forEach(function(tab) { tab.classList.toggle('active', tab.dataset.tab === 'login'); });
        var fields = token
            ? '<div class="al-form-group"><label for="recoveryPassword">Новый пароль</label><input id="recoveryPassword" type="password" name="password" autocomplete="new-password" minlength="8" required placeholder="Не менее 8 символов"></div><div class="al-form-group"><label for="recoveryConfirm">Повторите пароль</label><input id="recoveryConfirm" type="password" name="password_confirm" autocomplete="new-password" minlength="8" required></div>'
            : '<div class="al-form-group"><label for="recoveryEmail">Email при регистрации</label><input id="recoveryEmail" type="email" name="email" autocomplete="email" maxlength="254" required placeholder="mail@example.ru"></div>';
        container.innerHTML = '<form class="al-form" id="passwordRecoveryForm"><h3>' + (token ? 'Новый пароль' : 'Восстановление пароля') + '</h3><p class="al-recovery-description">' + (token ? 'Укажите новый пароль для входа.' : 'Отправим на вашу почту ссылку для смены пароля.') + '</p>' + fields + '<button class="al-btn" type="submit">' + (token ? 'Сохранить пароль' : 'Отправить ссылку') + '</button><p class="al-recovery-message" role="status" aria-live="polite"></p><div class="al-links"><button type="button" data-return-login>Вернуться ко входу</button>' + (token ? '<button type="button" data-new-link>Запросить новую ссылку</button>' : '') + '</div></form>';
        var form = container.querySelector('form');
        form.querySelector('[data-return-login]').onclick = loadLoginForm;
        if (token) form.querySelector('[data-new-link]').onclick = function() { showPasswordRecovery(''); };
        form.querySelector('input').focus();
        form.onsubmit = async function(event) {
            event.preventDefault();
            var button = form.querySelector('[type="submit"]'), message = form.querySelector('[role="status"]');
            var data = new FormData(form); data.set('action', token ? 'reset' : 'request');
            if (token) { data.set('token',token); if(data.get('password')!==data.get('password_confirm')) { message.textContent='Пароли не совпадают'; return; } }
            button.disabled=true; message.textContent='Отправляем…';
            try {
                var response=await fetch('/assets/handlers/password_reset.php',{method:'POST',headers:{'X-Requested-With':'XMLHttpRequest'},body:data});
                if (!response.ok) throw new Error('Не удалось выполнить запрос. Попробуйте позже.');
                var result=await response.json(); message.textContent=result.message;
                message.classList.toggle('is-success',!!result.success);
                if(result.success && token) { form.querySelectorAll('.al-form-group').forEach(function(group){group.hidden=true;}); button.hidden=true; token=''; }
            } catch(error) { message.textContent=error.message || 'Ошибка соединения'; }
            finally { button.disabled=false; }
        };
    }
    var resetMatch = /^#reset-password=([a-f0-9]{64})$/.exec(window.location.hash);
    if (resetMatch) {
        history.replaceState(null, '', window.location.pathname + window.location.search);
        showPasswordRecovery(resetMatch[1]);
    }

    window.ajaxLogout = function() {
        var logoutUrl = document.querySelector('meta[name="logout-url"]')?.content || 'index.php?id=2&action=logout';
        fetch(logoutUrl, {
            method: 'GET',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(function() { window.location.reload(); });
    };
    
    function loadLoginForm() {
        var container = document.getElementById('ajaxLoginFormContainer');
        if (!container) return;
        
        var loginUrl = document.querySelector('meta[name="login-url"]')?.content || 'index.php?id=2';
        
        container.innerHTML = 
            '<form id="ajaxLoginForm" class="al-form" method="post" action="' + loginUrl + '">' +
                '<input type="hidden" name="action" value="login" />' +
                '<div class="al-form-group">' +
                    '<label>Логин или Email</label>' +
                    '<input type="text" name="username" required placeholder="Введите логин или email" />' +
                '</div>' +
                '<div class="al-form-group">' +
                    '<label>Пароль</label>' +
                    '<input type="password" name="password" required placeholder="Введите пароль" />' +
                '</div>' +
                '<div class="al-form-group">' +
                    '<label class="al-checkbox">' +
                        '<input type="checkbox" name="rememberme" value="1" /> Запомнить меня' +
                    '</label>' +
                '</div>' +
                '<button type="submit" class="al-btn">Войти</button>' +
                '<div class="al-links">' +
                    '<a href="#" onclick="showForgotPassword(); return false;">Забыли пароль?</a>' +
                '</div>' +
                '<div id="loginMessage" class="al-error"></div>' +
            '</form>';
        
        var loginForm = document.getElementById('ajaxLoginForm');
        if (loginForm) {
            loginForm.addEventListener('submit', async function(e) {
                e.preventDefault();
                var formData = new FormData(this);
                
                try {
                    var response = await fetch(loginUrl, {
                        method: 'POST',
                        headers: { 'X-Requested-With': 'XMLHttpRequest' },
                        body: formData
                    });
                    var result = await response.json();
                    
                    if (result.success) {
                        sessionStorage.setItem('showObjectsTab', 'true');
                        window.location.reload();
                    } else {
                        document.getElementById('loginMessage').innerHTML = result.message || 'Ошибка входа';
                    }
                } catch (error) {
                    document.getElementById('loginMessage').innerHTML = 'Ошибка соединения';
                }
            });
        }
    }
    
    function loadRegisterForm() {
        var container = document.getElementById('ajaxRegisterFormContainer');
        if (!container) return;
        
        var loginUrl = document.querySelector('meta[name="login-url"]')?.content || 'index.php?id=2';
        
        container.innerHTML = 
            '<form id="ajaxRegisterForm" class="al-form" method="post" action="' + loginUrl + '">' +
                '<input type="hidden" name="action" value="register" />' +
                '<div class="al-form-group">' +
                    '<label>Имя и фамилия</label>' +
                    '<input type="text" name="fullname" required placeholder="Иванов Иван" />' +
                '</div>' +
                '<div class="al-form-group">' +
                    '<label>Email</label>' +
                    '<input type="email" name="email" required placeholder="ivan@example.com" />' +
                '</div>' +
                '<div class="al-form-group">' +
                    '<label>Телефон</label>' +
                    '<input type="tel" name="phone" placeholder="+7 (999) 123-45-67" />' +
                '</div>' +
                '<div class="al-form-group">' +
                    '<label>Пароль</label>' +
                    '<input type="password" name="password" required placeholder="Минимум 6 символов" />' +
                '</div>' +
                '<div class="al-form-group">' +
                    '<label>Подтверждение пароля</label>' +
                    '<input type="password" name="password_confirm" required placeholder="Повторите пароль" />' +
                '</div>' +
                '<button type="submit" class="al-btn">Зарегистрироваться</button>' +
                '<div id="registerMessage" class="al-error"></div>' +
            '</form>';
        
        var registerForm = document.getElementById('ajaxRegisterForm');
        if (registerForm) {
            registerForm.addEventListener('submit', async function(e) {
                e.preventDefault();
                var password = this.querySelector('[name="password"]').value;
                var confirm = this.querySelector('[name="password_confirm"]').value;
                
                if (password !== confirm) {
                    document.getElementById('registerMessage').innerHTML = 'Пароли не совпадают';
                    return;
                }
                
                if (password.length < 6) {
                    document.getElementById('registerMessage').innerHTML = 'Пароль должен быть не менее 6 символов';
                    return;
                }
                
                var formData = new FormData(this);
                
                try {
                    var response = await fetch(loginUrl, {
                        method: 'POST',
                        headers: { 'X-Requested-With': 'XMLHttpRequest' },
                        body: formData
                    });
                    var result = await response.json();
                    
                    if (result.success) {
                        document.getElementById('registerMessage').innerHTML = '<span class="al-success">Регистрация успешна! Теперь войдите.</span>';
                        setTimeout(function() {
                            document.querySelector('.al-tab[data-tab="login"]').click();
                            registerForm.reset();
                        }, 2000);
                    } else {
                        document.getElementById('registerMessage').innerHTML = result.message || 'Ошибка регистрации';
                    }
                } catch (error) {
                    document.getElementById('registerMessage').innerHTML = 'Ошибка соединения';
                }
            });
        }
    }
}

// ========== ЗАКРЫТИЕ МОДАЛЬНОГО ОКНА ПО ESCAPE ==========
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        var modal = document.getElementById('ajaxLoginModal');
        if (modal && modal.classList.contains('al-modal')) {
            var closeBtn = modal.querySelector('.al-close');
            if (closeBtn) closeBtn.click();
        }
    }
});

// Новости на главной загружаются отдельно от кэша страницы.
function initDetailGallery() {
    var gallery = document.querySelector('.detail-gallery');
    if (!gallery) return;

    var main = gallery.querySelector('.detail-gallery__main');
    var backdrop = gallery.querySelector('.detail-gallery__backdrop');
    var opener = gallery.querySelector('.detail-gallery__open');
    var thumbs = Array.prototype.slice.call(gallery.querySelectorAll('[data-detail-photo]'));
    var photos = thumbs.length
        ? thumbs.map(function(thumb) { return thumb.dataset.detailPhoto; })
        : [main.getAttribute('src')];
    var count = gallery.querySelector('.detail-gallery__count');
    var current = 0;

    var lightbox = document.createElement('dialog');
    lightbox.className = 'detail-lightbox';
    lightbox.setAttribute('aria-label', 'Просмотр фотографий');
    lightbox.innerHTML = '<div class="detail-lightbox__inner">' +
        '<button type="button" class="detail-lightbox__close" aria-label="Закрыть просмотр"><i class="fas fa-times" aria-hidden="true"></i></button>' +
        '<div class="detail-lightbox__image-wrap">' +
        '<img class="detail-lightbox__image" alt="">' +
        '<button type="button" class="detail-lightbox__arrow detail-lightbox__arrow--prev" aria-label="Предыдущее фото"><i class="fas fa-chevron-left" aria-hidden="true"></i></button>' +
        '<button type="button" class="detail-lightbox__arrow detail-lightbox__arrow--next" aria-label="Следующее фото"><i class="fas fa-chevron-right" aria-hidden="true"></i></button>' +
        '</div><span class="detail-lightbox__count" aria-live="polite"></span></div>';
    document.body.appendChild(lightbox);

    var enlarged = lightbox.querySelector('.detail-lightbox__image');
    var enlargedCount = lightbox.querySelector('.detail-lightbox__count');
    lightbox.querySelectorAll('.detail-lightbox__arrow').forEach(function(button) {
        button.hidden = photos.length < 2;
    });

    function show(index) {
        current = (index + photos.length) % photos.length;
        main.src = photos[current];
        if (backdrop) backdrop.src = photos[current];
        if (count) count.textContent = (current + 1) + ' / ' + photos.length;
        thumbs.forEach(function(thumb, position) {
            if (position === current) thumb.setAttribute('aria-current', 'true');
            else thumb.removeAttribute('aria-current');
        });
        if (lightbox.open) {
            enlarged.src = photos[current];
            enlarged.alt = main.alt + (photos.length > 1 ? ', фото ' + (current + 1) : '');
            enlargedCount.textContent = photos.length > 1 ? (current + 1) + ' / ' + photos.length : '';
        }
    }

    thumbs.forEach(function(thumb, index) {
        thumb.addEventListener('click', function() { show(index); });
    });
    var previous = gallery.querySelector('[data-detail-prev]');
    var next = gallery.querySelector('[data-detail-next]');
    if (previous) previous.addEventListener('click', function() { show(current - 1); });
    if (next) next.addEventListener('click', function() { show(current + 1); });

    opener.addEventListener('click', function() {
        lightbox.showModal();
        document.body.classList.add('detail-lightbox-open');
        show(current);
        lightbox.querySelector('.detail-lightbox__close').focus();
    });
    lightbox.querySelector('.detail-lightbox__close').addEventListener('click', function() { lightbox.close(); });
    lightbox.querySelector('.detail-lightbox__arrow--prev').addEventListener('click', function() { show(current - 1); });
    lightbox.querySelector('.detail-lightbox__arrow--next').addEventListener('click', function() { show(current + 1); });
    var imageWrap = lightbox.querySelector('.detail-lightbox__image-wrap');
    var ignoreWrapClick = false;
    lightbox.addEventListener('click', function(event) {
        if (event.target === lightbox || (!ignoreWrapClick && (event.target === imageWrap || event.target === enlarged))) lightbox.close();
    });
    lightbox.addEventListener('close', function() {
        document.body.classList.remove('detail-lightbox-open');
        enlarged.removeAttribute('src');
        opener.focus();
    });
    lightbox.addEventListener('keydown', function(event) {
        if (photos.length < 2) return;
        if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
            event.preventDefault();
            show(current + (event.key === 'ArrowRight' ? 1 : -1));
        }
    });
    var touchX = null;
    lightbox.addEventListener('touchstart', function(event) {
        touchX = event.changedTouches[0].clientX;
    }, { passive: true });
    lightbox.addEventListener('touchend', function(event) {
        if (touchX === null || photos.length < 2) return;
        var distance = event.changedTouches[0].clientX - touchX;
        if (Math.abs(distance) > 50) {
            ignoreWrapClick = true;
            show(current + (distance < 0 ? 1 : -1));
            setTimeout(function() { ignoreWrapClick = false; }, 350);
        }
        touchX = null;
    }, { passive: true });
}

// ========== ЗАПУСК ИНИЦИАЛИЗАЦИИ ==========
document.addEventListener('DOMContentLoaded', function() {
    initTicker();
    initDetailGallery();
    initBurgerMenu();
    initHeaderNavigation();
    initHeaderScroll();
    initSwiper();
    initAuthModal();
    initHomeMap();
    initDetailMap();
});



// Скрытие объявления
window.hideReport = async function(id) {
    if (!confirm('Скрыть объявление? Оно будет снято с публикации, но останется в вашем кабинете.')) return;
    try {
        const response = await fetch('/assets/handlers/user_change_status.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'id=' + id + '&action=hide'
        });
        const result = await response.json();
        alert(result.message);
        if (result.success) location.reload();
    } catch (e) {
        console.error(e);
        alert('Ошибка: ' + e.message);
    }
};

// Восстановление объявления
window.restoreReport = async function(id) {
    if (!confirm('Восстановить объявление? Оно снова будет опубликовано со статусом "В поиске".')) return;
    try {
        const response = await fetch('/assets/handlers/user_change_status.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'id=' + id + '&action=restore'
        });
        const result = await response.json();
        alert(result.message);
        if (result.success) location.reload();
    } catch (e) {
        console.error(e);
        alert('Ошибка: ' + e.message);
    }
};
