/* Accueil public : images de secours, menu mobile, retour en haut, barre d'action mobile. */
(() => {
    'use strict';

    // Photo d'annonce introuvable : on affiche le repère « Photo indisponible ».
    document.querySelectorAll('[data-publication-image]').forEach(image => {
        const showFallback = () => {
            image.hidden = true;
            const media = image.closest('.home-publication-media');
            const fallback = media?.querySelector('[data-publication-image-fallback]');
            if (fallback) fallback.hidden = false;
            const count = media?.querySelector('.home-publication-photo-count');
            if (count) count.hidden = true;
        };
        image.addEventListener('error', showFallback, {once: true});
        if (image.complete && image.naturalWidth === 0) showFallback();
    });

    document.querySelectorAll('.ph-pro__work').forEach(image => {
        image.addEventListener('error', () => image.remove(), {once: true});
        if (image.complete && !image.naturalWidth) image.remove();
    });

    // Photo de prestataire introuvable : on affiche son initiale.
    document.querySelectorAll('[data-provider-photo]').forEach(image => {
        const showInitial = () => {
            image.hidden = true;
            const fallback = image.parentElement?.querySelector('[data-provider-photo-fallback]');
            if (fallback) fallback.hidden = false;
        };
        image.addEventListener('error', showInitial, {once: true});
        if (image.complete && image.naturalWidth === 0) showInitial();
    });

    const nav = document.getElementById('mainNav');
    const menu = document.getElementById('mobileMenu');
    const burger = document.getElementById('navBurger');
    const burgerIcon = document.getElementById('burgerIcon');
    const setMenu = open => {
        if (!menu || !burger) return;
        menu.hidden = !open;
        menu.setAttribute('aria-hidden', open ? 'false' : 'true');
        burger.setAttribute('aria-expanded', open ? 'true' : 'false');
        burger.setAttribute('aria-label', open ? 'Fermer le menu' : 'Ouvrir le menu');
        if (burgerIcon) burgerIcon.className = open ? 'fas fa-times' : 'fas fa-bars';
    };
    if (menu && burger) {
        burger.addEventListener('click', () => setMenu(menu.hidden));
        menu.querySelectorAll('a, button').forEach(item => item.addEventListener('click', () => setMenu(false)));
        document.addEventListener('keydown', event => {
            if (event.key === 'Escape' && !menu.hidden) { setMenu(false); burger.focus(); }
        });
    }

    const scrollTop = document.getElementById('scrollTopBtn');
    const onScroll = () => {
        if (nav) nav.classList.toggle('is-scrolled', window.scrollY > 20);
        if (scrollTop) scrollTop.hidden = window.scrollY <= 400;
    };
    window.addEventListener('scroll', onScroll, {passive: true});
    onScroll();
    if (scrollTop) {
        scrollTop.addEventListener('click', () => {
            const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            window.scrollTo({top: 0, behavior: reduced ? 'auto' : 'smooth'});
        });
    }

    // Barre d'action mobile : seulement quand le premier écran et le pied de page sont hors champ.
    const cta = document.getElementById('home-mobile-cta');
    const hero = document.getElementById('home-hero');
    const footer = document.getElementById('home-footer');
    if (cta && hero && footer && 'IntersectionObserver' in window) {
        let heroVisible = true;
        let footerVisible = false;
        const mobile = window.matchMedia('(max-width: 640px)');
        const update = () => { cta.hidden = !mobile.matches || heroVisible || footerVisible; };
        const observer = new IntersectionObserver(entries => {
            entries.forEach(entry => {
                if (entry.target === hero) heroVisible = entry.isIntersecting;
                if (entry.target === footer) footerVisible = entry.isIntersecting;
            });
            update();
        });
        observer.observe(hero);
        observer.observe(footer);
        mobile.addEventListener('change', update);
    }
})();
