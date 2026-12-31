(function () {
    'use strict';
    var apiUrl = document.currentScript.dataset.apiUrl;
    var request;

    window.loadYandexMaps = function () {
        if (request) return request;
        var script;
        request = new Promise(function (resolve, reject) {
            var timeout = setTimeout(function () { reject(new Error('Map API timeout')); }, 15000);
            function complete() {
                if (!window.ymaps || typeof window.ymaps.ready !== 'function') {
                    clearTimeout(timeout);
                    reject(new Error('Map API unavailable'));
                    return;
                }
                window.ymaps.ready(function () {
                    clearTimeout(timeout);
                    resolve(window.ymaps);
                }, function () {
                    clearTimeout(timeout);
                    reject(new Error('Map API initialization failed'));
                });
            }
            if (window.ymaps) {
                complete();
                return;
            }
            script = document.createElement('script');
            script.async = true;
            script.src = apiUrl;
            script.onload = complete;
            script.onerror = function () {
                clearTimeout(timeout);
                reject(new Error('Map API request failed'));
            };
            document.head.appendChild(script);
        }).catch(function (error) {
            if (script) script.remove();
            request = null;
            throw error;
        });
        return request;
    };

    window.loadMapOnView = function (container, render) {
        if (!container) return;
        function start() {
            container.textContent = 'Загрузка карты…';
            Promise.resolve().then(function () {
                return render();
            }).catch(function () {
                container.textContent = 'Не удалось загрузить карту. ';
                var retry = document.createElement('button');
                retry.type = 'button';
                retry.textContent = 'Повторить';
                retry.addEventListener('click', start, { once: true });
                container.appendChild(retry);
            });
        }
        if (!('IntersectionObserver' in window)) {
            start();
            return;
        }
        var observer = new IntersectionObserver(function (entries) {
            if (!entries.some(function (entry) { return entry.isIntersecting; })) return;
            observer.disconnect();
            start();
        }, { rootMargin: '200px 0px' });
        observer.observe(container);
    };
})();