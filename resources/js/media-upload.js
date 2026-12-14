/*
 * The owner's photo and video uploads (as on Guptodhan): each photo is made small on the phone
 * (a video goes as it is; the server converts it), then sent straight to storage with an
 * address the server signs for 15 minutes, then the server is told to convert it. One at a
 * time, so a slow line is not split between several files.
 */

/* A 5 MB camera photo becomes ~300 KB at 1600px. Any failure keeps the original. */
async function shrink(file) {
    if (!window.createImageBitmap || !file.type.startsWith('image/') || file.type === 'image/gif' || file.size < 350 * 1024) {
        return file;
    }
    const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
    const scale = Math.min(1, 1600 / Math.max(bitmap.width, bitmap.height));
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(bitmap.width * scale);
    canvas.height = Math.round(bitmap.height * scale);
    canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
    bitmap.close?.();
    const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.85));
    if (!blob || blob.size >= file.size) {
        return file;
    }
    return new File([blob], file.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg' });
}

/* PUT with progress; resolves true when storage took the file. */
export function put(url, file, onProgress) {
    return new Promise((resolve) => {
        const request = new XMLHttpRequest();
        request.open('PUT', url);
        request.setRequestHeader('Content-Type', file.type);
        request.upload.onprogress = (event) => event.lengthComputable && onProgress(Math.round((event.loaded / event.total) * 100));
        request.onload = () => resolve(request.status >= 200 && request.status < 300);
        request.onerror = () => resolve(false);
        request.send(file);
    });
}

export default (text) => ({
    text,
    items: [],

    async pick(event) {
        const files = [...event.target.files];
        event.target.value = '';
        for (const file of files) {
            await this.send(file);
        }
    },

    async send(file) {
        this.items.push({ key: Math.random().toString(36).slice(2), name: file.name, percent: 0, error: '' });
        const item = this.items[this.items.length - 1];

        const kind = file.type.startsWith('video/') ? 'video' : 'photo';
        const small = kind === 'video' ? file : await shrink(file).catch(() => file);
        const start = await this.$wire.start(kind, small.size, small.type);
        if (!start || start.error) {
            item.error = start?.error ?? text.failed;
            return;
        }

        if (!(await put(start.url, small, (percent) => { item.percent = percent; }))) {
            item.error = text.failed;
            await this.$wire.remove(start.id);
            return;
        }

        await this.$wire.finish(start.id);
        this.items.splice(this.items.indexOf(item), 1);
    },
});
