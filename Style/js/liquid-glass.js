(() => {
    'use strict';
    // SVG backdrop filters are currently available in Chromium. Other engines use the CSS surface.
    if (!window.chrome || !window.ResizeObserver || !CSS.supports('backdrop-filter', 'url("#glass")')) return;
    const reducedTransparency = matchMedia('(prefers-reduced-transparency: reduce)');
    const namespace = 'http://www.w3.org/2000/svg';
    const svg = document.createElementNS(namespace, 'svg');
    svg.setAttribute('aria-hidden', 'true');
    svg.setAttribute('width', '0');
    svg.setAttribute('height', '0');
    svg.style.position = 'absolute';
    svg.innerHTML = '<defs></defs>';
    document.body.append(svg);
    const defs = svg.firstElementChild;
    const surfaces = new Map();
    const maps = new Map();
    let sequence = 0;

    function lensFor(width, height, radius) {
        const key = [width, height, radius].join(':');
        if (maps.has(key)) return maps.get(key);
        const canvas = document.createElement('canvas');
        canvas.width = width;
        canvas.height = height;
        const ctx = canvas.getContext('2d');
        if (!ctx) return null;
        const rim = Math.min(16, radius, height / 4);
        const scale = 2 * rim;
        const map = ctx.createImageData(width, height);
        for (let y = 0; y < height; y++) {
            for (let x = 0; x < width; x++) {
                const dx = x + .5 - Math.min(width - radius, Math.max(radius, x + .5));
                const dy = y + .5 - Math.min(height - radius, Math.max(radius, y + .5));
                const distance = Math.hypot(dx, dy);
                const depth = radius - distance;
                const slope = depth >= 0 && depth < rim ? (1 - depth / rim) ** 2 : 0;
                const incident = Math.asin(slope);
                const displacement = rim * Math.tan(incident - Math.asin(slope / 1.48));
                const factor = distance ? displacement / distance / scale * 255 : 0;
                const pixel = 4 * (y * width + x);
                map.data[pixel] = 128 + dx * factor;
                map.data[pixel + 1] = 128 + dy * factor;
                map.data[pixel + 2] = 128;
                map.data[pixel + 3] = 255;
            }
        }
        ctx.putImageData(map, 0, 0);
        const filter = document.createElementNS(namespace, 'filter');
        filter.id = 'liquid-glass-' + ++sequence;
        for (const [attribute, value] of Object.entries({
            x: '0', y: '0', width: '100%', height: '100%', 'color-interpolation-filters': 'sRGB',
        })) filter.setAttribute(attribute, value);
        filter.innerHTML = '<feImage result="rim" preserveAspectRatio="none"/><feDisplacementMap in="SourceGraphic" in2="rim" xChannelSelector="R" yChannelSelector="G"/>';
        filter.firstElementChild.setAttribute('href', canvas.toDataURL());
        filter.lastElementChild.setAttribute('scale', scale);
        defs.append(filter);
        const lens = {key, filter, users: 0};
        maps.set(key, lens);
        return lens;
    }

    function release(lens) {
        if (!lens || --lens.users) return;
        lens.filter.remove();
        maps.delete(lens.key);
    }

    function update(surface) {
        const previous = surfaces.get(surface);
        const width = surface.offsetWidth;
        const height = surface.offsetHeight;
        const style = getComputedStyle(surface);
        const radius = Math.min(parseFloat(style.borderTopLeftRadius) || 0, width / 2, height / 2);
        const lens = !reducedTransparency.matches && width && height && radius ? lensFor(width, height, radius) : null;
        if (previous === lens) return;
        release(previous);
        surfaces.set(surface, lens);
        if (lens) {
            lens.users++;
            surface.style.setProperty('--glass-filter', 'url("#' + lens.filter.id + '")');
        } else surface.style.removeProperty('--glass-filter');
    }

    const resize = new ResizeObserver(entries => entries.forEach(({target}) => update(target)));
    function connect(root) {
        const candidates = Array.from(root.querySelectorAll('[data-glass]'));
        if (root.matches?.('[data-glass]')) candidates.push(root);
        for (const surface of candidates) {
            if (surfaces.has(surface)) continue;
            surfaces.set(surface, null);
            resize.observe(surface);
        }
    }

    connect(document);
    new MutationObserver(records => {
        for (const record of records) {
            for (const node of record.addedNodes) if (node instanceof Element) connect(node);
        }
        for (const [surface, lens] of surfaces) {
            if (surface.isConnected) continue;
            resize.unobserve(surface);
            release(lens);
            surfaces.delete(surface);
        }
    }).observe(document.body, {childList: true, subtree: true});
    reducedTransparency.addEventListener('change', () => surfaces.forEach((_, surface) => update(surface)));
})();
