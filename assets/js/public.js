/**
 * assets/js/public.js
 * Front-end behaviors for the PUBLIC website.
 */
document.addEventListener('DOMContentLoaded', function () {

    /* ---------- Fade-up on scroll ---------- */
    const fadeEls = document.querySelectorAll('.fade-up');
    if ('IntersectionObserver' in window && fadeEls.length) {
        const observer = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('in-view');
                    observer.unobserve(entry.target);
                }
            });
        }, { threshold: 0.12 });

        fadeEls.forEach((el, i) => {
            el.style.transitionDelay = (i % 4) * 0.08 + 's';
            observer.observe(el);
        });
    } else {
        fadeEls.forEach(el => el.classList.add('in-view'));
    }

    /* ---------- Close mobile navbar after clicking a link ---------- */
    const navCollapse = document.getElementById('publicNav');
    if (navCollapse) {
        navCollapse.querySelectorAll('.nav-link').forEach(link => {
            link.addEventListener('click', () => {
                if (navCollapse.classList.contains('show')) {
                    bootstrap.Collapse.getOrCreateInstance(navCollapse).hide();
                }
            });
        });
    }

});
