(() => {
    'use strict';
    const root = document.getElementById('media-library');
    if (!root) return;
    document.querySelector('.sidebar')?.classList.add('scrollbar-subtle');
    const albumId = root.dataset.album;
    const initial = JSON.parse(document.getElementById('media-state').textContent);
    const csrf = document.querySelector('#media-csrf input').value;
    let editAlbumId = null;
    let albumEditRequest = 0;
    const managedAlbums = new Set();
    let current = null;
    let bulkMode = false;
    let createWithSelection = false;
    const bulkSelection = new Set();
    let dirty = false;
    let uploading = false;
    let files = [];
    let detailRequest = 0;
    const detail = document.getElementById('item-dialog');
    const status = document.getElementById('item-status');
    const uploadDialog = document.getElementById('upload-dialog');
    const uploadForm = document.getElementById('upload-form');
    const fileInput = document.getElementById('upload-files');
    const uploadStatus = document.getElementById('upload-status');
    const progress = document.getElementById('upload-progress');
    const drop = document.getElementById('upload-drop');
    const text = (tag, value, className = '') => {
        const node = document.createElement(tag);
        node.textContent = value;
        node.className = className;
        return node;
    };
    async function request(url, data = null, signal = undefined) {
        const options = {credentials: 'same-origin', headers: {Accept: 'application/json'}, signal};
        if (data) { data.set('_token', csrf); options.method = 'POST'; options.body = data; }
        const response = await fetch(url, options);
        if (response.redirected || !response.headers.get('content-type')?.includes('application/json')) throw new Error('Your session has expired. Reload and sign in again.');
        const result = await response.json();
        if (!response.ok) throw new Error(result?.message || `Operation failed (${response.status}).`);
        return result.data;
    }
    const post = (url, fields = {}) => {
        const data = new FormData();
        Object.entries(fields).forEach(([key, value]) => data.append(key, value));
        return request(url, data);
    };
    document.addEventListener('click', event => {
        const opener = event.target.closest('[data-open]');
        if (opener) {
            if (opener.dataset.open === 'create-album-dialog') {
                createWithSelection = false;
                document.getElementById('create-album-title').textContent = 'Create album';
            }
            document.getElementById(opener.dataset.open)?.showModal();
        }
        const closer = event.target.closest('[data-close]');
        if (closer && !(uploading && closer.closest('dialog') === uploadDialog)) closer.closest('dialog').close();
        const item = event.target.closest('[data-item]');
        if (item) { if (bulkMode) toggleBulk(item.dataset.item); else openItem(item.dataset.item); }
    });
    document.querySelectorAll('dialog').forEach(dialog => dialog.addEventListener('close', () => {
        dialog.querySelectorAll('audio, video').forEach(player => player.pause());
        if (dialog === detail) { detailRequest++; document.getElementById('item-preview').replaceChildren(); }
        if (dirty) location.reload();
    }));
    uploadDialog.addEventListener('cancel', event => { if (uploading) event.preventDefault(); });
    function preview(item) {
        let node;
        if (item.kind === 'image') { node = document.createElement('img'); node.alt = item.name; }
        else if (item.kind === 'video' || item.kind === 'audio') { node = document.createElement(item.kind); node.controls = true; node.preload = 'metadata'; }
        else if (['txt', 'csv'].includes(item.extension)) {
            node = text('pre', 'Loading document…', 'p-3 media-text-preview scrollbar-subtle');
            fetch(item.source, {credentials: 'same-origin'}).then(response => {
                if (!response.ok) throw new Error('Could not load document.');
                return response.text();
            }).then(content => { node.textContent = content; }).catch(error => { node.textContent = error.message; });
            return node;
        }
        else if (item.extension === 'pdf') { node = document.createElement('iframe'); node.title = item.name; }
        else return text('p', 'Preview is unavailable for this document. Use Download to open it.', 'text-muted p-3');
        node.src = item.source;
        return node;
    }
    async function openItem(id) {
        const ticket = ++detailRequest;
        current = null;
        document.getElementById('item-title').textContent = 'File details';
        document.getElementById('item-info').replaceChildren();
        document.getElementById('item-metadata').open = false;
        document.getElementById('item-summary').replaceChildren();
        document.getElementById('item-uploader').replaceChildren();
        document.getElementById('item-link').removeAttribute('href');
        document.getElementById('item-link').textContent = '';
        document.getElementById('item-copy-link').disabled = true;
        document.getElementById('item-copy-status').textContent = '';
        document.getElementById('item-preview').replaceChildren();
        document.getElementById('item-edit-form').hidden = true;
        status.textContent = 'Loading…';
        detail.showModal();
        try {
            const item = await request(`/dashboard/media/${id}/details`);
            if (ticket !== detailRequest || !detail.open) return;
            current = item;
            status.textContent = '';
            document.getElementById('item-title').textContent = item.name;
            document.getElementById('item-name').value = item.name;
            document.getElementById('item-download').href = item.source;
            document.getElementById('item-preview').replaceChildren(preview(item));
            const summary = document.getElementById('item-summary');
            summary.append(text('dt', 'Name'), text('dd', item.name), text('dt', 'Upload date'), text('dd', item.upload_date ?? '—'));
            const link = document.getElementById('item-link');
            link.href = new URL(item.source, location.origin).href;
            link.textContent = link.href;
            link.title = link.href;
            document.getElementById('item-copy-link').disabled = false;
            renderUploader(item.uploader);
            const info = document.getElementById('item-info');
            const labels = {id: 'ID', storage_id: 'Storage ID', admin_id: 'Admin ID', name: 'Name', path: 'Path', size: 'Size (bytes)', last_modified: 'Last modified', owner_type: 'Storage owner type', owner_id: 'Storage owner ID', extension: 'Format'};
            Object.entries(labels).forEach(([key, label]) => info.append(text('dt', label), text('dd', item[key] ?? '—')));
            document.getElementById('item-album').value = '';
            document.getElementById('item-album-choice').textContent = 'Choose album';
        } catch (error) { if (ticket === detailRequest) status.textContent = error.message; }
    }
    function renderUploader(uploader) {
        const container = document.getElementById('item-uploader');
        if (!uploader) {
            container.append(text('span', 'Deleted administrator', 'text-small text-muted'));
            return;
        }
        const name = uploader.name || uploader.username || 'Administrator';
        if (uploader.profile_picture) {
            const url = new URL(uploader.profile_picture, location.origin);
            if (['http:', 'https:'].includes(url.protocol)) {
                const image = document.createElement('img');
                image.src = url.href;
                image.alt = '';
                image.width = image.height = 40;
                image.className = 'sidebar-user-picture';
                image.referrerPolicy = 'no-referrer';
                image.addEventListener('error', () => image.remove(), {once: true});
                container.append(image);
            }
        }
        const identity = document.createElement('div');
        identity.className = 'sidebar-user-details';
        identity.append(text('span', name, 'sidebar-user-name'), text('span', uploader.username, 'sidebar-caption'));
        container.append(identity);
    }
    document.getElementById('item-copy-link').addEventListener('click', async () => {
        if (!current) return;
        const value = document.getElementById('item-link').href;
        const feedback = document.getElementById('item-copy-status');
        try {
            if (navigator.clipboard?.writeText) await navigator.clipboard.writeText(value);
            else {
                // Clipboard API requires HTTPS; keep copying available on local HTTP installs.
                const input = document.createElement('textarea');
                input.value = value;
                input.className = 'visually-hidden';
                detail.append(input);
                input.select();
                const copied = document.execCommand('copy');
                input.remove();
                document.getElementById('item-copy-link').focus();
                if (!copied) throw new Error('Select the link to copy it.');
            }
            feedback.textContent = 'Link copied';
        } catch { feedback.textContent = 'Select the link to copy it.'; }
    });
    document.getElementById('item-edit').addEventListener('click', () => {
        if (!current) return;
        document.getElementById('item-edit-form').hidden = false;
        document.getElementById('item-name').focus();
    });
    function bindForm(id, action, after = () => location.reload()) {
        const form = document.getElementById(id);
        if (!form) return;
        form.addEventListener('submit', async event => {
            event.preventDefault();
            const button = form.querySelector('[type=submit]');
            const feedback = form.querySelector('[role=status]') || status;
            button.disabled = true;
            feedback.textContent = '';
            try { const result = await action(new FormData(form)); after(result); }
            catch (error) { feedback.textContent = error.message; }
            finally { button.disabled = false; }
        });
    }
    bindForm('item-edit-form', data => {
        if (!current) throw new Error('Choose a file first.');
        return request(`/dashboard/media/${current.id}/rename`, data);
    });
    bindForm('item-album-form', data => {
        if (!current) throw new Error('Choose a file first.');
        const target = data.get('album_id');
        if (!target) throw new Error('Choose an album first.');
        const payload = new FormData(); payload.append('items[]', current.id);
        if (albumId) payload.append('destination_album_id', target);
        return request(albumId ? `/dashboard/album/${albumId}/items/move` : `/dashboard/album/${target}/items`, payload);
    });
    function confirmAction(title, message, label) {
        const dialog = document.getElementById('confirm-dialog');
        document.getElementById('confirm-title').textContent = title;
        document.getElementById('confirm-message').textContent = message;
        document.getElementById('confirm-label').textContent = label;
        dialog.returnValue = '';
        return new Promise(resolve => {
            dialog.addEventListener('close', () => resolve(dialog.returnValue === 'confirmed'), {once: true});
            document.getElementById('confirm-accept').onclick = () => dialog.close('confirmed');
            dialog.showModal();
            document.getElementById('confirm-cancel').focus();
        });
    }
    document.getElementById('item-delete').addEventListener('click', async event => {
        const button = event.currentTarget;
        if (!current || !(await confirmAction('Delete file', `Delete “${current.name}” permanently from the library and every album?`, 'Delete file'))) return;
        button.disabled = true;
        try { await post(`/dashboard/media/${current.id}/delete`); location.reload(); }
        catch (error) { status.textContent = error.message; document.getElementById('item-delete').disabled = false; }
    });
    document.getElementById('item-remove')?.addEventListener('click', async () => {
        if (!current) return;
        try { await post(`/dashboard/album/${albumId}/items/${current.id}/remove`); location.reload(); }
        catch (error) { status.textContent = error.message; }
    });
    bindForm('create-album-form', data => {
        if (createWithSelection) {
            if (!bulkSelection.size) throw new Error('Select files first.');
            bulkSelection.forEach(id => data.append('items[]', id));
        }
        return request(createWithSelection ? '/dashboard/album/create-with-items' : '/dashboard/album/create', data);
    }, result => { location.href = `/dashboard/album/${result.id}`; });
    bindForm('album-edit-form', data => {
        if (!editAlbumId) throw new Error('Choose an album first.');
        return request(`/dashboard/album/${editAlbumId}/rename`, data);
    }, () => {
        document.querySelector('#album-edit-form [role=status]').textContent = 'Album saved.';
        if (String(editAlbumId) === albumId) root.querySelector('h1').textContent = document.getElementById('album-edit-name').value;
        if (root.dataset.mode === 'albums') pageList.reset();
        managerList.reset();
    });
    bindForm('add-items-form', () => {
        if (!selectedItems.size) throw new Error('Select at least one file.');
        const data = new FormData();
        selectedItems.forEach(id => data.append('items[]', id));
        return request(`/dashboard/album/${albumId}/items`, data);
    });
    async function deleteManagedAlbums(ids, button, feedback) {
        if (!ids.length || !(await confirmAction(ids.length === 1 ? 'Delete album' : 'Delete albums', `Delete ${ids.length === 1 ? 'this album' : `${ids.length} albums`}? Their files will stay in the media library.`, 'Delete'))) return;
        button.disabled = true;
        try {
            const data = new FormData(); ids.forEach(id => data.append('albums[]', id));
            await request('/dashboard/album/bulk/delete', data);
            if (ids.map(String).includes(albumId)) { location.href = '/dashboard/album'; return; }
            managedAlbums.clear();
            exploreAlbums();
            if (root.dataset.mode === 'albums') pageList.reset();
        } catch (error) { feedback.textContent = error.message; }
        finally { button.disabled = false; }
    }
    document.getElementById('album-delete').addEventListener('click', event => {
        if (editAlbumId) deleteManagedAlbums([editAlbumId], event.currentTarget, document.querySelector('#album-edit-form [role=status]'));
    });
    let queueLimit = 24;
    function queue(incoming) {
        const unique = new Map(files.map(file => [`${file.name}/${file.size}/${file.lastModified}`, file]));
        [...incoming].forEach(file => unique.set(`${file.name}/${file.size}/${file.lastModified}`, file));
        files = [...unique.values()];
        const list = document.getElementById('upload-queue'); list.replaceChildren();
        files.slice(0, queueLimit).forEach(file => {
            const li = document.createElement('li');
            li.append(text('span', `${file.name} (${Math.ceil(file.size / 1024)} KB)`));
            const remove = text('button', 'Remove', 'btn btn-ghost btn-sm'); remove.type = 'button';
            remove.disabled = uploading;
            remove.addEventListener('click', () => { files = files.filter(candidate => candidate !== file); queue([]); });
            li.append(remove); list.append(li);
        });
        document.getElementById('queue-more').hidden = files.length <= queueLimit;
    }
    const queueMore = document.getElementById('queue-more');
    queueMore.addEventListener('click', () => { queueLimit += 24; queue([]); });
    if ('IntersectionObserver' in window) new IntersectionObserver(entries => {
        if (!uploading && entries.some(entry => entry.isIntersecting) && !queueMore.hidden) queueMore.click();
    }, {root: document.getElementById('upload-queue-panel'), rootMargin: '100px'}).observe(queueMore);
    drop.addEventListener('click', () => { if (!uploading) fileInput.click(); });
    fileInput.addEventListener('change', () => { queue(fileInput.files); fileInput.value = ''; });
    ['dragenter', 'dragover'].forEach(name => drop.addEventListener(name, event => { event.preventDefault(); if (!uploading) drop.classList.add('is-active'); }));
    ['dragleave', 'drop'].forEach(name => drop.addEventListener(name, event => { event.preventDefault(); drop.classList.remove('is-active'); }));
    drop.addEventListener('drop', event => { if (!uploading) queue(event.dataTransfer.files); });
    function uploadBusy(value) {
        uploading = value;
        uploadForm.querySelectorAll('button, input, select').forEach(control => { control.disabled = value; });
    }
    uploadForm.addEventListener('submit', async event => {
        event.preventDefault();
        if (uploading) return;
        if (!files.length) { uploadStatus.textContent = 'Add at least one file.'; return; }
        const data = new FormData(uploadForm); data.delete('files[]'); data.set('_token', csrf);
        uploadBusy(true);
        progress.hidden = false; progress.value = 0;
        const prepared = [];
        const preparationErrors = [];
        const notices = [];
        const names = new Set();
        // Process sequentially to keep decoded image/canvas memory bounded.
        for (const [index, original] of files.entries()) {
            uploadStatus.textContent = `Preparing ${index + 1} of ${files.length}…`;
            try {
                const result = await window.MediaLibraryImages.prepare(original, initial.upload);
                let file = result.file;
                let name = file.name;
                let suffix = 1;
                while (names.has(name)) name = file.name.replace(/(\.[^.]*)?$/, `-${suffix++}$1`);
                names.add(name);
                if (name !== file.name) file = new File([file], name, {type: file.type, lastModified: file.lastModified});
                prepared.push({original, file});
                if (result.notice) notices.push(`${original.name}: ${result.notice}`);
                data.append('files[]', file, file.name);
            } catch (error) { preparationErrors.push({original, message: `${original.name}: ${error.message}`}); }
        }
        if (!prepared.length) {
            uploadStatus.textContent = preparationErrors.map(error => error.message).join(' ');
            uploadBusy(false); return;
        }
        uploadStatus.textContent = 'Uploading…';
        const xhr = new XMLHttpRequest();
        xhr.open('POST', '/dashboard/media/upload'); xhr.setRequestHeader('Accept', 'application/json');
        xhr.upload.addEventListener('progress', event => { if (event.lengthComputable) progress.value = event.loaded / event.total * 100; });
        xhr.addEventListener('load', () => {
            try {
                const response = JSON.parse(xhr.responseText);
                if (xhr.status < 200 || xhr.status >= 300) throw new Error(response?.message || `Upload failed (${xhr.status}).`);
                const result = response.data;
                dirty ||= result.items.length > 0;
                const errors = result.errors || [];
                const failed = new Set(preparationErrors.map(error => error.original));
                prepared.forEach(entry => { if (errors.some(error => error.name === entry.file.name)) failed.add(entry.original); });
                files = files.filter(file => failed.has(file)); queue([]);
                uploadStatus.textContent = `${result.items.length} file(s) uploaded. ` + [...preparationErrors.map(error => error.message), ...errors.map(error => `${error.name}: ${error.message}`), ...notices].join(' ');
                progress.value = 100;
            } catch (error) { uploadStatus.textContent = 'Upload could not be completed. ' + error.message; }
        });
        xhr.addEventListener('error', () => { uploadStatus.textContent = 'Connection lost. Check the library before retrying.'; });
        xhr.addEventListener('loadend', () => uploadBusy(false));
        xhr.send(data);
    });
    // Dashboard's widget packer relies on fixed column spans. Media instead fits
    // complete rows using intrinsic aspect ratios, so every row closes without holes.
    const grid = document.getElementById('media-grid');
    let layoutFrame = null;
    function scheduleLayout() {
        if (!grid || layoutFrame !== null) return;
        layoutFrame = requestAnimationFrame(layoutMedia);
    }
    function layoutMedia() {
        layoutFrame = null;
        const tiles = [...grid.children].filter(tile => !tile.hidden);
        const width = grid.clientWidth;
        if (!width) return;
        const gap = parseFloat(getComputedStyle(grid).columnGap) || 0;
        const target = Math.min(230, Math.max(150, width / 4));
        const ratios = tiles.map(tile => {
            const image = tile.querySelector('img');
            const video = tile.querySelector('video');
            const ratio = image?.naturalWidth && image.naturalHeight ? image.naturalWidth / image.naturalHeight
                : video?.videoWidth && video.videoHeight ? video.videoWidth / video.videoHeight : 1.2;
            return Math.min(2.4, Math.max(0.6, ratio));
        });
        grid.classList.add('is-fitted');
        let start = 0;
        while (start < tiles.length) {
            const remaining = tiles.length - start;
            let count = Math.min(2, remaining);
            let best = Infinity;
            for (let candidate = Math.min(2, remaining); candidate <= Math.min(5, remaining); candidate++) {
                if (remaining - candidate === 1) continue;
                const sum = ratios.slice(start, start + candidate).reduce((a, b) => a + b, 0);
                const height = (width - gap * (candidate - 1)) / sum;
                const score = Math.abs(height - target);
                if (score < best) { best = score; count = candidate; }
            }
            // Three remaining files always belong to one complete row.
            if (remaining === 3) count = 3;
            const rowRatios = ratios.slice(start, start + count);
            const sum = rowRatios.reduce((a, b) => a + b, 0);
            const available = width - gap * (count - 1);
            const height = Math.min(320, available / sum);
            let used = 0;
            rowRatios.forEach((ratio, index) => {
                const tile = tiles[start + index];
                const tileWidth = index === count - 1 ? available - used : Math.floor(available * ratio / sum * 100) / 100;
                // A subpixel allowance avoids flex wrapping from browser rounding.
                tile.style.width = `${Math.max(0, tileWidth - 0.02)}px`;
                tile.style.setProperty('--media-tile-height', `${height}px`);
                used += tileWidth;
            });
            start += count;
        }
    }
    if (grid) {
        let observedWidth = -1;
        if ('ResizeObserver' in window) new ResizeObserver(entries => {
            const width = entries[0].contentRect.width;
            if (width !== observedWidth) { observedWidth = width; scheduleLayout(); }
        }).observe(grid);
        else window.addEventListener('resize', scheduleLayout);
        grid.addEventListener('load', scheduleLayout, true);
        grid.addEventListener('error', scheduleLayout, true);
        grid.addEventListener('loadedmetadata', scheduleLayout, true);
        scheduleLayout();
    }
    class InfiniteList {
        constructor({container, button, endpoint, params, render, feedback, scrollRoot = null, initialPage = null}) {
            Object.assign(this, {container, button, endpoint, params, render, feedback});
            this.offset = initialPage?.next_offset ?? 0;
            this.more = initialPage ? initialPage.has_more : true;
            this.ids = new Set([...container.children].map(node => node.dataset.id).filter(Boolean));
            this.started = Boolean(initialPage);
            this.generation = 0;
            button.hidden = !this.more;
            button.addEventListener('click', () => this.load());
            if ('IntersectionObserver' in window) {
                this.observer = new IntersectionObserver(entries => {
                    if (this.started && entries.some(entry => entry.isIntersecting)) this.load();
                }, {root: scrollRoot, rootMargin: '240px'});
                this.observer.observe(button);
            }
        }
        reset() {
            this.generation++;
            this.abort?.abort();
            this.loading = false; this.started = true; this.more = true; this.offset = 0;
            this.ids.clear(); this.container.replaceChildren();
            return this.load();
        }
        start() { if (!this.started) this.reset(); else this.check(); }
        async load() {
            if (this.loading || !this.more) return;
            const generation = this.generation;
            this.loading = true; this.button.hidden = false; this.button.disabled = true;
            this.button.textContent = 'Loading…';
            this.abort = new AbortController();
            try {
                const params = new URLSearchParams({...this.params(), offset: String(this.offset)});
                const page = await request(`${this.endpoint}?${params}`, null, this.abort.signal);
                if (generation !== this.generation) return;
                this.more = page.has_more; this.offset = page.next_offset;
                page.items.forEach(item => {
                    const id = String(item.id);
                    if (this.ids.has(id)) return;
                    this.ids.add(id);
                    this.container.append(this.render(item));
                });
                this.feedback.textContent = this.ids.size ? '' : (this.more ? 'Loading…' : 'No results.');
                this.feedback.classList.remove('text-danger');
                this.button.hidden = !this.more;
                if (this.container === grid) {
                    scheduleLayout();
                    document.getElementById('media-empty').hidden = this.ids.size > 0 || this.more;
                }
                if (this.container.id === 'album-grid') document.getElementById('albums-empty').hidden = this.ids.size > 0 || this.more;
                this.failed = false;
            } catch (error) {
                if (generation !== this.generation || error.name === 'AbortError') return;
                this.feedback.textContent = error.message;
                this.feedback.classList.add('text-danger');
                this.failed = true;
            } finally {
                if (generation === this.generation) {
                    this.loading = false; this.button.disabled = false;
                    this.button.textContent = this.failed ? 'Retry' : 'Load more';
                    if (!this.failed) this.check();
                }
            }
        }
        check() {
            if (!this.started || this.failed || !this.more || !this.button.getClientRects().length) return;
            const rect = this.button.getBoundingClientRect();
            const parent = this.button.closest('.media-picker-body');
            const bottom = parent ? parent.getBoundingClientRect().bottom : innerHeight;
            if (rect.top < bottom + 240 && rect.bottom > 0) requestAnimationFrame(() => this.load());
        }
    }
    const iconFor = kind => ({video: 'fa-film', audio: 'fa-music', document: 'fa-file-lines'})[kind] || 'fa-image';
    function thumbnail(item, className = '') {
        const preview = document.createElement('div'); preview.className = `media-thumbnail bg-light ${className}`;
        if (item.kind === 'image') {
            const image = document.createElement('img'); image.src = item.source;
            image.alt = item.name; image.loading = 'lazy'; image.decoding = 'async';
            preview.append(image);
        } else preview.append(text('i', '', `fa-solid ${iconFor(item.kind)} h1 text-muted`));
        return preview;
    }
    function mediaTile(item) {
        const tile = document.createElement('article'); tile.className = 'media-tile'; tile.dataset.id = item.id;
        tile.dataset.kind = item.kind; tile.dataset.name = item.name;
        const button = document.createElement('button'); button.type = 'button'; button.className = 'media-tile-open text-body';
        button.dataset.item = item.id; button.setAttribute('aria-label', `Open ${item.name}`);
        const caption = document.createElement('div'); caption.className = 'media-tile-caption text-start';
        caption.append(text('span', item.name, 'd-block fw-semibold media-filename'), text('span', `${item.extension.toUpperCase()} · ${(item.size / 1024).toFixed(1)} KB`, 'text-small text-muted'));
        button.append(thumbnail(item), caption); tile.append(button); decorateSelection(tile); return tile;
    }
    function albumTile(album) {
        const link = document.createElement('a'); link.className = 'media-album text-body'; link.href = `/dashboard/album/${album.id}`;
        link.dataset.id = album.id; link.setAttribute('aria-label', `${album.name} (${album.count} files)`);
        const cover = document.createElement('div'); cover.className = 'media-album-cover';
        const count = text('span', '', 'badge media-album-count'); count.title = 'Files';
        count.append(text('i', '', 'fa-regular fa-file'), document.createTextNode(` ${album.count}`));
        const stack = document.createElement('div'); stack.className = 'media-album-stack'; stack.setAttribute('aria-hidden', 'true');
        [...album.previews].reverse().forEach(item => {
            const card = thumbnail(item, 'media-album-preview'); card.classList.remove('media-thumbnail', 'bg-light'); stack.append(card);
        });
        const name = text('div', album.name, 'media-album-title text-center fw-semibold');
        cover.append(count, stack, name); link.append(cover); return link;
    }
    function decorateSelection(tile) {
        const button = tile.querySelector('[data-item]');
        if (!button.querySelector('.media-select-indicator')) {
            const indicator = text('span', '', 'media-select-indicator');
            indicator.setAttribute('aria-hidden', 'true');
            indicator.append(text('i', '', 'fa-solid fa-check')); button.append(indicator);
        }
        const selected = bulkSelection.has(String(tile.dataset.id));
        tile.classList.toggle('is-selected', selected);
        if (bulkMode) {
            button.setAttribute('aria-pressed', String(selected));
            button.setAttribute('aria-label', `${selected ? 'Deselect' : 'Select'} ${tile.dataset.name}`);
        } else {
            button.removeAttribute('aria-pressed');
            button.setAttribute('aria-label', `Open ${tile.dataset.name}`);
        }
    }
    function updateBulk() {
        if (!grid) return;
        grid.classList.toggle('is-selecting', bulkMode);
        [...grid.children].forEach(decorateSelection);
        document.getElementById('bulk-toolbar').hidden = !bulkMode;
        document.getElementById('bulk-toggle').setAttribute('aria-pressed', String(bulkMode));
        document.getElementById('bulk-count').textContent = `${bulkSelection.size} selected`;
        ['bulk-add-album', 'bulk-create-album', 'bulk-remove-album', 'bulk-delete'].forEach(id => { const button = document.getElementById(id); if (button) button.disabled = !bulkSelection.size; });
    }
    function toggleBulk(id) {
        id = String(id);
        if (bulkSelection.has(id)) bulkSelection.delete(id);
        else {
            if (bulkSelection.size >= 500) { document.getElementById('page-status').textContent = 'Select up to 500 files at a time.'; return; }
            bulkSelection.add(id);
        }
        updateBulk();
    }
    document.getElementById('bulk-toggle')?.addEventListener('click', () => {
        bulkMode = !bulkMode;
        if (!bulkMode) bulkSelection.clear();
        updateBulk();
    });
    document.getElementById('bulk-clear')?.addEventListener('click', () => { bulkSelection.clear(); updateBulk(); });
    document.getElementById('bulk-select-loaded')?.addEventListener('click', () => {
        [...grid.children].forEach(tile => { if (bulkSelection.size < 500) bulkSelection.add(String(tile.dataset.id)); });
        updateBulk();
    });
    document.getElementById('bulk-add-album')?.addEventListener('click', () => document.getElementById('bulk-album-dialog').showModal());
    document.getElementById('bulk-create-album')?.addEventListener('click', () => {
        createWithSelection = true;
        document.getElementById('create-album-title').textContent = `Create album with ${bulkSelection.size} files`;
        document.getElementById('create-album-dialog').showModal();
    });
    bindForm('bulk-album-form', data => {
        const destination = data.get('album_id');
        if (!destination || !bulkSelection.size) throw new Error('Choose an album and select files.');
        data.delete('album_id');
        bulkSelection.forEach(id => data.append('items[]', id));
        if (albumId) data.append('destination_album_id', destination);
        return request(albumId ? `/dashboard/album/${albumId}/items/move` : `/dashboard/album/${destination}/items`, data);
    });
    document.getElementById('bulk-remove-album')?.addEventListener('click', async event => {
        if (!bulkSelection.size) return;
        const button = event.currentTarget;
        button.disabled = true;
        try {
            const data = new FormData(); bulkSelection.forEach(id => data.append('items[]', id));
            await request(`/dashboard/album/${albumId}/items/remove`, data);
            bulkSelection.clear(); updateBulk();
            await pageList.reset();
        } catch (error) { document.getElementById('page-status').textContent = error.message; }
        finally { button.disabled = !bulkSelection.size; }
    });
    document.getElementById('bulk-delete')?.addEventListener('click', async event => {
        const button = event.currentTarget;
        if (!bulkSelection.size || !(await confirmAction('Delete selected files', `Permanently delete ${bulkSelection.size} selected files from the library and every album?`, `Delete ${bulkSelection.size} files`))) return;

        button.disabled = true;
        const feedback = document.getElementById('page-status');
        try {
            const data = new FormData(); bulkSelection.forEach(id => data.append('items[]', id));
            const result = await request('/dashboard/media/bulk/delete', data);
            result.deleted.forEach(id => bulkSelection.delete(String(id)));
            updateBulk();
            await pageList.reset();
            feedback.textContent = `${result.deleted.length} deleted.` + (result.errors.length ? ` ${result.errors.length} could not be deleted; they remain selected.` : '');
        } catch (error) { feedback.textContent = error.message; }
        finally { button.disabled = !bulkSelection.size; }
    });
    updateBulk();
    const pageList = new InfiniteList({container: grid || document.getElementById('album-grid'), button: document.getElementById('page-more'),
        endpoint: grid ? '/dashboard/media/feed' : '/dashboard/album/feed', initialPage: initial.page,
        params: () => grid ? {album_id: albumId, q: document.getElementById('media-search').value, kind: document.getElementById('media-filter').value} : {},
        render: grid ? mediaTile : albumTile, feedback: document.getElementById('page-status')});
    function debounce(callback) { let timer; return () => { clearTimeout(timer); timer = setTimeout(callback, 250); }; }
    document.getElementById('media-search')?.addEventListener('input', debounce(() => pageList.reset()));
    document.getElementById('media-filter')?.addEventListener('change', () => pageList.reset());
    // Multiselect state is independent of the currently loaded/searchable page.
    const selectedItems = new Set();
    function pickerTile(item, pick, selected = false, checkbox = false) {
        const button = document.createElement('button'); button.type = 'button';
        button.className = 'media-picker-tile'; button.dataset.id = item.id;
        button.title = item.name; button.setAttribute('aria-label', item.name);
        if (checkbox) { button.setAttribute('role', 'checkbox'); button.setAttribute('aria-checked', String(selected)); }
        else button.setAttribute('aria-pressed', String(selected));
        button.append(thumbnail(item));
        const mark = text('i', '', 'fa-solid fa-check media-picker-mark'); mark.setAttribute('aria-hidden', 'true'); button.append(mark);
        if (item.kind !== 'image') button.append(text('span', item.name, 'text-small media-filename'));
        button.addEventListener('click', () => pick(item, button));
        return button;
    }
    function makePicker(id, prefix, params, render, endpoint = '/dashboard/media/feed') {
        const dialog = document.getElementById(id);
        if (!dialog) return null;
        const list = new InfiniteList({container: document.getElementById(`${prefix}-grid`), button: document.getElementById(`${prefix}-more`),
            endpoint, params, render, feedback: document.getElementById(`${prefix}-status`), scrollRoot: dialog.querySelector('.media-picker-body')});
        document.getElementById(`${prefix}-search`).addEventListener('input', debounce(() => list.reset()));
        return list;
    }
    const addList = makePicker('add-items-dialog', 'add-items', () => ({exclude_album_id: albumId, q: document.getElementById('add-items-search').value}),
        item => pickerTile(item, (chosen, button) => {
            const id = String(chosen.id);
            if (selectedItems.has(id)) selectedItems.delete(id);
            else { if (selectedItems.size >= 500) { document.getElementById('add-items-status').textContent = 'Select up to 500 files at a time.'; return; } selectedItems.add(id); }
            button.setAttribute('aria-checked', String(selectedItems.has(id)));
            document.getElementById('add-items-count').textContent = `${selectedItems.size} selected`;
        }, selectedItems.has(String(item.id)), true));
    const coverList = makePicker('cover-picker-dialog', 'cover', () => ({album_id: editAlbumId, kind: 'image', q: document.getElementById('cover-search').value}),
        item => pickerTile(item, chosen => {
            document.getElementById('album-cover-image').value = chosen.id;
            document.getElementById('cover-choice').textContent = chosen.name;
            document.getElementById('cover-picker-dialog').close();
            coverList.reset();
        }, document.getElementById('album-cover-image').value === String(item.id)));
    document.getElementById('cover-automatic')?.addEventListener('click', () => {
        document.getElementById('album-cover-image').value = '';
        document.getElementById('cover-choice').textContent = 'Automatic (latest file)';
        document.getElementById('cover-picker-dialog').close();
        coverList.reset();
    });
    const managerDialog = document.getElementById('album-manager-dialog');
    function updateManagedSelection() {
        document.getElementById('manage-count').textContent = managedAlbums.size ? `${managedAlbums.size} selected` : 'Select albums to manage';
        document.getElementById('manage-edit').hidden = managedAlbums.size !== 1;
        document.getElementById('manage-delete').hidden = !managedAlbums.size;
    }
    const managerList = makePicker('album-manager-dialog', 'manage', () => ({include_empty: '1', q: document.getElementById('manage-search').value}), album => {
        const button = document.createElement('button'); button.type = 'button'; button.className = 'media-picker-tile'; button.dataset.id = album.id;
        const id = String(album.id);
        button.setAttribute('role', 'checkbox'); button.setAttribute('aria-checked', String(managedAlbums.has(id))); button.setAttribute('aria-label', album.name);
        button.append(album.previews[0] ? thumbnail(album.previews[0]) : text('i', '', 'fa-regular fa-folder-open h1 text-muted'),
            text('span', album.name, 'd-block text-small media-filename'), text('i', '', 'fa-solid fa-check media-picker-mark'));
        button.addEventListener('click', () => {
            if (managedAlbums.has(id)) managedAlbums.delete(id);
            else {
                if (managedAlbums.size >= 500) { document.getElementById('manage-status').textContent = 'Select up to 500 albums at a time.'; return; }
                managedAlbums.add(id);
            }
            button.setAttribute('aria-checked', String(managedAlbums.has(id))); updateManagedSelection();
        });
        return button;
    }, '/dashboard/album/feed');
    function exploreAlbums() {
        albumEditRequest++; editAlbumId = null;
        document.getElementById('album-manager-explore').hidden = false;
        document.getElementById('album-edit-form').hidden = true;
        document.getElementById('album-manager-back').hidden = true;
        document.getElementById('album-manager-title').textContent = 'Manage albums';
        updateManagedSelection(); managerList.reset();
    }
    async function editManagedAlbum(id) {
        const generation = ++albumEditRequest;
        editAlbumId = null;
        document.getElementById('album-manager-explore').hidden = true;
        const form = document.getElementById('album-edit-form'); form.hidden = false; form.reset();
        document.getElementById('album-manager-back').hidden = false;
        document.getElementById('album-manager-title').textContent = 'Edit album';
        const feedback = form.querySelector('[role=status]'); feedback.textContent = 'Loading…';
        form.querySelector('[type=submit]').disabled = true; document.getElementById('album-delete').disabled = true; document.getElementById('cover-choice').disabled = true;
        try {
            const album = await request(`/dashboard/album/${id}/details`);
            if (generation !== albumEditRequest) return;
            editAlbumId = album.id;
            document.getElementById('album-edit-name').value = album.name;
            document.getElementById('album-cover-image').value = album.cover_image_id || '';
            document.getElementById('cover-choice').textContent = album.cover_image_id ? 'Change cover image' : 'Automatic (latest file)';
            feedback.textContent = '';
            form.querySelector('[type=submit]').disabled = false; document.getElementById('album-delete').disabled = false; document.getElementById('cover-choice').disabled = false;
        } catch (error) { if (generation === albumEditRequest) feedback.textContent = error.message; }
    }
    document.getElementById('manage-edit').addEventListener('click', () => { if (managedAlbums.size === 1) editManagedAlbum([...managedAlbums][0]); });
    document.getElementById('manage-delete').addEventListener('click', event => deleteManagedAlbums([...managedAlbums], event.currentTarget, document.getElementById('manage-status')));
    document.getElementById('album-manager-back').addEventListener('click', exploreAlbums);
    managerDialog.addEventListener('close', () => { albumEditRequest++; editAlbumId = null; });
    document.addEventListener('click', event => {
        if (event.target.closest('[data-manage-albums]')) { managerDialog.showModal(); exploreAlbums(); }
        const direct = event.target.closest('[data-manage-album]');
        if (direct) { managerDialog.showModal(); editManagedAlbum(direct.dataset.manageAlbum); }
    });
    let albumTarget = null;
    const albumList = makePicker('album-picker-dialog', 'album-picker', () => ({include_empty: '1', q: document.getElementById('album-picker-search').value}), album => {
        const button = document.createElement('button'); button.type = 'button'; button.className = 'media-picker-tile'; button.dataset.id = album.id;
        const image = album.previews[0];
        if (albumId && ['item-album', 'bulk-album'].includes(albumTarget) && Number(albumId) === album.id) button.disabled = true;
        button.append(image ? thumbnail(image) : text('i', '', 'fa-regular fa-folder-open h1 text-muted'), text('span', album.name, 'd-block text-small media-filename'));
        button.addEventListener('click', () => {
            document.getElementById(albumTarget).value = album.id;
            document.getElementById(`${albumTarget}-choice`).textContent = album.name;
            document.getElementById('album-picker-dialog').close();
        });
        return button;
    }, '/dashboard/album/feed');
    document.addEventListener('click', event => {
        const target = event.target.closest('[data-album-target]');
        if (target) {
            albumTarget = target.dataset.albumTarget;
            document.getElementById('album-picker-none').hidden = albumTarget !== 'upload-album';
            document.getElementById('album-picker-dialog').showModal(); albumList.reset();
        }
        const opener = event.target.closest('[data-open]');
        if (opener?.dataset.open === 'add-items-dialog') addList.start();
        if (opener?.dataset.open === 'cover-picker-dialog') coverList.reset();
    });
    document.getElementById('album-picker-none').addEventListener('click', () => {
        document.getElementById('upload-album').value = '';
        document.getElementById('upload-album-choice').textContent = 'No album';
        document.getElementById('album-picker-dialog').close();
    });
    pageList.check();
})();
