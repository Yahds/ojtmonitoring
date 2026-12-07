// pop-ups: a button with data-dialog="id" opens one, data-close closes it, focus goes back to the button
function openDialog(dialog, opener) {
    dialog.opener = opener;
    dialog.showModal();
    const first = dialog.querySelector('[aria-invalid="true"]')
        || dialog.querySelector('input:not([type=hidden]), select, textarea');
    if (first) first.focus();
}

document.querySelectorAll('[data-dialog]').forEach((opener) => {
    const dialog = document.getElementById(opener.dataset.dialog);
    if (!dialog) return;
    opener.addEventListener('click', (e) => {
        e.preventDefault();
        openDialog(dialog, opener);
    });
});

document.querySelectorAll('dialog.modal').forEach((dialog) => {
    dialog.addEventListener('click', (e) => {
        if (e.target.closest('[data-close]')) dialog.close();
    });
    dialog.addEventListener('close', () => {
        if (dialog.opener && document.contains(dialog.opener)) dialog.opener.focus();
    });
    // the server sends data-open when a form in the pop-up came back with errors
    if (dialog.hasAttribute('data-open')) {
        openDialog(dialog, document.querySelector(`[data-dialog="${CSS.escape(dialog.id)}"]`));
    }
});
