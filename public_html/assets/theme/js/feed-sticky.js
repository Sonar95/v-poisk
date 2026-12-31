/* Tall sidebars scroll with the page between their top and bottom edges. */
(function () {
    'use strict';
    var root = document.getElementById('feedPage');
    if (!root) return;
    var header = document.querySelector('.site-header');
    var panels = [
        { element: document.getElementById('feedSidebar'), minimumWidth: 781, previousTop: null },
        { element: root.querySelector('.feed-support'), minimumWidth: 1201, previousTop: null }
    ].filter(function (panel) { return panel.element; });
    var previousY = window.scrollY;
    var frame = 0;

    function update() {
        frame = 0;
        var y = window.scrollY;
        var delta = y - previousY;
        previousY = y;
        var tickerOffset = parseFloat(getComputedStyle(document.body).getPropertyValue('--ticker-stack-offset')) || 0;
        var upper = tickerOffset + 16;
        if (header && !header.classList.contains('is-hidden')) {
            upper += header.offsetHeight + 20;
        }
        var measurements = panels.map(function (panel) {
            var rect = panel.element.getBoundingClientRect();
            var enabled = window.innerWidth >= panel.minimumWidth && rect.height > 0;
            var lower = Math.min(upper, window.innerHeight - rect.height - 16);
            var desired = upper;
            if (enabled && lower < upper) {
                // Moving through the full panel exposes both search and bottom filters.
                var previousTop = panel.previousTop === null ? rect.top : panel.previousTop;
                desired = Math.max(lower, Math.min(upper, previousTop - delta));
            }
            return { panel: panel, enabled: enabled, top: desired };
        });
        measurements.forEach(function (item) {
            if (item.enabled) item.panel.element.style.top = item.top + 'px';
            else item.panel.element.style.removeProperty('top');
        });
        measurements.forEach(function (item) {
            item.panel.previousTop = item.enabled ? item.panel.element.getBoundingClientRect().top : null;
        });
    }
    function schedule() {
        if (!frame) frame = window.requestAnimationFrame(update);
    }
    window.addEventListener('scroll', schedule, { passive: true });
    window.addEventListener('resize', schedule);
    if (window.ResizeObserver) {
        var resizeObserver = new ResizeObserver(schedule);
        panels.forEach(function (panel) { resizeObserver.observe(panel.element); });
        if (header) resizeObserver.observe(header);
    }
    var stateObserver = new MutationObserver(schedule);
    if (header) stateObserver.observe(header, { attributes: true, attributeFilter: ['class'] });
    stateObserver.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
    update();
})();