const banner = document.querySelector('[data-install-banner]');
const android = navigator.userAgentData?.platform === 'Android' || /Android/i.test(navigator.userAgent);

if (banner && android && !matchMedia('(display-mode: standalone)').matches) {
    const options = document.querySelectorAll('[data-install-option]');
    const later = 'otitbd.installLaterUntil';
    let pending;
    let dismissed = false;
    try {
        dismissed = Number(localStorage.getItem(later)) > Date.now();
    } catch { /* Storage can be disabled. */ }

    function postpone() {
        banner.hidden = true;
        dismissed = true;
        try {
            localStorage.setItem(later, String(Date.now() + 7 * 86400000));
        } catch { /* Keep the dismissal for this page only. */ }
    }

    function hide() {
        pending = null;
        banner.hidden = true;
        for (const option of options) option.hidden = true;
    }

    window.addEventListener('beforeinstallprompt', event => {
        event.preventDefault();
        pending = event;
        banner.hidden = dismissed;
        for (const option of options) option.hidden = false;
    });
    window.addEventListener('appinstalled', hide);
    banner.querySelector('[data-install-dismiss]').addEventListener('click', postpone);

    async function install() {
        if (!pending) return;
        // Chrome requires a user gesture and consumes each event once.
        const prompt = pending;
        hide();
        try {
            await prompt.prompt();
            if ((await prompt.userChoice).outcome === 'dismissed') postpone();
        } catch {
            // A stale event cannot be retried. Wait for the next eligible event.
        }
    }
    for (const button of document.querySelectorAll('[data-install]')) button.addEventListener('click', install);
}
