import areaCombobox from './area-combobox.js';
import myArea from './my-area.js';
import mediaUpload from './media-upload.js';
import claimUpload from './claim-upload.js';

/* The whole tree is often wider than the screen: start with the person in the middle in view. */
document.querySelectorAll('[data-tree-middle]').forEach((box) => {
    box.scrollLeft = Number(box.dataset.treeMiddle) - box.clientWidth / 2;
});

/* Alpine ships inside Livewire; register before it starts. */
document.addEventListener('alpine:init', () => {
    window.Alpine.data('areaCombobox', areaCombobox);
    window.Alpine.store('myArea', { message: '', problem: false });
    window.Alpine.data('myArea', myArea);
    window.Alpine.data('mediaUpload', mediaUpload);
    window.Alpine.data('claimUpload', claimUpload);
});
