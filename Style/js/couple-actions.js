(() => {
    'use strict';
    const origin = location.origin;
    async function request(url, body) {
        const response = await fetch(url, {
            method: body ? 'POST' : 'GET', body,
            headers: {Accept: 'application/json'}, credentials: 'same-origin', cache: 'no-store'
        });
        const result = await response.json();
        if (!response.ok) throw Object.assign(new Error(result.error || '操作失败，请重试。'), {result});
        return result;
    }

    // Keep the Markdown editor, photo uploads and their keyboard handlers inside the sheet.
    if (document.documentElement.hasAttribute('data-couple-editor') && parent !== window) {
        const content = document.getElementById('pjax-container');
        if (content && window.ResizeObserver) {
            new ResizeObserver(() => {
                parent.postMessage({type: 'couple:resize', height: Math.ceil(content.getBoundingClientRect().height)}, origin);
            }).observe(content);
        }
        window.saveCouplePanel = async (form, data) => {
            const result = await request(form.action, data);
            parent.postMessage({type: 'couple:saved', result}, origin);
        };
        document.addEventListener('click', event => {
            if (event.target.closest('[data-close-couple-panel]')) parent.postMessage({type: 'couple:close'}, origin);
        });
        document.addEventListener('keydown', event => {
            if (event.key === 'Escape' && !document.querySelector('.editormd-fullscreen,.editormd-dialog[style*="display: block"]')) {
                parent.postMessage({type: 'couple:close'}, origin);
            }
        });
        return;
    }

    let active;
    function element(tag, className, text) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text) node.textContent = text;
        return node;
    }

    function notice(root, message) {
        const output = root.querySelector('[data-entry-notice]');
        if (output) output.textContent = message;
    }

    function changed(root, result, message, focusSelector, statusForm = null) {
        const template = document.createElement('template');
        template.innerHTML = result.html || '';
        let row = template.content.firstElementChild;
        if (statusForm && row) {
            const item = statusForm.closest('[data-list-item]');
            if (!root.contains(item)) return;
            const updatedForm = row.querySelector('[data-entry-status]');
            const updatedButton = updatedForm.querySelector('button');
            const button = statusForm.querySelector('button');
            statusForm.elements.icon.value = updatedForm.elements.icon.value;
            button.setAttribute('aria-label', updatedButton.getAttribute('aria-label'));
            button.title = updatedButton.title;
            button.replaceChildren(...updatedButton.childNodes);
            item.dataset.status = row.dataset.status;
            row = item;
        }
        root.dispatchEvent(new CustomEvent('entry:changed', {
            bubbles: true, detail: {id: result.id, row}
        }));
        notice(root, message);
        const focus = row && !row.hidden && row.querySelector(focusSelector);
        const fallback = focusSelector.startsWith('[data-entry-status]')
            ? root.querySelector('[data-list-filter][aria-checked=true]')
            : root.querySelector('[data-editor], .love-page__back');
        (focus || fallback)?.focus({preventScroll:true});
    }

    function close() {
        if (!active || active.busy || active.frame?.contentDocument?.querySelector('form[aria-busy=true]')) return;
        active.dialog.close();
    }

    function sheet(trigger, title) {
        const root = trigger.closest('.love-page,[data-list-card]');
        const dialog = element('dialog', 'entry-sheet');
        if (root.matches('[data-list-card]')) dialog.classList.add('entry-sheet--checklist');
        const header = element('header', 'entry-sheet__header');
        const heading = element('h2', '', title);
        heading.id = 'entry-sheet-title';
        dialog.setAttribute('aria-labelledby', heading.id);
        const dismiss = element('button', 'entry-dismiss', '×');
        dismiss.type = 'button';
        dismiss.setAttribute('aria-label', '关闭');
        dismiss.onclick = close;
        header.append(heading, dismiss);
        const body = element('div', 'entry-sheet__body');
        dialog.append(header, body);
        root.append(dialog);
        const state = {root, trigger, dialog, body, busy: false};
        active = state;
        dialog.addEventListener('cancel', event => { event.preventDefault(); close(); });
        dialog.addEventListener('close', () => {
            dialog.remove();
            if (active === state) active = null;
        }, {once: true});
        dialog.showModal();
        return state;
    }

    function openEditor(trigger) {
        const url = new URL(trigger.dataset.editor, origin);
        const moment = url.searchParams.get('kind') === 'moment';
        const editing = url.searchParams.has('id');
        const title = moment ? (editing ? '编辑点滴' : '写点滴') : (editing ? '编辑事项' : '新增事项');
        const state = sheet(trigger, title);
        const frame = element('iframe', 'entry-sheet__editor');
        frame.title = title;
        const loading = element('p', 'entry-sheet__loading', '正在打开编辑器…');
        loading.setAttribute('role', 'status');
        frame.addEventListener('load', () => loading.remove(), {once:true});
        url.searchParams.set('panel', '1');
        frame.src = url.href;
        state.frame = frame;
        state.body.append(loading, frame);
    }

    window.addEventListener('message', event => {
        if (!active?.frame || event.origin !== origin || event.source !== active.frame.contentWindow) return;
        if (event.data?.type === 'couple:resize' && Number.isFinite(event.data.height)) {
            active.frame.style.setProperty('--editor-height', Math.max(100, event.data.height) + 'px');
            return;
        }
        if (event.data?.type === 'couple:close') return close();
        if (event.data?.type !== 'couple:saved') return;
        const {root, dialog} = active;
        dialog.close();
        if (root.dataset.autoOpen && Number(root.dataset.autoOpen) !== event.data.result.id) {
            notice(root, '已发布。');
            const link = element('a', '', '查看新点滴');
            link.href = '/page.php?id=' + event.data.result.id;
            root.querySelector('[data-entry-notice]').append(link);
            return;
        }
        changed(root, event.data.result, '已保存。', '[data-list-menu] > summary, [data-editor]');
    });

    function showImpact(state, preview) {
        const {body} = state;
        const name = element('strong', 'entry-sheet__record', preview.title);
        const explanation = state.root.matches('[data-list-card]')
            ? '确认后，双方的清单都会移除这条事项。' : '确认后，这条点滴将从时间轴移除。';
        body.replaceChildren(name, element('p', '', explanation));
        for (const [key, label] of [['delete','将从相册和服务器删除'], ['keep','其他记录仍在使用，将保留']]) {
            if (!preview.photos[key].length) continue;
            const list = element('ul');
            for (const path of preview.photos[key]) {
                const link = element('a', '', path);
                link.href = '/photo.php?path=' + encodeURIComponent(path);
                link.target = '_blank';
                link.rel = 'noopener';
                const li = element('li');
                li.append(link);
                list.append(li);
            }
            body.append(element('h3', '', label), list);
        }
        const error = element('p', 'entry-error', preview.error);
        error.setAttribute('role', 'alert');
        const actions = element('div', 'entry-actions');
        const cancel = element('button', 'entry-button', '取消');
        cancel.onclick = close;
        const confirm = element('button', 'entry-button entry-button--danger', '确认删除');
        if (state.root.matches('[data-list-card]')) {
            listIcon(cancel, 'close', '取消');
            listIcon(confirm, 'confirm', '确认删除');
        }
        actions.append(cancel, confirm);
        body.append(error, actions);
        cancel.focus();
        confirm.onclick = async () => {
            state.busy = confirm.disabled = true;
            try {
                const result = await request(state.trigger.dataset.delete, new URLSearchParams({
                    signature: preview.signature, csrf: preview.csrf
                }));
                state.dialog.close();
                changed(state.root, result, result.message, '[data-editor]');
            } catch (failure) {
                if (failure.result?.signature) showImpact(state, failure.result);
                else error.textContent = failure.message;
            } finally { state.busy = confirm.disabled = false; }
        };
    }

    function listIcon(button, icon, label) {
        const namespace = 'http://www.w3.org/2000/svg';
        const image = document.createElementNS(namespace, 'svg');
        const use = document.createElementNS(namespace, 'use');
        image.setAttribute('aria-hidden', 'true');
        use.setAttribute('href', '#list-icon-' + icon);
        image.append(use);
        button.replaceChildren(image);
        button.type = 'button';
        button.classList.add('list-icon-button');
        button.setAttribute('aria-label', label);
        button.title = label;
        return button;
    }

    document.addEventListener('keydown', event => {
        if (event.defaultPrevented || event.key !== 'Escape') return;
        const menu = document.querySelector('[data-list-menu][open]');
        if (!menu) return;
        menu.open = false;
        menu.querySelector('summary').focus({preventScroll:true});
        event.preventDefault();
    });

    document.addEventListener('click', async event => {
        const openMenu = document.querySelector('[data-list-menu][open]');
        if (openMenu && !openMenu.contains(event.target)) openMenu.open = false;
        const trigger = event.target.closest('button[data-editor],button[data-delete]');
        if (!trigger || active?.dialog.open) return;
        const menu = trigger.closest('[data-list-menu]');
        if (menu) {
            menu.open = false;
            menu.querySelector('summary').focus({preventScroll:true});
        }
        if (trigger.dataset.editor) return openEditor(trigger);
        const state = sheet(trigger, '确认删除');
        state.body.classList.add('entry-sheet__confirmation');
        state.body.textContent = '正在核对配图…';
        try {
            const preview = await request(trigger.dataset.delete);
            if (state.dialog.open) showImpact(state, preview);
        } catch (error) { state.body.textContent = error.message; }
    });

    document.addEventListener('submit', async event => {
        const form = event.target.closest('[data-entry-status]');
        if (!form) return;
        event.preventDefault();
        const button = form.querySelector('button');
        if (button.getAttribute('aria-disabled') === 'true') return;
        button.setAttribute('aria-disabled', 'true');
        const root = form.closest('[data-list-card]');
        try {
            const result = await request(form.getAttribute('action'), new FormData(form));
            if (root.isConnected) changed(root, result, '', '[data-entry-status] button', form);
        } catch (error) { notice(root, error.message); }
        finally { button.removeAttribute('aria-disabled'); }
    });
})();
