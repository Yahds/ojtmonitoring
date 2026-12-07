// text boxes grow with the text; browsers with field-sizing (in app.css) already do it, so this is for Firefox
if (!CSS.supports('field-sizing', 'content')) {
    const grow = (box) => {
        box.style.height = 'auto';
        box.style.height = `${box.scrollHeight + box.offsetHeight - box.clientHeight}px`;
    };
    document.querySelectorAll('textarea.input').forEach(grow);
    document.addEventListener('input', (e) => {
        if (e.target.matches('textarea.input')) grow(e.target);
    });
}
