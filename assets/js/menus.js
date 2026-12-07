// menus built on <details> close on Esc, a click outside, or tabbing out
document.querySelectorAll('details.profile-menu, details.more-menu').forEach((menu) => {
    const close = () => { menu.open = false; };
    menu.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && menu.open) {
            close();
            menu.querySelector('summary').focus();
        }
    });
    menu.addEventListener('focusout', (e) => {
        if (e.relatedTarget && !menu.contains(e.relatedTarget)) close();
    });
    document.addEventListener('click', (e) => {
        if (menu.open && !menu.contains(e.target)) close();
    });
});
