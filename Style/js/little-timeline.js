(function () {
    'use strict';
    let feedObserver;
    let loadController;
    let timelineCleanup = () => {};
    let refreshTimeline = () => {};
    let closingTimer;
    const boundDialogs = new WeakSet();
    let returnFocus = null;
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)');
    const getDialog = () => document.getElementById('love-detail');

    function openPhotos(post, index, trigger) {
        window.openLovePhotos(post.images.map(url => ({
            url, title: post.title, date: post.iso.slice(0, 10), description: post.excerpt,
        })), index, trigger);
    }

    function renderCarousel(dialog, record) {
        const viewer = dialog.querySelector('.love-detail__viewer');
        const strip = viewer.querySelector('.love-detail__strip');
        const dots = viewer.querySelector('.love-detail__dots');
        const previous = viewer.querySelector('.love-detail__prev');
        const next = viewer.querySelector('.love-detail__next');
        const position = viewer.querySelector('.love-detail__position');
        let index = 0;
        let swipe;
        let ignoreClick = false;

        function select(target) {
            index = Math.max(0, Math.min(target, record.images.length - 1));
            strip.style.setProperty('--slide-index', index);
            for (let i = 0; i < strip.children.length; i++) {
                strip.children[i].inert = i !== index;
                const dot = dots.children[i];
                if (i === index) dot.setAttribute('aria-current', 'true');
                else dot.removeAttribute('aria-current');
            }
            const active = dots.children[index];
            if (active && dots.scrollWidth > dots.clientWidth) {
                dots.scrollLeft = active.offsetLeft - (dots.clientWidth - active.offsetWidth) / 2;
            }
            previous.disabled = index === 0;
            next.disabled = index >= record.images.length - 1;
            position.textContent = record.images.length ? (index + 1) + ' / ' + record.images.length : '';
        }

        strip.replaceChildren();
        dots.replaceChildren();
        record.images.forEach((url, number) => {
            const slide = document.createElement('button');
            slide.type = 'button';
            slide.className = 'love-detail__slide';
            slide.setAttribute('aria-label', '放大第 ' + (number + 1) + ' 张配图');
            const image = document.createElement('img');
            image.alt = '';
            image.loading = number ? 'lazy' : 'eager';
            image.draggable = false;
            image.src = url;
            slide.append(image);
            slide.onclick = event => {
                if (!ignoreClick || event.detail === 0) openPhotos(record, number, slide);
                ignoreClick = false;
            };
            strip.append(slide);

            const dot = document.createElement('button');
            dot.type = 'button';
            dot.setAttribute('aria-label', '切换到第 ' + (number + 1) + ' 张配图');
            dot.onclick = () => select(number);
            dots.append(dot);
        });
        previous.hidden = next.hidden = dots.hidden = record.images.length < 2;
        previous.onclick = () => select(index - 1);
        next.onclick = () => select(index + 1);
        viewer.onkeydown = event => {
            if (record.images.length < 2 || !['ArrowLeft', 'ArrowRight'].includes(event.key)) return;
            event.preventDefault();
            const wasOnSlide = event.target === strip.children[index];
            select(index + (event.key === 'ArrowLeft' ? -1 : 1));
            if (wasOnSlide) strip.children[index].focus({preventScroll: true});
        };
        strip.onpointerdown = event => {
            ignoreClick = false;
            if (record.images.length > 1 && event.pointerType === 'touch' && event.isPrimary) {
                swipe = {id: event.pointerId, x: event.clientX, y: event.clientY};
            }
        };
        strip.onpointermove = event => {
            if (event.pointerId !== swipe?.id) return;
            const dx = event.clientX - swipe.x;
            if (Math.abs(dx) < 8 || Math.abs(dx) < Math.abs(event.clientY - swipe.y)) return;
            strip.classList.add('is-swiping');
            const atEnd = dx > 0 ? index === 0 : index === record.images.length - 1;
            strip.style.setProperty('--slide-drag', (atEnd ? dx * .22 : dx) + 'px');
        };
        function endSwipe() {
            swipe = null;
            strip.classList.remove('is-swiping');
            strip.style.removeProperty('--slide-drag');
        }
        strip.onpointercancel = endSwipe;
        strip.onpointerup = event => {
            if (event.pointerId !== swipe?.id) return;
            const dx = event.clientX - swipe.x;
            const dy = event.clientY - swipe.y;
            ignoreClick = strip.classList.contains('is-swiping');
            endSwipe();
            if (Math.abs(dx) > 45 && Math.abs(dx) > Math.abs(dy) * 1.5) {
                ignoreClick = true;
                select(index + (dx < 0 ? 1 : -1));
            }
        };
        select(0);
    }

    function openRecord(id) {
        const card = document.querySelector('.love-post[data-record="' + Number(id) + '"]');
        const dialog = getDialog();
        if (!card || !dialog) return;
        window.clearTimeout(closingTimer);
        dialog.classList.remove('is-closing', 'is-opening');
        const selected = JSON.parse(card.querySelector('.love-post__data').textContent);
        returnFocus = document.activeElement;
        dialog.querySelector('#love-detail-title').textContent = selected.title;
        dialog.querySelector('.love-detail__author').textContent = selected.author;
        dialog.querySelector('.love-detail__date').textContent = selected.date;
        dialog.querySelector('.love-detail__date').dateTime = selected.iso;
        dialog.querySelector('.love-detail__avatar').src = selected.avatar;
        dialog.querySelector('.love-detail__body').innerHTML = selected.body;
        dialog.classList.toggle('is-text-only', !selected.images.length);
        renderCarousel(dialog, selected);
        dialog.showModal();
        if (!reduced.matches) dialog.classList.add('is-opening');
        document.documentElement.classList.add('love-detail-open');
        dialog.querySelector('.love-detail__panel').scrollTop = 0;
        dialog.querySelector('.love-detail__content').scrollTop = 0;
        dialog.querySelector('[data-detail-close]').focus({ preventScroll: true });
    }

    function closeRecord(immediate = false) {
        const dialog = getDialog();
        if (!dialog || !dialog.open) return;
        if (immediate || reduced.matches) {
            window.clearTimeout(closingTimer);
            dialog.classList.remove('is-opening', 'is-closing');
            dialog.close(); return;
        }
        if (dialog.classList.contains('is-closing')) return;
        dialog.classList.remove('is-opening');
        dialog.classList.add('is-closing');
        closingTimer = window.setTimeout(() => { if (dialog.open) dialog.close(); }, 240);
    }

    function setupTimeline() {
        const feed = document.querySelector('.love-timeline');
        if (!feed) return;
        const header = document.querySelector('.header-wrap');
        const yearIndicator = document.querySelector('.timeline-year-indicator');
        if (header) header.classList.add('has-timeline-context');
        // History snapshots can contain the active state from another scroll position.
        feed.querySelectorAll('.is-active').forEach(item => item.classList.remove('is-active'));
        let frame = 0;
        let geometry = [];
        let years = [];
        let active = null;
        let lineTop = 0;
        let height = 1;
        function update() {
            frame = 0;
            const top = feed.getBoundingClientRect().top;
            const readingPoint = window.innerHeight * .55 - top;
            const progress = reduced.matches ? 1 : Math.max(0, Math.min(1, (readingPoint - lineTop) / height));
            feed.style.setProperty('--timeline-progress', String(progress));
            // Compensate for scaleY so the fade remains about 72 screen pixels.
            feed.style.setProperty('--timeline-tail-size', Math.min(height, 72 / Math.max(progress, .001)) + 'px');
            let currentYear = null;
            years.forEach((year, i) => {
                const next = years[i + 1];
                const isCurrent = readingPoint >= year.top && (!next || readingPoint < next.top);
                year.item.classList.toggle('is-current-year', isCurrent);
                if (isCurrent) currentYear = year;
            });
            if (yearIndicator && header) {
                const docked = currentYear && currentYear.label.getBoundingClientRect().bottom <= header.getBoundingClientRect().bottom + 12;
                const text = docked ? currentYear.item.dataset.year : '';
                if (yearIndicator.textContent !== text) yearIndicator.textContent = text;
                yearIndicator.setAttribute('aria-hidden', String(!docked));
            }
            const reached = geometry.filter(entry => entry.top <= readingPoint);
            const current = reached.length ? reached[reached.length - 1].item : null;
            if (current !== active) {
                if (active) active.classList.remove('is-active');
                active = current;
                if (active) active.classList.add('is-active');
            }
        }
        function schedule() { if (!frame) frame = requestAnimationFrame(update); }
        function measure() {
            const rect = feed.getBoundingClientRect();
            lineTop = parseFloat(getComputedStyle(feed, '::after').top) || 0;
            height = Math.max(1, rect.height - lineTop);
            geometry = Array.from(feed.querySelectorAll('.love-timeline__item'), item => {
                const marker = item.querySelector('.love-timeline__marker');
                // Marker centers stay anchored to their records, including when highlighted.
                return { item, top: item.getBoundingClientRect().top - rect.top + marker.offsetTop + marker.offsetHeight / 2 };
            });
            years = geometry.filter(entry => !entry.item.querySelector('.love-timeline__year').hidden).map(entry => ({
                ...entry, label: entry.item.querySelector('.love-timeline__year')
            }));
            schedule();
        }
        const resizeObserver = 'ResizeObserver' in window ? new ResizeObserver(measure) : null;
        if (resizeObserver) resizeObserver.observe(feed);
        window.addEventListener('scroll', schedule, { passive: true });
        window.addEventListener('resize', measure);
        refreshTimeline = measure;
        measure();
        timelineCleanup = () => {
            cancelAnimationFrame(frame);
            if (resizeObserver) resizeObserver.disconnect();
            window.removeEventListener('scroll', schedule);
            window.removeEventListener('resize', measure);
            years.forEach(year => year.item.classList.remove('is-current-year'));
            if (yearIndicator) { yearIndicator.textContent = ''; yearIndicator.setAttribute('aria-hidden', 'true'); }
            if (header) header.classList.remove('has-timeline-context');
            timelineCleanup = () => {}; refreshTimeline = () => {};
        };
    }

    function preparePosts() {
        let year = null;
        document.querySelectorAll('.love-timeline__item').forEach(item => {
            item.querySelector('.love-timeline__year').hidden = year === item.dataset.year;
            year = item.dataset.year;
        });
        refreshTimeline();
        const feed = document.querySelector('.love-timeline');
        if (feed) feed.dispatchEvent(new CustomEvent('motion:refresh', { bubbles: true }));
    }

    function placePost(feed, item) {
        const previous = document.getElementById(item.id);
        if (previous) previous.remove();
        const cursorOf = node => JSON.parse(node.querySelector('.love-post__data').textContent).cursor;
        const [date, id] = cursorOf(item);
        const followsItem = node => {
            const [otherDate, otherId] = cursorOf(node);
            return date > otherDate || (date === otherDate && id > otherId);
        };
        const next = feed.lastElementChild && followsItem(feed.lastElementChild)
            ? Array.from(feed.children).find(followsItem) : null;
        feed.insertBefore(item, next || null);
    }

    document.addEventListener('entry:changed', event => {
        const page = event.target.closest('.love-page');
        if (!page) return;
        const feed = page.querySelector('.love-timeline');
        const {id, row} = event.detail;
        if (row) placePost(feed, row);
        else document.getElementById('moment-' + id)?.remove();
        const empty = page.querySelector('.love-page__empty');
        const end = page.querySelector('.love-page__end');
        if (feed.children.length) {
            empty?.remove();
            if (!end && !page.dataset.autoOpen && !page.querySelector('.love-page__load')) {
                const label = document.createElement('p');
                label.className = 'love-page__end';
                label.textContent = '故事从这里开始';
                page.append(label);
            }
        } else if (!empty && !page.querySelector('.love-page__load')) {
            end?.remove();
            const label = document.createElement('p');
            label.className = 'love-page__empty';
            label.textContent = page.dataset.autoOpen ? '这条记录暂时找不到了。' : '故事从这里开始，期待我们的第一条记录。';
            feed.after(label);
        }
        preparePosts();
    });

    async function loadEarlier() {
        const button = document.querySelector('.love-page__load');
        const feed = document.querySelector('.love-timeline');
        const status = document.querySelector('.love-page__loading');
        if (!button || button.disabled || !feed) return;
        button.disabled = true; status.textContent = '正在翻开更早的回忆…';
        const controller = new AbortController(); loadController = controller;
        try {
            const url = new URL(feed.dataset.feedUrl, window.location.href);
            url.searchParams.set('cursor', button.dataset.cursor);
            const response = await fetch(url, { signal: controller.signal });
            const data = await response.json();
            if (!response.ok || typeof data.html !== 'string') throw new Error('加载失败');
            if (!feed.isConnected) return;
            const batch = document.createElement('template');
            batch.innerHTML = data.html;
            for (const item of Array.from(batch.content.children)) {
                if (!document.getElementById(item.id)) placePost(feed, item);
            }
            preparePosts(); status.textContent = '';
            if (data.hasMore) button.dataset.cursor = JSON.stringify(data.cursor);
            else {
                if (feedObserver) feedObserver.disconnect();
                const end = document.createElement('p'); end.className = 'love-page__end'; end.textContent = '故事从这里开始'; button.replaceWith(end);
            }
        } catch (error) {
            if (error.name !== 'AbortError' && status.isConnected) { status.textContent = '暂时无法加载，请点击按钮重试。'; if (feedObserver) feedObserver.disconnect(); }
        } finally { button.disabled = false; if (loadController === controller) loadController = null; }
    }

    function initialize() {
        if (feedObserver) feedObserver.disconnect();
        timelineCleanup();
        if (loadController) loadController.abort();
        document.documentElement.classList.remove('love-detail-open');
        const page = document.querySelector('.love-page');
        if (!page) return;
        preparePosts();
        setupTimeline();
        const dialog = getDialog();
        bindDialog(dialog);
        document.documentElement.classList.toggle('love-detail-open', dialog.open);
        const load = page.querySelector('.love-page__load');
        if (load && 'IntersectionObserver' in window) { feedObserver = new IntersectionObserver(entries => { if (entries.some(entry => entry.isIntersecting)) loadEarlier(); }, { rootMargin: '240px' }); feedObserver.observe(load); }
        if (page.dataset.autoOpen) openRecord(page.dataset.autoOpen);
    }

    function bindDialog(dialog) {
        // PJAX may initialize the same fragment again; bind dialog controls once.
        if (boundDialogs.has(dialog)) return;
        boundDialogs.add(dialog);
        dialog.addEventListener('close', () => {
            dialog.querySelectorAll('video').forEach(video => video.pause());
            if (dialog.open || dialog !== getDialog()) return;
            window.clearTimeout(closingTimer);
            dialog.classList.remove('is-opening', 'is-closing');
            document.documentElement.classList.remove('love-detail-open');
            if (returnFocus && returnFocus.isConnected) returnFocus.focus({ preventScroll: true });
        });
        dialog.addEventListener('cancel', event => { event.preventDefault(); closeRecord(); });
        dialog.addEventListener('animationend', event => {
            if (event.target !== dialog) return;
            if (event.animationName === 'love-detail-in') dialog.classList.remove('is-opening');
            if (event.animationName === 'love-detail-out') closeRecord(true);
        });
        dialog.addEventListener('click', event => { if (event.target === dialog) { const r = dialog.getBoundingClientRect(); if (event.clientX < r.left || event.clientX > r.right || event.clientY < r.top || event.clientY > r.bottom) closeRecord(); } });
        dialog.querySelector('[data-detail-close]').addEventListener('click', () => closeRecord());
    }

    document.addEventListener('click', event => {
        if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        const opener = event.target.closest('[data-open-record]');
        if (opener) {
            event.preventDefault();
            event.stopPropagation();
            if ('photoIndex' in opener.dataset) {
                const post = JSON.parse(opener.closest('.love-post').querySelector('.love-post__data').textContent);
                openPhotos(post, Number(opener.dataset.photoIndex), opener);
            } else openRecord(opener.dataset.openRecord);
            return;
        }
        const post = event.target.closest('.love-post');
        if (post && !event.target.closest('a,button,[data-list-menu]') && !window.getSelection().toString()) { openRecord(post.dataset.record); return; }
        if (event.target.closest('.love-page__load')) loadEarlier();
    }, true);
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize); else initialize();
    function onMotionChange() {
        refreshTimeline();
        if (reduced.matches && getDialog()?.classList.contains('is-closing')) closeRecord(true);
    }
    if (reduced.addEventListener) reduced.addEventListener('change', onMotionChange);
    else if (reduced.addListener) reduced.addListener(onMotionChange);
    if (window.jQuery) window.jQuery(document).on('pjax:end.littleTimeline', initialize).on('pjax:beforeReplace.littleTimeline', () => { closeRecord(true); timelineCleanup(); if (loadController) loadController.abort(); });
}());
