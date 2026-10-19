/* Image preparation runs before multipart upload; originals never leave the browser first. */
window.MediaLibraryImages = (() => {
    'use strict';
    const raster = ['image/jpeg', 'image/png', 'image/webp', 'image/avif'];
    const ascii = (bytes, start, length) => String.fromCharCode(...bytes.subarray(start, start + length));
    function chunks(bytes, start, littleEndian = false) {
        const result = [];
        const view = new DataView(bytes.buffer, bytes.byteOffset, bytes.byteLength);
        while (start + 8 <= bytes.length) {
            const size = view.getUint32(littleEndian ? start + 4 : start, littleEndian);
            const end = start + size + (littleEndian ? 8 + size % 2 : 12);
            if (end > bytes.length || end <= start) throw new Error('Invalid image structure.');
            result.push({type: ascii(bytes, littleEndian ? start : start + 4, 4), start, end});
            start = end;
        }
        return result;
    }
    function stripAnimated(bytes, type) {
        if (type === 'image/png') {
            const metadata = new Set(['eXIf', 'tEXt', 'zTXt', 'iTXt', 'tIME']);
            return new Blob([bytes.slice(0, 8), ...chunks(bytes, 8).filter(chunk => !metadata.has(chunk.type)).map(chunk => bytes.slice(chunk.start, chunk.end))], {type});
        }
        if (type === 'image/webp') {
            const parts = chunks(bytes, 12, true).filter(chunk => !['EXIF', 'XMP ', 'ICCP'].includes(chunk.type)).map(chunk => {
                const part = bytes.slice(chunk.start, chunk.end);
                if (chunk.type === 'VP8X') part[8] &= ~(0x20 | 0x08 | 0x04);
                return part;
            });
            const header = bytes.slice(0, 12);
            new DataView(header.buffer).setUint32(4, 4 + parts.reduce((sum, part) => sum + part.length, 0), true);
            return new Blob([header, ...parts], {type});
        }
        if (type === 'image/gif') {
            let position = 13 + ((bytes[10] & 0x80) ? 3 * (2 ** ((bytes[10] & 7) + 1)) : 0);
            const parts = [bytes.slice(0, position)];
            function subBlocks() {
                while (position < bytes.length) {
                    const size = bytes[position++];
                    if (size === 0) return;
                    position += size;
                    if (position > bytes.length) throw new Error('Invalid GIF image.');
                }
                throw new Error('Invalid GIF image.');
            }
            while (position < bytes.length) {
                const start = position;
                const marker = bytes[position++];
                if (marker === 0x3b) { parts.push(bytes.slice(start, position)); break; }
                if (marker === 0x21) {
                    const label = bytes[position++];
                    const application = label === 0xff ? ascii(bytes, position + 1, bytes[position]) : '';
                    subBlocks();
                    if (label === 0xfe || (label === 0xff && !['NETSCAPE2.0', 'ANIMEXTS1.0'].includes(application))) continue;
                } else if (marker === 0x2c) {
                    const flags = bytes[position + 8];
                    position += 9 + ((flags & 0x80) ? 3 * (2 ** ((flags & 7) + 1)) : 0);
                    position++; // LZW code size
                    subBlocks();
                } else throw new Error('Invalid GIF image.');
                parts.push(bytes.slice(start, position));
            }
            return new Blob(parts, {type});
        }
        throw new Error('Metadata removal is unavailable for this animated format.');
    }
    async function prepare(file, options) {
        if (!file.type.startsWith('image/') || (!options.imageOptimization && !options.removeMetadata)) return {file};
        if (!raster.includes(file.type) && file.type !== 'image/gif') {
            if (options.removeMetadata) throw new Error('Metadata removal is unavailable for this image format.');
            return {file, notice: 'This image keeps its original format.'};
        }
        const bytes = new Uint8Array(await file.arrayBuffer());
        const animated = file.type === 'image/gif'
            || (file.type === 'image/png' && chunks(bytes, 8).some(chunk => chunk.type === 'acTL'))
            || (file.type === 'image/webp' && chunks(bytes, 12, true).some(chunk => chunk.type === 'ANIM'))
            || (file.type === 'image/avif' && ascii(bytes, 0, Math.min(bytes.length, 128)).includes('avis'));
        if (animated) {
            const blob = options.removeMetadata ? stripAnimated(bytes, file.type) : file;
            return {file: new File([blob], file.name, {type: file.type, lastModified: file.lastModified}), notice: 'Animation preserved in its original format.'};
        }
        const url = URL.createObjectURL(file);
        const image = new Image();
        let canvas;
        try {
            image.src = url;
            await image.decode();
            if (!image.naturalWidth || !image.naturalHeight) throw new Error('Could not decode image.');
            const scale = options.imageOptimization ? Math.min(1, 2560 / Math.max(image.naturalWidth, image.naturalHeight)) : 1;
            const width = Math.max(1, Math.round(image.naturalWidth * scale));
            const height = Math.max(1, Math.round(image.naturalHeight * scale));
            if (width * height > 32000000) throw new Error('This image is too large to remove metadata safely in this browser.');
            canvas = document.createElement('canvas');
            canvas.width = width; canvas.height = height;
            const context = canvas.getContext('2d');
            if (!context) throw new Error('Image processing is unavailable in this browser.');
            context.drawImage(image, 0, 0, width, height);
            const target = options.imageOptimization ? 'image/webp' : file.type;
            const blob = await new Promise((resolve, reject) => canvas.toBlob(value => value ? resolve(value) : reject(new Error('Image encoding failed.')), target, options.imageOptimization ? 0.82 : 0.95));
            if (options.imageOptimization && blob.type !== 'image/webp' && !options.removeMetadata) return {file, notice: 'WebP encoding is unavailable; original preserved.'};
            const extension = {'image/webp': 'webp', 'image/png': 'png', 'image/jpeg': 'jpg', 'image/avif': 'avif'}[blob.type];
            if (!extension) throw new Error('The browser returned an unsupported image format.');
            const name = file.name.replace(/\.[^.]+$/, '') + '.' + extension;
            return {file: new File([blob], name, {type: blob.type, lastModified: file.lastModified})};
        } finally {
            URL.revokeObjectURL(url);
            if (canvas) { canvas.width = 0; canvas.height = 0; }
            image.src = '';
        }
    }
    return {prepare};
})();
