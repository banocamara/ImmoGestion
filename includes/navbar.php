<?php

// Récupérer la page actuellement ouverte.
$pageActuelle = $_SERVER['PHP_SELF'];

// Fonction pour déterminer si un lien est actif.
function lienActif(string $chemin): string
{
    global $pageActuelle;

    return $pageActuelle === $chemin ? 'active' : '';
}
?>

<aside class="sidebar" id="sidebar">

    <div class="brand">
        Immo<span>Gestion</span>
    </div>

    <!-- Menu principal -->
    <div class="sidebar-title">Principal</div>

    <a
        href="/ImmoGestion/dashboard.php"
        class="<?= lienActif('/ImmoGestion/dashboard.php') ?>"
    >
        🏠 Tableau de bord
    </a>

    <!-- Menus réservés au super-administrateur -->
    <?php if (estSuperAdmin()): ?>

        <div class="sidebar-title">Gestion immobilière</div>

        <a
            href="/ImmoGestion/maisons/index.php"
            class="<?= lienActif('/ImmoGestion/maisons/index.php') ?>"
        >
            🏢 Maisons
        </a>

        <a
            href="/ImmoGestion/appartements/index.php"
            class="<?= lienActif('/ImmoGestion/appartements/index.php') ?>"
        >
            🏘️ Appartements
        </a>

        <a
            href="/ImmoGestion/locataires/index.php"
            class="<?= lienActif('/ImmoGestion/locataires/index.php') ?>"
        >
            👥 Locataires
        </a>

        <a
            href="/ImmoGestion/travaux/depenses.php"
            class="<?= lienActif('/ImmoGestion/travaux/depenses.php') ?>"
        >
            🧾 Dépenses
        </a>

    <?php endif; ?>

    <!-- Gestion locative -->
    <div class="sidebar-title">Gestion locative</div>

    <a
        href="/ImmoGestion/locations/index.php"
        class="<?= lienActif('/ImmoGestion/locations/index.php') ?>"
    >
        📝 Locations
    </a>

    <a
        href="/ImmoGestion/paiements/index.php"
        class="<?= lienActif('/ImmoGestion/paiements/index.php') ?>"
    >
        💰 Paiements
    </a>

    <a
        href="/ImmoGestion/paiements/soldes.php"
        class="<?= lienActif('/ImmoGestion/paiements/soldes.php') ?>"
    >
        📊 Suivi des loyers
    </a>

    <a
        href="/ImmoGestion/travaux/index.php"
        class="<?= lienActif('/ImmoGestion/travaux/index.php') ?>"
    >
        🔧 Travaux
    </a>

    <!-- Administration -->
    <?php if (estSuperAdmin()): ?>

        <div class="sidebar-title">Administration</div>

        <a
            href="/ImmoGestion/utilisateurs/index.php"
            class="<?= lienActif('/ImmoGestion/utilisateurs/index.php') ?>"
        >
            ⚙️ Utilisateurs
        </a>

        <a
            href="/ImmoGestion/corbeille/index.php"
            class="<?= lienActif('/ImmoGestion/corbeille/index.php') ?>"
        >
            🗑️ Corbeille
        </a>

    <?php endif; ?>

    <!-- Mon compte -->
    <div class="sidebar-title">Mon compte</div>

    <a
        href="/ImmoGestion/profil/index.php"
        class="<?= lienActif('/ImmoGestion/profil/index.php') ?>"
    >
        👤 Mon profil
    </a>

</aside>

<div class="sidebar-overlay" id="sidebarOverlay"></div>