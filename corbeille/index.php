<?php

require_once __DIR__ . '/../includes/auth.php';

exigerConnexion();
exigerSuperAdmin();

// Générer un jeton CSRF si nécessaire.
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$elements = [];
$erreur = '';

// Récupérer les messages.
$messageSucces = $_SESSION['message_succes'] ?? '';
$messageErreur = $_SESSION['message_erreur'] ?? '';

unset($_SESSION['message_succes'], $_SESSION['message_erreur']);

// Récupérer tous les éléments placés dans la corbeille.
try {

    $sql = "
        SELECT
            'maison' AS type,
            id,
            CONCAT('Maison n°', id) AS designation,
            supprime_le
        FROM maisons
        WHERE supprime_le IS NOT NULL

        UNION ALL

        SELECT
            'appartement' AS type,
            id,
            CONCAT('Appartement n°', id) AS designation,
            supprime_le
        FROM appartements
        WHERE supprime_le IS NOT NULL

        UNION ALL

        SELECT
            'locataire' AS type,
            id,
            CONCAT('Locataire n°', id) AS designation,
            supprime_le
        FROM locataires
        WHERE supprime_le IS NOT NULL

        UNION ALL

        SELECT
            'location' AS type,
            id,
            CONCAT('Location n°', id) AS designation,
            supprime_le
        FROM locations
        WHERE supprime_le IS NOT NULL

        UNION ALL

        SELECT
            'travaux' AS type,
            id,
            CONCAT('Travaux n°', id) AS designation,
            supprime_le
        FROM travaux
        WHERE supprime_le IS NOT NULL

        UNION ALL

        SELECT
            'paiement' AS type,
            id,
            CONCAT('Paiement n°', id) AS designation,
            supprime_le
        FROM paiements
        WHERE supprime_le IS NOT NULL

        UNION ALL

        SELECT
            'utilisateur' AS type,
            id,
            CONCAT('Utilisateur n°', id) AS designation,
            supprime_le
        FROM utilisateurs
        WHERE supprime_le IS NOT NULL

        ORDER BY supprime_le DESC
    ";

    $stmt = $pdo->query($sql);

    $elements = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    error_log(
        'Erreur chargement corbeille : ' . $e->getMessage()
    );

    $erreur = "Impossible de charger le contenu de la corbeille.";
}

// Calculer le nombre total d'éléments.
$totalElements = count($elements);

// Calculer le nombre d'éléments par catégorie.
$statistiques = [
    'maison' => 0,
    'appartement' => 0,
    'locataire' => 0,
    'location' => 0,
    'travaux' => 0,
    'paiement' => 0,
    'utilisateur' => 0
];

foreach ($elements as $element) {
    if (isset($statistiques[$element['type']])) {
        $statistiques[$element['type']]++;
    }
}

// Noms lisibles des catégories.
$nomsTypes = [
    'maison' => 'Maison',
    'appartement' => 'Appartement',
    'locataire' => 'Locataire',
    'location' => 'Location',
    'travaux' => 'Travaux',
    'paiement' => 'Paiement',
    'utilisateur' => 'Utilisateur'
];

require_once __DIR__ . '/../includes/header.php';

?>

<div class="app-layout">

    <?php require_once __DIR__ . '/../includes/navbar.php'; ?>

    <main class="main-content">

        <div class="topbar">

            <button
                class="menu-toggle"
                id="menuToggle"
                type="button"
                aria-label="Ouvrir le menu"
                aria-expanded="false"
            >
                ☰
            </button>

            <h1>Corbeille globale</h1>

        </div>

        <div class="page-content">

            <div class="page-heading">

                <div>

                    <h2>Gestion de la corbeille</h2>

                    <p>
                        Consultez, restaurez ou supprimez définitivement
                        les éléments retirés des différents modules.
                    </p>

                </div>

                <a
                    href="/ImmoGestion/dashboard.php"
                    class="btn btn-secondary"
                >
                    ← Retour au tableau de bord
                </a>

            </div>

            <?php if ($messageSucces !== ''): ?>

                <div class="alert alert-success">
                    <?= htmlspecialchars(
                        $messageSucces,
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>
                </div>

            <?php endif; ?>

            <?php if ($messageErreur !== ''): ?>

                <div class="alert alert-danger">
                    <?= htmlspecialchars(
                        $messageErreur,
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>
                </div>

            <?php endif; ?>

            <?php if ($erreur !== ''): ?>

                <div class="alert alert-danger">
                    <?= htmlspecialchars(
                        $erreur,
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>
                </div>

            <?php else: ?>

                <!-- Statistiques -->

                <div style="
                    display: grid;
                    grid-template-columns: repeat(
                        auto-fit,
                        minmax(150px, 1fr)
                    );
                    gap: 15px;
                    margin-bottom: 25px;
                ">

                    <div class="panel">
                        <h3>Total dans la corbeille</h3>

                        <p style="font-size: 28px; font-weight: bold;">
                            <?= $totalElements ?>
                        </p>
                    </div>

                    <?php foreach ($statistiques as $type => $nombre): ?>

                        <div class="panel">

                            <h3>
                                <?= htmlspecialchars(
                                    $nomsTypes[$type],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>s
                            </h3>

                            <p style="font-size: 28px; font-weight: bold;">
                                <?= $nombre ?>
                            </p>

                        </div>

                    <?php endforeach; ?>

                </div>

                <!-- Liste des éléments -->

                <div class="panel">

                    <div style="
                        display: flex;
                        justify-content: space-between;
                        align-items: center;
                        flex-wrap: wrap;
                        gap: 10px;
                        margin-bottom: 20px;
                    ">

                        <h3>Éléments supprimés</h3>

                        <span>
                            <?= $totalElements ?> élément(s)
                        </span>

                    </div>

                    <?php if (empty($elements)): ?>

                        <div style="
                            text-align: center;
                            padding: 35px 15px;
                        ">

                            <p style="font-size: 40px;">
                                🗑️
                            </p>

                            <h3>La corbeille est vide</h3>

                            <p>
                                Aucun élément n'a été placé dans la corbeille
                                pour le moment.
                            </p>

                        </div>

                    <?php else: ?>

                        <div style="overflow-x: auto;">

                            <table class="table">

                                <thead>

                                    <tr>
                                        <th>Type</th>
                                        <th>Identifiant</th>
                                        <th>Désignation</th>
                                        <th>Date de suppression</th>
                                        <th>Actions</th>
                                    </tr>

                                </thead>

                                <tbody>

                                    <?php foreach ($elements as $element): ?>

                                        <tr>

                                            <td>

                                                <span class="badge badge-secondary">
                                                    <?= htmlspecialchars(
                                                        $nomsTypes[$element['type']],
                                                        ENT_QUOTES,
                                                        'UTF-8'
                                                    ) ?>
                                                </span>

                                            </td>

                                            <td>
                                                #<?= (int) $element['id'] ?>
                                            </td>

                                            <td>
                                                <?= htmlspecialchars(
                                                    $element['designation'],
                                                    ENT_QUOTES,
                                                    'UTF-8'
                                                ) ?>
                                            </td>

                                            <td>
                                                <?= date(
                                                    'd/m/Y à H:i',
                                                    strtotime($element['supprime_le'])
                                                ) ?>
                                            </td>

                                            <td>

                                                <div style="
                                                    display: flex;
                                                    gap: 6px;
                                                    flex-wrap: wrap;
                                                ">

                                                    <!-- Restaurer -->

                                                    <form
                                                        method="POST"
                                                        action="/ImmoGestion/corbeille/restaurer.php"
                                                        onsubmit="return confirm('Voulez-vous vraiment restaurer cet élément ?');"
                                                    >

                                                        <input
                                                            type="hidden"
                                                            name="csrf_token"
                                                            value="<?= htmlspecialchars(
                                                                $_SESSION['csrf_token'],
                                                                ENT_QUOTES,
                                                                'UTF-8'
                                                            ) ?>"
                                                        >

                                                        <input
                                                            type="hidden"
                                                            name="type"
                                                            value="<?= htmlspecialchars(
                                                                $element['type'],
                                                                ENT_QUOTES,
                                                                'UTF-8'
                                                            ) ?>"
                                                        >

                                                        <input
                                                            type="hidden"
                                                            name="id"
                                                            value="<?= (int) $element['id'] ?>"
                                                        >

                                                        <button
                                                            type="submit"
                                                            class="btn btn-primary btn-sm"
                                                        >
                                                            ↩️ Restaurer
                                                        </button>

                                                    </form>

                                                    <!-- Suppression définitive -->

                                                    <form
                                                        method="POST"
                                                        action="/ImmoGestion/corbeille/supprimer_definitivement.php"
                                                        onsubmit="return confirm('ATTENTION : cette action est définitive. Voulez-vous continuer ?');"
                                                    >

                                                        <input
                                                            type="hidden"
                                                            name="csrf_token"
                                                            value="<?= htmlspecialchars(
                                                                $_SESSION['csrf_token'],
                                                                ENT_QUOTES,
                                                                'UTF-8'
                                                            ) ?>"
                                                        >

                                                        <input
                                                            type="hidden"
                                                            name="type"
                                                            value="<?= htmlspecialchars(
                                                                $element['type'],
                                                                ENT_QUOTES,
                                                                'UTF-8'
                                                            ) ?>"
                                                        >

                                                        <input
                                                            type="hidden"
                                                            name="id"
                                                            value="<?= (int) $element['id'] ?>"
                                                        >

                                                        <button
                                                            type="submit"
                                                            class="btn btn-danger btn-sm"
                                                        >
                                                            Supprimer définitivement
                                                        </button>

                                                    </form>

                                                </div>

                                            </td>

                                        </tr>

                                    <?php endforeach; ?>

                                </tbody>

                            </table>

                        </div>

                    <?php endif; ?>

                </div>

            <?php endif; ?>

        </div>

        <?php require_once __DIR__ . '/../includes/footer.php'; ?>

    </main>

</div>