/* The feed and news use the same disclosure above the mobile bottom bar. */
(function () {
    'use strict';
    var panel = document.querySelector('details.feed-filter-panel');
    if (!panel) return;
    var content = panel.querySelector('.feed-filters');
    var summary = panel.querySelector('summary');
    var mobileToggle = document.getElementById('feedToggleFilters');

    function revealFilters(event) {
        var inner = event.currentTarget === panel;
        if ((inner && !panel.open) || !panel.offsetWidth) return;
        var nav = document.querySelector('.mobile-bottom-nav');
        if (!nav || !nav.offsetHeight) return;
        var header = document.querySelector('.site-header');
        var bottom = nav.getBoundingClientRect().top;
        var top = header ? Math.max(0, header.getBoundingClientRect().bottom) : 0;
        // The inner controls already have their final height while the panel animates.
        var end = summary.getBoundingClientRect().bottom
            + (panel.open ? content.offsetHeight : 0) + parseFloat(getComputedStyle(panel).marginBottom);
        var start = (inner ? panel : panel.parentElement).getBoundingClientRect().top;
        var distance = Math.min(end - bottom + 12, start - top - 12);
        if (distance > 0) {
            window.scrollBy({ top: distance, behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth' });
        }
    }
    panel.addEventListener('toggle', revealFilters);
    if (mobileToggle) mobileToggle.addEventListener('click', revealFilters);
})();
