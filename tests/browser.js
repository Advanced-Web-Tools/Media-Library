/* Real-browser checks for asynchronous feeds, cross-search selection and image encoding. */
(async () => {
    const errors = [];
    const check = (condition, message) => { if (!condition) throw new Error(message); };
    const wait = ms => new Promise(resolve => setTimeout(resolve, ms));
    async function until(test, message) {
        for (let attempt = 0; attempt < 150; attempt++) { if (test()) return; await wait(100); }
        throw new Error(message);
    }
    const test = async (name, work) => { try { await work(); } catch (error) { errors.push(`${name}: ${error.message}`); } };
    window.addEventListener('error', event => errors.push(`Script: ${event.message}`));
    if (document.readyState !== 'complete') await new Promise(resolve => window.addEventListener('load', resolve, {once: true}));
    await test('Canvas preparation', async () => {
        const canvas = document.createElement('canvas'); canvas.width = 3000; canvas.height = 1000;
        const context = canvas.getContext('2d'); context.fillStyle = '#6c9f8a'; context.fillRect(0, 0, canvas.width, canvas.height);
        const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/png'));
        const original = new File([blob], 'original.png', {type: 'image/png'});
        const untouched = await MediaLibraryImages.prepare(original, {imageOptimization:false, removeMetadata:false});
        check(untouched.file === original, 'Disabled settings should preserve the original File.');
        const optimized = await MediaLibraryImages.prepare(original, {imageOptimization:true, removeMetadata:true});
        check(optimized.file.type === 'image/webp' && optimized.file.name === 'original.webp', 'Optimization should produce a correctly named WebP.');
        const bitmap = await createImageBitmap(optimized.file);
        check(bitmap.width === 2560 && bitmap.height === 853, 'Optimization should bound dimensions without stretching.'); bitmap.close();
        // A valid PNG ancillary text chunk with a valid CRC.
        const label = new TextEncoder().encode('Comment\0private GPS metadata');
        const chunk = new Uint8Array(label.length + 12);
        const view = new DataView(chunk.buffer); view.setUint32(0, label.length);
        chunk.set(new TextEncoder().encode('tEXt'), 4); chunk.set(label, 8);
        let crc = 0xffffffff;
        for (const byte of chunk.subarray(4, -4)) { crc ^= byte; for (let n = 0; n < 8; n++) crc = crc & 1 ? (crc >>> 1) ^ 0xedb88320 : crc >>> 1; }
        view.setUint32(chunk.length - 4, (crc ^ 0xffffffff) >>> 0);
        const bytes = new Uint8Array(await blob.arrayBuffer());
        const tagged = new File([bytes.slice(0, -12), chunk, bytes.slice(-12)], 'tagged.png', {type:'image/png'});
        const stripped = await MediaLibraryImages.prepare(tagged, {imageOptimization:false, removeMetadata:true});
        check(stripped.file.type === 'image/png', 'Metadata-only processing should keep PNG.');
        check(!new TextDecoder().decode(await stripped.file.arrayBuffer()).includes('private GPS metadata'), 'Original image metadata must be removed.');
        const gif = Uint8Array.from(atob('R0lGODlhAQABAIAAAAAAAP///ywAAAAAAQABAAACAUwAOw=='), character => character.charCodeAt(0));
        const comment = new TextEncoder().encode('private comment');
        const taggedGif = new File([gif.slice(0, -1), new Uint8Array([0x21,0xfe,comment.length]), comment, new Uint8Array([0,0x3b])], 'animation.gif', {type:'image/gif'});
        const animation = await MediaLibraryImages.prepare(taggedGif, {imageOptimization:true, removeMetadata:true});
        check(animation.file.type === 'image/gif' && !new TextDecoder().decode(await animation.file.arrayBuffer()).includes('private comment'), 'GIF structure must survive metadata removal.');
    });
    const gallery = document.getElementById('media-grid');
    if (gallery) await test('Infinite gallery', async () => {
        const before = gallery.children.length;
        check(before <= 24, 'Initial render fetched more than one page.');
        const more = document.getElementById('page-more');
        if (!more.hidden) {
            more.click();
            await until(() => gallery.children.length > before, 'Next page was not appended.');
            window.scrollTo(0, document.body.scrollHeight);
            await until(() => more.hidden, 'Infinite scroll did not reach the final page.');
            const ids = [...gallery.children].map(tile => tile.dataset.id);
            check(new Set(ids).size === ids.length, 'Infinite scroll appended duplicate IDs.');
        }
        const search = document.getElementById('media-search'); search.value = 'Paged image 00'; search.dispatchEvent(new Event('input'));
        await until(() => gallery.children.length === 1 && gallery.firstElementChild.dataset.name === 'Paged image 00.png', 'Search did not reach an item beyond the first page.');
        const boxes = [...gallery.children].map(tile => tile.getBoundingClientRect());
        check(boxes[0].width > 0, 'Filtered gallery lost its fitted layout.');
    });
    if (gallery) await test('Bulk selection', async () => {
        document.getElementById('bulk-toggle').click();
        check(gallery.classList.contains('is-selecting') && !document.getElementById('bulk-toolbar').hidden, 'Bulk mode must expose selection controls.');
        const first = gallery.querySelector('[data-item]');
        check(getComputedStyle(first.querySelector('.media-select-indicator')).display !== 'none', 'Selectable files need a visible checkbox indicator.');
        first.click();
        check(first.getAttribute('aria-pressed') === 'true' && gallery.firstElementChild.classList.contains('is-selected'), 'Selected files need visible and accessible state.');
        check(!document.getElementById('item-dialog').open, 'Selecting a file must not open its preview.');
        const search = document.getElementById('media-search'); search.value = 'Paged image 01'; search.dispatchEvent(new Event('input'));
        await until(() => gallery.firstElementChild?.dataset.name === 'Paged image 01.png', 'Bulk mode search did not update.');
        gallery.querySelector('[data-item]').click();
        check(document.getElementById('bulk-count').textContent === '2 selected', 'Bulk selection must survive search.');
        document.getElementById('bulk-delete').click();
        await until(() => document.getElementById('confirm-dialog').open, 'Delete must use the Dashboard confirmation popup.');
        document.getElementById('confirm-cancel').click();
        await wait(20);
        check(document.getElementById('bulk-count').textContent === '2 selected', 'Cancelling deletion must keep the selection.');
        const nativeFetch = window.fetch;
        let deletePayload;
        window.fetch = async (url, options) => {
            if (String(url).endsWith('/bulk/delete')) {
                deletePayload = options.body.getAll('items[]');
                return new Response(JSON.stringify({status:422, message:'Test deletion response', data:[]}), {status:422, headers:{'Content-Type':'application/json'}});
            }
            return nativeFetch(url, options);
        };
        try {
            document.getElementById('bulk-delete').click();
            await until(() => document.getElementById('confirm-dialog').open, 'Confirmation popup did not reopen.');
            document.getElementById('confirm-accept').click();
            await until(() => deletePayload?.length === 2, 'Popup confirmation did not submit the full selection.');
            await until(() => !document.getElementById('bulk-delete').disabled, 'Failed deletion left the action disabled.');
        } finally { window.fetch = nativeFetch; }
        const inAlbum = Boolean(document.getElementById('media-library').dataset.album);
        check(document.getElementById('bulk-add-album').textContent.includes(inAlbum ? 'Move to album' : 'Add to album'), 'Bulk destination action must match the album context.');
        check(Boolean(document.getElementById('bulk-remove-album')) === inAlbum, 'Remove from album must be available only in albums.');
        const deleteBox = document.getElementById('bulk-delete').getBoundingClientRect();
        const actionsBox = document.querySelector('.media-bulk-actions').getBoundingClientRect();
        check(Math.abs(deleteBox.right - actionsBox.right) < 2, 'Delete must be aligned to the far right.');
        document.getElementById('bulk-create-album').click();
        check(document.getElementById('create-album-title').textContent.includes('2 files'), 'Create-with action must include the selection.');
        document.getElementById('create-album-dialog').close();
        document.getElementById('bulk-add-album').click();
        check(document.getElementById('bulk-album-dialog').open, 'Bulk add must open the destination dialog.');
        document.getElementById('bulk-album-dialog').close();
        document.getElementById('bulk-clear').click();
        check(document.getElementById('bulk-delete').disabled, 'Bulk actions must disable when nothing is selected.');
        document.getElementById('bulk-toggle').click();
    });
    if (document.getElementById('add-items-dialog')) await test('Thumbnail selection', async () => {
        document.querySelector('[data-open="add-items-dialog"]').click();
        const search = document.getElementById('add-items-search');
        search.value = 'Paged image 52'; search.dispatchEvent(new Event('input'));
        await until(() => document.querySelectorAll('#add-items-grid button').length === 1, 'Picker search did not load an unassigned image.');
        const first = document.querySelector('#add-items-grid button'); check(first.querySelector('img'), 'Picker must show a thumbnail.'); first.click();
        search.value = 'Paged image 51'; search.dispatchEvent(new Event('input'));
        await until(() => document.querySelector('#add-items-grid button')?.title === 'Paged image 51.png', 'Second search did not refresh results.');
        document.querySelector('#add-items-grid button').click();
        check(document.getElementById('add-items-count').textContent === '2 selected', 'Selection must survive search changes.');
        search.value = 'Paged image 52'; search.dispatchEvent(new Event('input'));
        await until(() => document.querySelector('#add-items-grid button')?.getAttribute('aria-checked') === 'true', 'Selected state was lost after returning to a search.');
        document.getElementById('add-items-dialog').close();
    });
    await test('Album picker', async () => {
        document.querySelector('[data-open="upload-dialog"]').click();
        document.getElementById('upload-album-choice').click();
        const search = document.getElementById('album-picker-search'); search.value = 'Empty paged album'; search.dispatchEvent(new Event('input'));
        await until(() => document.querySelectorAll('#album-picker-grid button').length === 1, 'Empty destination album was not searchable.');
        document.querySelector('#album-picker-grid button').click();
        check(document.getElementById('upload-album').value, 'Selected album was not stored.');
        const input = document.getElementById('upload-files'); let opened = 0; input.click = () => opened++;
        document.getElementById('upload-drop').click();
        check(opened === 1 && input.hidden, 'Drop area should open the hidden picker without native file controls.');
        document.getElementById('upload-dialog').close();
    });
    if (document.querySelector('[data-manage-albums], [data-manage-album]')) await test('Album manager', async () => {
        const direct = document.querySelector('[data-manage-album]');
        (direct || document.querySelector('[data-manage-albums]')).click();
        const dialog = document.getElementById('album-manager-dialog');
        check(dialog.open, 'Manage albums must open a popup.');
        if (direct) {
            await until(() => !document.querySelector('#album-edit-form [type=submit]').disabled, 'Direct album editor did not load.');
            check(!document.getElementById('album-edit-form').hidden && document.getElementById('album-edit-name').value, 'Manage album must open the current album editor.');
            document.getElementById('album-manager-back').click();
        }
        await until(() => document.querySelectorAll('#manage-grid button').length >= 2, 'Album explorer did not load.');
        check(!document.getElementById('album-manager-explore').hidden, 'Back must open the explorer.');
        check([...document.querySelectorAll('#manage-grid button')].some(button => button.textContent.includes('Empty paged album')), 'Explorer must include empty albums.');
        const buttons = document.querySelectorAll('#manage-grid button'); buttons[0].click();
        check(!document.getElementById('manage-edit').hidden && !document.getElementById('manage-delete').hidden, 'Single selection must show Edit and Delete.');
        buttons[1].click();
        check(document.getElementById('manage-edit').hidden && !document.getElementById('manage-delete').hidden, 'Multiple selection must offer only Delete.');
        document.getElementById('manage-delete').click();
        await until(() => document.getElementById('confirm-dialog').open, 'Album deletion must require a popup confirmation.');
        document.getElementById('confirm-cancel').click(); await wait(20);
        buttons[1].click(); document.getElementById('manage-edit').click();
        await until(() => !document.querySelector('#album-edit-form [type=submit]').disabled, 'Selected album editor did not load.');
        check(!document.getElementById('album-manager-back').hidden && !document.getElementById('album-edit-form').hidden, 'Editor needs Back to explore.');
        document.getElementById('cover-choice').click();
        await until(() => document.getElementById('cover-more').hidden || document.querySelector('#cover-grid button'), 'Cover picker did not load.');
        document.getElementById('cover-picker-dialog').close();
        dialog.close();
    });
    const report = document.createElement('pre'); report.id = 'browser-results';
    report.textContent = JSON.stringify({errors, status: errors.length ? 'FAIL' : 'PASS'});
    document.body.append(report); document.documentElement.dataset.browserTest = errors.length ? 'FAIL' : 'PASS';
})();
