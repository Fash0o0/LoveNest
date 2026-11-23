(() => {
    const login = document.querySelector('[data-account-login]');
    const menu = document.querySelector('.account-menu');
    const here = () => location.pathname + location.search + location.hash;
    const sync = () => {
        if (login) login.href = '/couple-login.php?return=' + encodeURIComponent(here());
        if (menu) menu.open = false;
    };
    sync();
    window.addEventListener('pageshow', sync);
    window.addEventListener('hashchange', sync);
    window.addEventListener('popstate', sync);
    if (window.jQuery) window.jQuery(document).on('pjax:end', sync);
    login?.addEventListener('click', sync);
    if (!menu) return;
    menu.querySelector('form').addEventListener('submit', event => {
        event.currentTarget.elements.return.value = here();
    });
    document.addEventListener('click', event => {
        if (!menu.contains(event.target)) menu.open = false;
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && menu.open) {
            menu.open = false;
            menu.querySelector('summary').focus();
        }
    });
})();
