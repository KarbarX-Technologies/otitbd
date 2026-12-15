/*
 * A death claim's papers and photos, or a gift's receipt: picked here, kept in the page until
 * the form is sent (by the component's `submit` method), then each sent straight to private
 * storage with an address the server signs, one at a time. Papers are not shrunk: they must
 * stay readable.
 */
import { put } from './media-upload.js';

export default (text, maxFiles, maxBytes, types, submit = 'submitClaim') => ({
    text,
    files: [],
    problem: '',
    sending: false,

    pick(event) {
        this.problem = '';
        for (const file of event.target.files) {
            if (this.files.length >= maxFiles) {
                this.problem = text.tooMany;
                break;
            }
            if (!types.includes(file.type)) {
                this.problem = text.badType;
                continue;
            }
            if (file.size > maxBytes) {
                this.problem = text.tooBig;
                continue;
            }
            this.files.push({ key: Math.random().toString(36).slice(2), file, percent: 0 });
        }
        event.target.value = '';
    },

    drop(index) {
        this.files.splice(index, 1);
    },

    async send() {
        if (this.sending) {
            return;
        }
        this.sending = true;
        const claim = await this.$wire[submit]();
        if (!claim) {
            this.sending = false;
            return;
        }

        let failed = 0;
        for (const item of this.files) {
            const start = await this.$wire.startFile(item.file.name, item.file.size, item.file.type);
            if (!start || start.error) {
                failed++;
                continue;
            }
            if (await put(start.url, item.file, (percent) => { item.percent = percent; })) {
                await this.$wire.finishFile(start.id);
            } else {
                failed++;
                await this.$wire.removeFile(start.id);
            }
        }

        await this.$wire.done(failed);
    },
});
