/* Styled feed pickers keep the original form values and change events. */
(function () {
    'use strict';
    var form = document.getElementById('feedFilters');
    if (!form || typeof HTMLDialogElement === 'undefined') return;
    var region = document.getElementById('feedRegion');
    var date = document.getElementById('feedDate');
    var dialog = document.createElement('dialog');
    dialog.className = 'feed-picker';
    dialog.setAttribute('aria-labelledby', 'feedPickerTitle');
    dialog.innerHTML = '<div class="feed-picker__head"><h2 id="feedPickerTitle"></h2><button type="button" data-close aria-label="Закрыть"><svg aria-hidden="true" width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M5 5 15 15M15 5 5 15"/></svg></button></div><div class="feed-picker__body"></div>';
    document.body.appendChild(dialog);
    var body = dialog.querySelector('.feed-picker__body');
    var current, opener;
    function close() { dialog.close(); if (opener) opener.focus(); }
    dialog.querySelector('[data-close]').onclick = close;
    dialog.addEventListener('click', function(e) { if (e.target === dialog) { var r = dialog.getBoundingClientRect(); if (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom) close(); } });
    function makeTrigger(input, label) {
        var button = document.createElement('button');
        button.type = 'button'; button.className = 'feed-picker-trigger';
        button.setAttribute('aria-label', label); button.setAttribute('aria-haspopup', 'dialog');
        input.hidden = true;
        input.insertAdjacentElement('afterend', button);
        var originalLabel = form.querySelector('label[for="' + input.id + '"]');
        button.id = input.id + 'Trigger';
        if (originalLabel) originalLabel.htmlFor = button.id;
        button.onclick = function() {
            current = input; opener = button;
            dialog.querySelector('h2').textContent = label;
            body.replaceChildren();
            if (input === region) renderRegions(); else renderCalendar();
            dialog.showModal();
            var focus = body.querySelector('input, button'); if (focus) focus.focus();
        };
        return button;
    }
    var regionButton = makeTrigger(region, 'Регион или направление');
    var dateButton = makeTrigger(date, 'Дата пропажи');
    var filterCount = document.getElementById('feedFilterCount');
    function sync() {
        var selected = Array.from(region.selectedOptions).filter(function(option) { return option.value; });
        if (filterCount) {
            var active = Number(selected.length > 0) + Number(!!date.value);
            filterCount.hidden = !active;
            filterCount.textContent = active ? String(active) : '';
        }
        regionButton.textContent = selected.length > 1 ? 'Регионов: ' + selected.length : selected.length ? selected[0].textContent : 'Все регионы';
        dateButton.textContent = date.value ? date.value.split('-').reverse().join('.') : 'Выберите дату';
        regionButton.title = selected.length ? selected.map(function(option) { return option.textContent; }).join(', ') : 'Все регионы';
    }
    function choose(value) {
        current.value = value; sync(); current.dispatchEvent(new Event('change', {bubbles: true})); close();
    }
    function renderRegions() {
        var draft = new Set(Array.from(region.selectedOptions).map(function(option) { return option.value; }).filter(Boolean));
        var search = document.createElement('input'); search.type = 'search'; search.className = 'feed-picker__search';
        search.placeholder = 'Найти регион'; search.setAttribute('aria-label', 'Найти регион');
        var list = document.createElement('div'); list.className = 'feed-picker__regions';
        var actions = document.createElement('div'); actions.className = 'feed-picker__actions';
        var clear = document.createElement('button'); clear.type = 'button'; clear.textContent = 'Снять выбор';
        var apply = document.createElement('button'); apply.type = 'button'; apply.className = 'feed-picker__apply';
        function count() { apply.textContent = draft.size ? 'Применить (' + draft.size + ')' : 'Все регионы'; }
        clear.onclick = function() { draft.clear(); filter(); count(); };
        apply.onclick = function() {
            Array.from(region.options).forEach(function(option) { option.selected = !!option.value && draft.has(option.value); });
            sync(); region.dispatchEvent(new Event('change', {bubbles: true})); close();
        };
        actions.append(clear, apply); body.append(search, list, actions);
        function filter() {
            list.replaceChildren();
            Array.from(region.options).filter(function(option) { return option.value && !option.disabled && option.textContent.toLocaleLowerCase('ru').includes(search.value.trim().toLocaleLowerCase('ru')); }).forEach(function(option) {
                var label = document.createElement('label'); label.className = 'feed-picker__check';
                var checkbox = document.createElement('input'); checkbox.type = 'checkbox'; checkbox.checked = draft.has(option.value);
                var text = document.createElement('span'); text.textContent = option.textContent;
                checkbox.onchange = function() { if (checkbox.checked) draft.add(option.value); else draft.delete(option.value); count(); };
                label.append(checkbox, text); list.appendChild(label);
            });
            if (!list.children.length) { var empty = document.createElement('p'); empty.textContent = 'Регион не найден'; list.appendChild(empty); }
        }
        search.oninput = filter; filter(); count();
    }
    function renderCalendar() {
        var selected = date.value ? date.value.split('-').map(Number) : null;
        var now = new Date(), month = selected ? selected[1] - 1 : now.getMonth(), year = selected ? selected[0] : now.getFullYear();
        var months = ['Январь','Февраль','Март','Апрель','Май','Июнь','Июль','Август','Сентябрь','Октябрь','Ноябрь','Декабрь'];
        body.innerHTML = '<div class="feed-picker__calendar-nav"><button type="button" data-prev aria-label="Предыдущий месяц">‹</button><span data-month aria-live="polite"></span><input data-year type="number" min="1900" max="2100" aria-label="Год"><button type="button" data-next aria-label="Следующий месяц">›</button></div><div class="feed-picker__week" aria-hidden="true"><span>Пн</span><span>Вт</span><span>Ср</span><span>Чт</span><span>Пт</span><span>Сб</span><span>Вс</span></div><div class="feed-picker__days"></div><div class="feed-picker__actions"><button type="button" data-clear>Сбросить дату</button><button type="button" data-today>Сегодня</button></div>';
        var yearInput = body.querySelector('[data-year]');
        function iso(y,m,d) { return y + '-' + String(m + 1).padStart(2,'0') + '-' + String(d).padStart(2,'0'); }
        function draw() {
            body.querySelector('[data-month]').textContent = months[month]; yearInput.value = year;
            var grid = body.querySelector('.feed-picker__days'); grid.replaceChildren();
            var offset = (new Date(year,month,1).getDay() + 6) % 7;
            for (var i=0;i<offset;i++) grid.appendChild(document.createElement('span'));
            var days = new Date(year,month+1,0).getDate();
            for (var day=1;day<=days;day++) {
                var button = document.createElement('button'); button.type='button'; button.textContent=day;
                button.dataset.value=iso(year,month,day);
                button.setAttribute('aria-label', day + ' ' + months[month] + ' ' + year);
                button.setAttribute('aria-pressed', String(button.dataset.value === date.value));
                if (button.dataset.value === iso(now.getFullYear(),now.getMonth(),now.getDate())) button.classList.add('is-today');
                button.onclick=function() { choose(this.dataset.value); }; grid.appendChild(button);
            }
            body.querySelector('[data-prev]').disabled=year===1900 && month===0;
            body.querySelector('[data-next]').disabled=year===2100 && month===11;
        }
        function move(step) { var target=new Date(year,month+step,1); year=target.getFullYear(); month=target.getMonth(); draw(); }
        body.querySelector('[data-prev]').onclick=function() { move(-1); };
        body.querySelector('[data-next]').onclick=function() { move(1); };
        yearInput.onchange=function() { var value=Number(yearInput.value); if (Number.isInteger(value) && value>=1900 && value<=2100) year=value; draw(); };
        body.querySelector('[data-clear]').onclick=function() { choose(''); };
        body.querySelector('[data-today]').onclick=function() { choose(iso(now.getFullYear(),now.getMonth(),now.getDate())); };
        draw();
    }
    form.addEventListener('submit', function(e) { e.preventDefault(); });
    form.addEventListener('reset', function() { setTimeout(sync,0); });
    region.addEventListener('change',sync); date.addEventListener('change',sync);
    new MutationObserver(sync).observe(region,{childList:true,subtree:true});
    sync();
})();
