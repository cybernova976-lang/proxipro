/* Bouton « S'identifier » d'un visiteur : le petit menu se referme au clic ailleurs et avec Échap. */
(function () {
    var menus = document.querySelectorAll('details.pk-ident');
    if (!menus.length) return;

    document.addEventListener('click', function (event) {
        menus.forEach(function (menu) {
            if (menu.open && !menu.contains(event.target)) menu.open = false;
        });
    });

    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape') return;
        menus.forEach(function (menu) {
            if (!menu.open) return;
            menu.open = false;
            var toggle = menu.querySelector('summary');
            if (toggle) toggle.focus();
        });
    });
})();
