(function () {
    'use strict';

    var refreshIdle;
    var refreshSelection;

    function setupSelection(nav, links) {
        const selection = links.querySelector('.site-nav__selection');
        const items = Array.from(links.querySelectorAll('.site-nav__item'));
        let gesture;
        let suppressClickUntil = 0;

        function position() {
            const active = links.querySelector('.is-active');
            if (!active || gesture?.dragging) return;
            selection.style.setProperty('--nav-pill-x', active.offsetLeft + 'px');
            selection.style.width = active.offsetWidth + 'px';
            links.classList.add('has-selection');
        }
        function finish(event, navigate) {
            if (event.pointerId !== gesture?.id) return;
            const {dragging, target} = gesture;
            gesture = null;
            links.classList.remove('is-dragging');
            links.querySelector('.is-drag-target')?.classList.remove('is-drag-target');
            position();
            if (dragging) {
                suppressClickUntil = performance.now() + 350;
                if (navigate && target && !target.classList.contains('is-active')) target.click();
            }
            refreshIdle?.();
        }
        links.addEventListener('pointerdown', event => {
            const active = event.target.closest('.is-active');
            if (!active || !event.isPrimary || event.button !== 0 ||
                event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            gesture = {id: event.pointerId, start: event.clientX, active};
        });
        links.addEventListener('pointermove', event => {
            if (event.pointerId !== gesture?.id) return;
            if (!event.buttons) {
                finish(event, false);
                return;
            }
            const delta = event.clientX - gesture.start;
            if (!gesture.dragging && Math.abs(delta) < 7) return;
            if (!gesture.dragging) {
                gesture.dragging = true;
                links.classList.add('is-dragging');
                links.setPointerCapture(event.pointerId);
            }
            const width = gesture.active.offsetWidth;
            const x = Math.max(0, Math.min(links.clientWidth - width, gesture.active.offsetLeft + delta));
            selection.style.setProperty('--nav-pill-x', x + 'px');
            const center = x + width / 2;
            const target = items.find(item => center >= item.offsetLeft && center < item.offsetLeft + item.offsetWidth);
            if (target !== gesture.target) {
                gesture.target?.classList.remove('is-drag-target');
                target?.classList.add('is-drag-target');
                gesture.target = target;
            }
        });
        links.addEventListener('pointerup', event => finish(event, true));
        links.addEventListener('pointercancel', event => finish(event, false));
        links.addEventListener('lostpointercapture', event => finish(event, false));
        nav.addEventListener('click', event => {
            if (event.isTrusted && event.detail && performance.now() < suppressClickUntil) {
                event.preventDefault();
                event.stopImmediatePropagation();
                suppressClickUntil = 0;
            }
        }, true);
        if (window.ResizeObserver) new ResizeObserver(position).observe(links);
        refreshSelection = position;
    }

    function setupCollapse() {
        var nav = document.querySelector('.site-nav');
        if (!nav || nav.classList.contains('is-enhanced')) return;
        var toggle = nav.querySelector('.site-nav__toggle');
        var links = nav.querySelector('.site-nav__links');
        if (!toggle || !links) return;
        var idleTimer, hoverTimer;
        var hovered = false;
        var keyboard = false;
        var lastY = Math.max(0, window.scrollY);
        var downward = 0;

        function protectedInteraction() {
            return hovered || links.classList.contains('is-dragging') || (keyboard && nav.contains(document.activeElement));
        }
        function collapse() {
            window.clearTimeout(idleTimer);
            if (protectedInteraction()) return;
            if (nav.contains(document.activeElement)) document.activeElement.blur();
            nav.classList.add('is-collapsed');
            links.inert = true;
            links.setAttribute('aria-hidden', 'true');
            toggle.setAttribute('aria-expanded', 'false');
            toggle.setAttribute('tabindex', '0');
        }
        function schedule(delay) {
            window.clearTimeout(idleTimer);
            if (!protectedInteraction()) idleTimer = window.setTimeout(collapse, delay);
        }
        function expand() {
            window.clearTimeout(hoverTimer);
            nav.classList.toggle('is-collapsed', false);
            links.inert = false;
            links.removeAttribute('aria-hidden');
            toggle.setAttribute('aria-expanded', 'true');
            toggle.setAttribute('tabindex', '-1');
            downward = 0;
            lastY = Math.max(0, window.scrollY);
            schedule(4000);
        }
        toggle.hidden = false;
        nav.classList.add('is-enhanced');
        setupSelection(nav, links);
        toggle.addEventListener('click', function (event) {
            keyboard = event.detail === 0;
            expand();
            if (keyboard) (links.querySelector('.is-active') || links.querySelector('a')).focus();
            else toggle.blur();
        });
        nav.addEventListener('pointerenter', function (event) {
            if (event.pointerType !== 'mouse') return;
            hovered = true;
            window.clearTimeout(idleTimer);
            hoverTimer = window.setTimeout(expand, 120);
        });
        nav.addEventListener('pointerleave', function (event) {
            if (event.pointerType !== 'mouse') return;
            hovered = false;
            window.clearTimeout(hoverTimer);
            schedule(1000);
        });
        document.addEventListener('keydown', function () { keyboard = true; });
        document.addEventListener('pointerdown', function () { keyboard = false; schedule(4000); }, true);
        nav.addEventListener('focusin', function () {
            if (keyboard) window.clearTimeout(idleTimer);
        });
        nav.addEventListener('focusout', function () {
            window.setTimeout(function () { schedule(1000); }, 0);
        });
        nav.addEventListener('keydown', function (event) {
            if (event.key !== 'Escape' || nav.classList.contains('is-collapsed')) return;
            event.preventDefault();
            if (nav.contains(document.activeElement)) document.activeElement.blur();
            hovered = false;
            collapse();
            toggle.focus();
        });
        window.addEventListener('scroll', function () {
            var y = Math.max(0, window.scrollY);
            var delta = y - lastY;
            lastY = y;
            downward = delta > 0 ? downward + delta : 0;
            if (downward >= 60) { collapse(); downward = 0; }
        }, { passive: true });
        refreshIdle = function () {
            downward = 0;
            lastY = Math.max(0, window.scrollY);
            schedule(3000);
        };
        refreshIdle();
    }

    function syncNavigation() {
        var page = window.location.pathname.split('/').pop() || 'index.php';
        if (page === 'page.php') page = 'little.php';
        document.documentElement.classList.toggle('is-home', page === 'index.php');
        document.documentElement.classList.toggle('is-weather', page === 'weather.php');

        document.querySelectorAll('.site-nav__item').forEach(function (link) {
            var active = link.getAttribute('href') === page;
            link.classList.toggle('is-active', active);
            if (active) {
                link.setAttribute('aria-current', 'page');
            } else {
                link.removeAttribute('aria-current');
            }
        });
        setupCollapse();
        if (refreshSelection) refreshSelection();
        if (refreshIdle) refreshIdle();
    }

    // The navigation lives outside the PJAX fragment, so it persists between pages.
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', syncNavigation);
    } else {
        syncNavigation();
    }
    window.addEventListener('popstate', syncNavigation);
    if (window.jQuery) {
        window.jQuery(document).on('pjax:end.siteNavigation', syncNavigation);
    }
}());
