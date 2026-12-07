// the server prints a toast after an action; this reads it out, closes it, and lets Ctrl+Z press Undo
const toast = document.querySelector('[data-toast]');
// the layout prints the empty live region, so screen readers already watch it when the text arrives
const live = document.querySelector('.live-region');
const SHORTCUT_MS = 60 * 1000;

function closeToast() {
    if (toast.contains(document.activeElement)) {
        const main = document.getElementById('main');
        main.setAttribute('tabindex', '-1');
        main.focus();
    }
    toast.remove();
}

if (toast) {
    const text = toast.querySelector('.toast-text').textContent;
    const undo = toast.querySelector('.toast-undo');
    if (live) {
        setTimeout(() => { live.textContent = undo ? `${text} To undo, press Ctrl+Z.` : text; }, 800);
    }

    if (undo) {
        let sent = false;
        const shownAt = Date.now();
        undo.addEventListener('submit', (e) => {
            if (sent) {
                e.preventDefault();
                return;
            }
            sent = true;
            undo.querySelector('button').disabled = true;
        });
        toast.querySelector('.toast-close').addEventListener('click', closeToast);
        document.addEventListener('keydown', (e) => {
            if (sent || e.repeat || !document.contains(toast)) return;
            if (!(e.ctrlKey || e.metaKey) || e.shiftKey || e.key.toLowerCase() !== 'z') return;
            if (Date.now() - shownAt > SHORTCUT_MS || document.querySelector('dialog[open]')) return;
            if (e.target.closest('input, textarea, select, [contenteditable]')) return;
            e.preventDefault();
            undo.requestSubmit();
        });
    } else {
        setTimeout(closeToast, 2600);
    }
}
