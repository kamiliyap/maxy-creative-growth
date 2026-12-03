import 'bootstrap/dist/css/bootstrap.min.css';
import 'bootstrap-icons/font/bootstrap-icons.css';
import '../css/dashboard.css';

const toggle = document.querySelector('.sidebar-toggle');
const backdrop = document.querySelector('.sidebar-backdrop');

if (toggle && backdrop) {
    function menu(open) {
        document.body.classList.toggle('menu-open', open);
        backdrop.hidden = !open;
        toggle.setAttribute('aria-expanded', String(open));
        toggle.setAttribute('aria-label', open ? 'Tutup navigasi' : 'Buka navigasi');
        if (open) {
            const activeLink = document.querySelector('.workspace-sidebar .nav-link.active');
            (activeLink ?? toggle).focus();
        } else {
            toggle.focus();
        }
    }

    toggle.addEventListener('click', () => menu(!document.body.classList.contains('menu-open')));
    backdrop.addEventListener('click', () => menu(false));
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && document.body.classList.contains('menu-open')) menu(false);
    });
}
