import './echo';

const sidebar = document.querySelector('#sidebar');
const backdrop = document.querySelector('#sidebar-backdrop');
const menuButton = document.querySelector('#mobile-menu');
const notificationWrap = document.querySelector('#notification-wrap');
const notificationButton = document.querySelector('#notification-toggle');
const notificationPopover = document.querySelector('#notification-popover');

function setMenuOpen(open) {
    sidebar?.classList.toggle('is-open', open);
    if (backdrop) backdrop.hidden = !open;
    menuButton?.setAttribute('aria-expanded', String(open));
}

menuButton?.addEventListener('click', () => setMenuOpen(!sidebar?.classList.contains('is-open')));
backdrop?.addEventListener('click', () => setMenuOpen(false));
notificationButton?.addEventListener('click', () => {
    const open = notificationButton.getAttribute('aria-expanded') !== 'true';
    notificationButton.setAttribute('aria-expanded', String(open));
    notificationPopover.hidden = !open;
});
document.addEventListener('click', event => {
    if (notificationWrap && !notificationWrap.contains(event.target)) {
        notificationButton?.setAttribute('aria-expanded', 'false');
        if (notificationPopover) notificationPopover.hidden = true;
    }
});
document.addEventListener('keydown', event => {
    if (event.key === 'Escape') {
        setMenuOpen(false);
        notificationButton?.setAttribute('aria-expanded', 'false');
        if (notificationPopover) notificationPopover.hidden = true;
    }
});
sidebar?.querySelectorAll('a').forEach(link => link.addEventListener('click', () => setMenuOpen(false)));
