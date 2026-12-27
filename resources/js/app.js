import areaCombobox from './area-combobox.js';
import myArea from './my-area.js';
import mediaUpload from './media-upload.js';
import claimUpload from './claim-upload.js';
import './family-tree.js';
import './tree-search.js';
import './family-bracket.js';
import './install-app.js';

/* Alpine ships inside Livewire; register before it starts. */
document.addEventListener('alpine:init', () => {
    window.Alpine.data('areaCombobox', areaCombobox);
    window.Alpine.store('myArea', { message: '', problem: false });
    window.Alpine.data('myArea', myArea);
    window.Alpine.data('mediaUpload', mediaUpload);
    window.Alpine.data('claimUpload', claimUpload);
});
