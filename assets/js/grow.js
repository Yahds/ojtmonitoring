// text boxes grow with the text; browsers with field-sizing (in app.css) already do it, so this is for Firefox
if (!CSS.supports('field-sizing', 'content')) {
    const grow = (box) => {
        // a hidden box measures 0, so size it when it is shown
        if (box.getClientRects().length === 0) return;
        box.style.height = 'auto';
        box.style.height = `${box.scrollHeight + box.offsetHeight - box.clientHeight}px`;
    };
    const growAll = (root) => root.querySelectorAll('textarea.input').forEach(grow);

    growAll(document);
    document.addEventListener('input', (e) => {
        if (e.target.matches('textarea.input')) grow(e.target);
    });
    // a <details> or pop-up opening; toggle does not bubble, so listen while it goes down
    document.addEventListener('toggle', (e) => {
        if (e.target.open) growAll(e.target);
    }, true);
}
