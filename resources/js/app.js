import './bootstrap';

// Bootstrap 5 (CSS + JS bundle with Popper)
import 'bootstrap/dist/css/bootstrap.min.css';
import '../css/app.css'; // ReliefGrid styles, loaded after Bootstrap so they win the cascade
import * as bootstrap from 'bootstrap';
window.bootstrap = bootstrap;

// Alpine.js for small bits of interactivity
import Alpine from 'alpinejs';
window.Alpine = Alpine;
Alpine.start();

// QR code rendering for token cards (client side, no PII in the code)
import QRCode from 'qrcode';

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-qr]').forEach((el) => {
        const value = el.getAttribute('data-qr');
        const size = parseInt(el.getAttribute('data-qr-size') || '220', 10);
        QRCode.toCanvas(el, value, { width: size, margin: 1, errorCorrectionLevel: 'M' }).catch(() => {
            el.replaceWith(document.createTextNode(value));
        });
    });

    // Auto-dismiss flash alerts
    document.querySelectorAll('.alert[data-autodismiss]').forEach((el) => {
        setTimeout(() => bootstrap.Alert.getOrCreateInstance(el).close(), 6000);
    });
});

// Sidebar: keep the current page's entry in view (on short screens it can sit below the fold).
document.addEventListener('DOMContentLoaded', () => {
    const nav = document.querySelector('.rg-sidebar-nav');
    const current = nav?.querySelector('.rg-subnav-link.active, a.rg-nav-link.active:not([href$="/dashboard"])');
    if (nav && current) {
        const offset = current.getBoundingClientRect().top - nav.getBoundingClientRect().top;
        if (offset > nav.clientHeight - 60) {
            nav.scrollTop = offset - nav.clientHeight / 2;
        }
    }
});

// Accessibility: a table that scrolls sideways must be reachable and scrollable with the keyboard.
const markScrollableTables = () => {
    document.querySelectorAll('.table-responsive').forEach((region) => {
        if (region.scrollWidth > region.clientWidth + 1) {
            region.setAttribute('tabindex', '0');
            region.setAttribute('role', 'region');
            if (!region.hasAttribute('aria-label')) {
                region.setAttribute('aria-label', 'Table – scroll sideways to see all columns');
            }
        } else if (region.getAttribute('role') === 'region') {
            region.removeAttribute('tabindex');
            region.removeAttribute('role');
        }
    });
};
document.addEventListener('DOMContentLoaded', markScrollableTables);
window.addEventListener('resize', markScrollableTables);
