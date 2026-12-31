(function () {
    'use strict';

    function init(root, onError) {
        if (!root) return null;
        var input = root.querySelector('.rpe-input');
        var list = root.querySelector('.rpe-list');
        var drop = root.querySelector('.rpe-drop');
        var add = root.querySelector('.rpe-add');
        var count = root.querySelector('.rpe-count');
        var max = Number(root.dataset.max) || 12;
        var nextId = 0;
        var items = Array.prototype.slice.call(list.querySelectorAll('[data-photo-path]')).map(function (node) {
            return {
                key: 'existing-' + (++nextId),
                kind: 'existing',
                path: node.dataset.photoPath,
                url: node.dataset.photoUrl
            };
        });
        var originalPaths = items.map(function (item) { return item.path; });

        function error(message) {
            if (typeof onError === 'function') onError(message);
            else window.alert(message);
        }

        function syncFromDom() {
            var byKey = {};
            items.forEach(function (item) { byKey[item.key] = item; });
            items = Array.prototype.slice.call(list.children).map(function (card) {
                return byKey[card.dataset.key];
            }).filter(Boolean);
            render();
        }

        function bindDrag(card, handle) {
            var pointerId = null;
            var startY = 0;
            var startX = 0;
            var moved = false;

            function move(event) {
                if (event.pointerId !== pointerId) return;
                if (!moved && Math.max(Math.abs(event.clientY - startY), Math.abs(event.clientX - startX)) < 6) return;
                moved = true;
                card.classList.add('is-moving');
                event.preventDefault();
                var element = document.elementFromPoint(event.clientX, event.clientY);
                var target = element && element.closest('.rpe-card');
                if (!target || target === card || target.parentElement !== list) return;
                var rect = target.getBoundingClientRect();
                var currentRect = card.getBoundingClientRect();
                var sameRow = Math.abs(rect.top - currentRect.top) < rect.height / 2;
                var before = (sameRow ? event.clientX < rect.left + rect.width / 2 : event.clientY < rect.top + rect.height / 2)
                    ? target : target.nextElementSibling;
                if (before !== card && before !== card.nextElementSibling) list.insertBefore(card, before);
            }

            function end(event) {
                if (event.pointerId !== pointerId) return;
                document.removeEventListener('pointermove', move);
                document.removeEventListener('pointerup', end);
                document.removeEventListener('pointercancel', end);
                card.classList.remove('is-moving');
                pointerId = null;
                if (moved) syncFromDom();
            }

            handle.addEventListener('pointerdown', function (event) {
                if (event.pointerType === 'mouse' && event.button !== 0) return;
                pointerId = event.pointerId;
                startY = event.clientY;
                startX = event.clientX;
                moved = false;
                document.addEventListener('pointermove', move);
                document.addEventListener('pointerup', end);
                document.addEventListener('pointercancel', end);
            });
            handle.addEventListener('keydown', function (event) {
                if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight' &&
                    event.key !== 'ArrowUp' && event.key !== 'ArrowDown') return;
                var index = Array.prototype.indexOf.call(list.children, card);
                var next = index + (event.key === 'ArrowLeft' || event.key === 'ArrowUp' ? -1 : 1);
                if (next < 0 || next >= items.length) return;
                event.preventDefault();
                var movedItem = items.splice(index, 1)[0];
                items.splice(next, 0, movedItem);
                render();
                list.children[next].querySelector('.rpe-move').focus();
            });
        }

        function render() {
            list.textContent = '';
            count.textContent = items.length + ' из ' + max;
            items.forEach(function (item, index) {
                var card = document.createElement('div');
                card.className = 'rpe-card';
                card.dataset.key = item.key;

                var image = document.createElement('img');
                image.src = item.url;
                image.alt = 'Фото ' + (index + 1);
                image.loading = 'lazy';
                card.appendChild(image);

                var badge = document.createElement('span');
                badge.className = 'rpe-badge';
                badge.textContent = index === 0 ? 'Главное' : String(index + 1);
                card.appendChild(badge);

                var controls = document.createElement('div');
                controls.className = 'rpe-controls';
                var primary = document.createElement('button');
                primary.type = 'button';
                primary.className = 'rpe-primary';
                primary.textContent = 'Главное';
                primary.title = 'Сделать главным фото';
                primary.disabled = index === 0;
                primary.addEventListener('click', function () {
                    items.splice(index, 1);
                    items.unshift(item);
                    render();
                });
                controls.appendChild(primary);

                var move = document.createElement('button');
                move.type = 'button';
                move.className = 'rpe-move';
                move.innerHTML = '<i class="fas fa-arrows-alt" aria-hidden="true"></i>';
                move.setAttribute('aria-label', 'Переместить фото ' + (index + 1));
                move.title = 'Перетащите или используйте стрелки';
                controls.appendChild(move);

                var remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'rpe-remove';
                remove.textContent = '×';
                remove.setAttribute('aria-label', 'Удалить фото ' + (index + 1));
                remove.title = 'Убрать фото';
                remove.addEventListener('click', function () {
                    if (item.kind === 'new') URL.revokeObjectURL(item.url);
                    items.splice(index, 1);
                    render();
                });
                controls.appendChild(remove);
                card.appendChild(controls);
                list.appendChild(card);
                bindDrag(card, move);
            });
        }

        function addFiles(files) {
            var chosen = Array.prototype.slice.call(files || []);
            if (!chosen.length) return;
            if (items.length + chosen.length > max) {
                error('Можно добавить не более ' + max + ' фотографий.');
                return;
            }
            if (chosen.some(function (file) {
                return ['image/jpeg', 'image/png', 'image/webp', 'image/gif'].indexOf(file.type) === -1 ||
                    file.size <= 0 || file.size > 8 * 1024 * 1024;
            })) {
                error('Выберите JPG, PNG, WEBP или GIF размером до 8 МБ каждое.');
                return;
            }
            chosen.forEach(function (file) {
                items.push({
                    key: 'new-' + (++nextId),
                    kind: 'new',
                    file: file,
                    url: URL.createObjectURL(file)
                });
            });
            render();
        }

        input.addEventListener('change', function () {
            addFiles(this.files);
            this.value = '';
        });
        add.addEventListener('click', function (event) {
            event.stopPropagation();
            input.click();
        });
        drop.addEventListener('click', function () { input.click(); });
        drop.addEventListener('dragover', function (event) {
            event.preventDefault();
            drop.classList.add('is-over');
        });
        drop.addEventListener('dragleave', function () { drop.classList.remove('is-over'); });
        drop.addEventListener('drop', function (event) {
            event.preventDefault();
            drop.classList.remove('is-over');
            addFiles(event.dataTransfer.files);
        });

        root.classList.add('is-ready');
        render();

        return {
            appendTo: function (formData) {
                formData.delete('photos[]');
                formData.delete('photo_order[]');
                formData.delete('remove_photos[]');
                var newIndex = 0;
                items.forEach(function (item) {
                    if (item.kind === 'existing') {
                        formData.append('photo_order[]', 'existing:' + item.path);
                    } else {
                        formData.append('photos[]', item.file);
                        formData.append('photo_order[]', 'new:' + (newIndex++));
                    }
                });
                originalPaths.forEach(function (path) {
                    if (!items.some(function (item) { return item.kind === 'existing' && item.path === path; })) {
                        formData.append('remove_photos[]', path);
                    }
                });
            },
            count: function () { return items.length; }
        };
    }

    window.ReportPhotoEditor = { init: init };
})();

