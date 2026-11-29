document.addEventListener('DOMContentLoaded', function () {

    const menuToggle = document.getElementById('menuToggle');
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('sidebarOverlay');

    // Vérifier que les éléments existent sur la page.
    if (!menuToggle || !sidebar || !overlay) {
        return;
    }

    // Ouvrir le menu.
    function ouvrirMenu() {
        sidebar.classList.add('open');
        overlay.classList.add('visible');

        menuToggle.setAttribute('aria-expanded', 'true');
    }

    // Fermer le menu.
    function fermerMenu() {
        sidebar.classList.remove('open');
        overlay.classList.remove('visible');

        menuToggle.setAttribute('aria-expanded', 'false');
    }

    // Cliquer sur le bouton pour ouvrir ou fermer.
    menuToggle.addEventListener('click', function () {

        if (sidebar.classList.contains('open')) {
            fermerMenu();
        } else {
            ouvrirMenu();
        }

    });

    // Cliquer sur l'arrière-plan pour fermer.
    overlay.addEventListener('click', fermerMenu);

    // Fermer le menu après avoir choisi une page.
    sidebar.querySelectorAll('a').forEach(function (lien) {

        lien.addEventListener('click', function () {
            fermerMenu();
        });

    });

    // Fermer avec la touche Échap.
    document.addEventListener('keydown', function (event) {

        if (event.key === 'Escape') {
            fermerMenu();
        }

    });

});