import areaCombobox from './area-combobox.js';

/* Alpine ships inside Livewire; register before it starts. */
document.addEventListener('alpine:init', () => {
    window.Alpine.data('areaCombobox', areaCombobox);
});
