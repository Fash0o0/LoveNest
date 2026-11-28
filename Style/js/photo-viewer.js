(() => {
    'use strict';
    const dialog = document.createElement('dialog');
    dialog.id = 'photo-viewer';
    dialog.className = 'photo-viewer';
    dialog.setAttribute('aria-label', '照片查看器');
    const icon = path => `<svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="${path}"/></svg>`;
    dialog.innerHTML = `
        <div class="photo-viewer__stage">
            <div class="photo-viewer__frame"><img alt="" draggable="false"></div>
            <p class="photo-viewer__status" role="status"></p>
        </div>
        <button type="button" class="photo-viewer__control photo-viewer__close glass-control glass-media" data-glass aria-label="关闭照片">${icon('m6 6 12 12M18 6 6 18')}</button>
        <div class="photo-viewer__dock">
            <div class="photo-viewer__meta" aria-live="polite">
                <h2 data-photo-title></h2>
                <time></time>
                <p data-photo-description></p>
            </div>
            <div class="photo-viewer__toolbar glass-control glass-media" data-glass role="group" aria-label="照片工具栏">
                <button type="button" class="photo-viewer__control photo-viewer__prev" aria-label="上一张照片" title="上一张照片">${icon('m14 6-6 6 6 6')}</button>
                <span class="photo-viewer__count" aria-live="polite"></span>
                <button type="button" class="photo-viewer__control photo-viewer__next" aria-label="下一张照片" title="下一张照片">${icon('m10 6 6 6-6 6')}</button>
                <span class="photo-viewer__divider" aria-hidden="true"></span>
                <button type="button" class="photo-viewer__control" data-zoom-in aria-label="放大" title="放大">${icon('M15 15l5 5M8 10h6m-3-3v6m6-3a7 7 0 1 1-14 0 7 7 0 0 1 14 0Z')}</button>
                <span class="photo-viewer__zoom" aria-live="polite"></span>
                <button type="button" class="photo-viewer__control" data-zoom-out aria-label="缩小" title="缩小">${icon('M15 15l5 5M8 10h6m3 0a7 7 0 1 1-14 0 7 7 0 0 1 14 0Z')}</button>
                <button type="button" class="photo-viewer__control" data-zoom-reset aria-label="恢复初始大小" title="恢复初始大小">${icon('M4 9V6a2 2 0 0 1 2-2h3m6 0h3a2 2 0 0 1 2 2v3m0 6v3a2 2 0 0 1-2 2h-3m-6 0H6a2 2 0 0 1-2-2v-3m4-7h8v8H8z')}</button>
            </div>
        </div>`;
    document.body.append(dialog);
    const stage = dialog.querySelector('.photo-viewer__stage');
    const frame = stage.querySelector('.photo-viewer__frame');
    const image = frame.querySelector('img');
    const status = stage.querySelector('[role="status"]');
    const close = dialog.querySelector('.photo-viewer__close');
    const previous = dialog.querySelector('.photo-viewer__prev');
    const next = dialog.querySelector('.photo-viewer__next');
    const title = dialog.querySelector('[data-photo-title]');
    const date = dialog.querySelector('time');
    const description = dialog.querySelector('[data-photo-description]');
    const count = dialog.querySelector('.photo-viewer__count');
    const dock = dialog.querySelector('.photo-viewer__dock');
    const zoomLabel = dialog.querySelector('.photo-viewer__zoom');
    const zoomIn = dialog.querySelector('[data-zoom-in]');
    const zoomOut = dialog.querySelector('[data-zoom-out]');
    const zoomReset = dialog.querySelector('[data-zoom-reset]');
    const zoomLevels = [.5, .67, .8, 1, 1.25, 1.5, 2, 2.5, 3, 4];
    const initialZoom = zoomLevels.indexOf(1);
    let zoomIndex = initialZoom;
    let panX = 0;
    let panY = 0;
    let photos = [];
    let index = 0;
    let opener;
    let gesture;
    let suppressClick = false;
    let load = 0;

    function positionImage() {
        const zoom = zoomLevels[zoomIndex];
        const maxX = Math.max(0, (image.offsetWidth * zoom - frame.clientWidth) / 2);
        const maxY = Math.max(0, (image.offsetHeight * zoom - frame.clientHeight) / 2);
        panX = Math.max(-maxX, Math.min(maxX, panX));
        panY = Math.max(-maxY, Math.min(maxY, panY));
        image.style.transform = `translate(${panX}px, ${panY}px) scale(${zoom})`;
        image.classList.toggle('can-pan', maxX > 0 || maxY > 0);
        zoomLabel.textContent = Math.round(zoom * 100) + '%';
        const focused = document.activeElement;
        zoomIn.disabled = image.hidden || zoomIndex === zoomLevels.length - 1;
        zoomOut.disabled = image.hidden || zoomIndex === 0;
        zoomReset.disabled = image.hidden || zoomIndex === initialZoom;
        if ([zoomIn, zoomOut, zoomReset].includes(focused) && focused.disabled) {
            const available = [zoomIn, zoomOut, close].find(button => !button.disabled);
            available.focus({preventScroll: true});
        }
    }
    function resetZoom() {
        zoomIndex = initialZoom;
        panX = panY = 0;
        positionImage();
    }
    if (window.ResizeObserver) {
        const resize = new ResizeObserver(() => {
            dialog.style.setProperty('--photo-dock-height', dock.offsetHeight + 'px');
            if (dialog.open) positionImage();
        });
        resize.observe(dock);
        resize.observe(frame);
    }

    async function render() {
        const token = ++load;
        const photo = photos[index];
        title.textContent = photo.title || '照片';
        date.textContent = photo.date || '';
        date.hidden = !photo.date;
        date.dateTime = photo.date || '';
        description.textContent = photo.description || '';
        description.hidden = !photo.description;
        count.textContent = (index + 1) + ' / ' + photos.length;
        previous.disabled = next.disabled = photos.length < 2;
        image.hidden = true;
        resetZoom();
        image.alt = photo.alt || title.textContent;
        status.textContent = '照片加载中…';
        image.src = photo.url;
        try {
            await image.decode();
            if (token !== load) return;
            image.hidden = false;
            positionImage();
            status.textContent = '';
        } catch {
            if (token === load) status.textContent = '照片暂时无法加载';
        }
    }

    function step(offset) {
        if (photos.length < 2) return;
        index = (index + offset + photos.length) % photos.length;
        render();
    }

    window.openLovePhotos = (items, start, trigger) => {
        if (!items[start]) return;
        photos = items;
        index = start;
        opener = trigger;
        if (!dialog.open) dialog.showModal();
        document.documentElement.classList.add('photo-viewer-open');
        close.focus({preventScroll: true});
        render();
    };

    dialog.addEventListener('close', () => {
        if (dialog.open) return;
        ++load;
        image.removeAttribute('src');
        photos = [];
        gesture = null;
        image.classList.remove('is-panning');
        document.documentElement.classList.remove('photo-viewer-open');
        if (opener?.isConnected) opener.focus({preventScroll: true});
        opener = null;
    });
    close.addEventListener('click', () => dialog.close());
    previous.addEventListener('click', () => step(-1));
    next.addEventListener('click', () => step(1));
    zoomIn.addEventListener('click', () => { zoomIndex++; positionImage(); });
    zoomOut.addEventListener('click', () => { zoomIndex--; positionImage(); });
    zoomReset.addEventListener('click', resetZoom);
    dialog.addEventListener('click', event => {
        if (!suppressClick && (event.target === dialog || event.target === stage)) dialog.close();
        suppressClick = false;
    });
    dialog.addEventListener('keydown', event => {
        if (!['Escape', 'ArrowLeft', 'ArrowRight'].includes(event.key)) return;
        event.preventDefault();
        event.stopPropagation();
        if (event.key === 'Escape') dialog.close();
        else step(event.key === 'ArrowLeft' ? -1 : 1);
    });
    dialog.addEventListener('pointerdown', () => { suppressClick = false; });
    stage.addEventListener('pointerdown', event => {
        if (!event.isPrimary || event.button !== 0) return;
        const panning = event.target === image && image.classList.contains('can-pan');
        if (!panning && event.pointerType !== 'touch') return;
        gesture = {id: event.pointerId, x: event.clientX, y: event.clientY, panX, panY, panning};
        if (!panning) return;
        stage.setPointerCapture(event.pointerId);
        image.classList.add('is-panning');
    });
    stage.addEventListener('pointermove', event => {
        if (event.pointerId !== gesture?.id || !gesture.panning) return;
        panX = gesture.panX + event.clientX - gesture.x;
        panY = gesture.panY + event.clientY - gesture.y;
        positionImage();
    });
    const endGesture = () => { gesture = null; image.classList.remove('is-panning'); };
    stage.addEventListener('pointercancel', endGesture);
    stage.addEventListener('lostpointercapture', endGesture);
    stage.addEventListener('pointerup', event => {
        if (event.pointerId !== gesture?.id) return;
        const {x, y, panning} = gesture;
        endGesture();
        if (panning) { suppressClick = true; return; }
        const dx = event.clientX - x;
        const dy = event.clientY - y;
        if (Math.abs(dx) > 45 && Math.abs(dx) > Math.abs(dy) * 1.5) {
            suppressClick = true;
            step(dx < 0 ? 1 : -1);
        }
    });

    document.addEventListener('click', event => {
        const filter = event.target.closest('[data-album-year]');
        if (filter) {
            const album = filter.closest('.album');
            const year = filter.dataset.albumYear;
            album.querySelectorAll('[data-album-year]').forEach(button => button.setAttribute('aria-pressed', button === filter));
            album.querySelectorAll('[data-photo-year]').forEach(card => { card.hidden = !!year && card.dataset.photoYear !== year; });
        }
        const trigger = event.target.closest('[data-view-photo]');
        if (!trigger || event.defaultPrevented || event.button !== 0 ||
            event.ctrlKey || event.metaKey || event.altKey || event.shiftKey) return;
        event.preventDefault();
        const group = trigger.closest('.album__photos, .list-card');
        const links = group
            ? Array.from(group.querySelectorAll('[data-view-photo]')).filter(link => !link.closest('[hidden]'))
            : [trigger];
        const items = links.map(link => ({
            url: link.href,
            title: link.dataset.title,
            date: link.dataset.date,
            description: link.dataset.description,
            alt: link.querySelector('img')?.alt,
        }));
        window.openLovePhotos(items, links.indexOf(trigger), trigger);
    });
    if (window.jQuery) window.jQuery(document).on('pjax:beforeReplace.photoViewer', () => {
        if (dialog.open) dialog.close();
    });
})();
