/**
 * The "my area" button. Asks the phone for its position once, sends it to the search form
 * (which fills district, upazila and union), and keeps nothing. Hidden where the browser
 * cannot ask (no geolocation, or a page that is not https).
 */
export default () => ({
    supported: 'geolocation' in navigator && window.isSecureContext,
    busy: false,

    say(key, problem) {
        const store = window.Alpine.store('myArea');
        store.message = this.$el.closest('form').dataset[key] ?? '';
        store.problem = problem;
    },

    locate() {
        this.busy = true;
        this.say('locating', false);

        navigator.geolocation.getCurrentPosition(
            async (position) => {
                const found = await this.$wire.useLocation(position.coords.latitude, position.coords.longitude);
                this.busy = false;
                this.say(found ? 'found' : 'outside', !found);
            },
            () => {
                this.busy = false;
                this.say('denied', true);
            },
            { enableHighAccuracy: false, timeout: 15000, maximumAge: 600000 },
        );
    },
});
