import { heard, plain } from './sound.js';

/**
 * A searchable area picker (ARIA combobox + listbox). Type Bangla, English or
 * Banglish; the list narrows; Enter, a tap or a click picks. The choice goes to
 * the Livewire search form, which then lists the next level.
 *
 * options: [{ id, name, alt }], alt = the other language's name and old spellings.
 */
export default ({ level, options, selected, allLabel }) => ({
    options,
    selectedId: selected,
    term: '',
    open: false,
    active: 0,

    init() {
        this.term = this.selectedName();

        /* The "my area" button chose a district: show it (lower levels are drawn afresh). */
        if (level === 'district') {
            window.addEventListener('area-located', (event) => {
                this.selectedId = event.detail.district;
                this.term = this.selectedName();
            });
        }
    },

    selectedName() {
        return this.options.find((o) => o.id === this.selectedId)?.name ?? '';
    },

    /** "All" first, then names that begin with the text, then other matches. */
    get shown() {
        const term = plain(this.term) === plain(this.selectedName()) ? '' : this.term;
        const found = this.options.filter((o) => heard(term, `${o.name} ${o.alt}`));
        const starts = (o) => (plain(o.name).startsWith(plain(term)) ? 0 : 1);
        found.sort((a, b) => starts(a) - starts(b));

        return term === '' ? [{ id: null, name: allLabel }, ...found] : found;
    },

    optionId(index) {
        return `filter-${level}-option-${index}`;
    },

    show() {
        this.open = true;
        this.active = Math.max(0, this.shown.findIndex((o) => o.id === this.selectedId));
        this.$nextTick(() => this.reveal());
    },

    close() {
        this.open = false;
        this.term = this.selectedName();
    },

    move(step) {
        if (!this.open) {
            return this.show();
        }
        const count = this.shown.length;
        if (count > 0) {
            this.active = (this.active + step + count) % count;
            this.reveal();
        }
    },

    reveal() {
        document.getElementById(this.optionId(this.active))?.scrollIntoView({ block: 'nearest' });
    },

    /** Enter picks the highlighted name while the list is open; otherwise the form submits. */
    enter(event) {
        if (this.open && this.shown[this.active]) {
            event.preventDefault();
            this.pick(this.shown[this.active]);
        }
    },

    pick(option) {
        const changed = option.id !== this.selectedId;
        this.selectedId = option.id;
        this.open = false;
        this.term = this.selectedName();
        if (changed) {
            this.$wire.set(level, option.id);
        }
    },
});
