// the server prints a toast after an action; this reads it out, closes it, and lets Ctrl+Z press Undo
const toast = document.querySelector('[data-toast]');

if (toast) {
    const live = document.createElement('div');
    live.className = 'sr-only live-region';
    live.setAttribute('role', 'status');
    document.body.appendChild(live);

    const text = toast.querySelector('.toast-text').textContent;
    const undo = toast.querySelector('.toast-undo');
    // a short wait so screen readers notice the change
    setTimeout(() => { live.textContent = undo ? `${text} To undo, press Ctrl+Z.` : text; }, 50);

    if (undo) {
        toast.querySelector('.toast-close').addEventListener('click', () => toast.remove());
        document.addEventListener('keydown', (e) => {
            if (!document.contains(toast) || !(e.ctrlKey || e.metaKey) || e.shiftKey || e.key.toLowerCase() !== 'z') return;
            if (e.target.closest('input, textarea, select, [contenteditable]')) return;
            e.preventDefault();
            undo.requestSubmit();
        });
    } else {
        setTimeout(() => toast.remove(), 2600);
    }
}
