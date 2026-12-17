<?php

require_once __DIR__ . '/../includes/auth.php';

exigerSuperAdmin();

// Créer un jeton CSRF si nécessaire.
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Récupérer les maisons qui ne sont pas dans la corbeille.
$requete = $pdo->query("
    SELECT
        m.id,
        m.nom,
        m.adresse,
        m.ville,
        m.description,
        m.actif,
        m.statut,
        (
            SELECT COUNT(*)
            FROM appartements a
            WHERE a.maison_id = m.id
              AND a.supprime_le IS NULL
        ) AS nombre_appartements
    FROM maisons m
    WHERE m.supprime_le IS NULL
    ORDER BY m.id DESC
");

$maisons = $requete->fetchAll(PDO::FETCH_ASSOC);

// Récupérer les messages.
$message = $_SESSION['message'] ?? '';
$messageSucces = $_SESSION['message_succes'] ?? '';
$messageErreur = $_SESSION['message_erreur'] ?? '';

unset(
    $_SESSION['message'],
    $_SESSION['message_succes'],
    $_SESSION['message_erreur']
);

function echapper($valeur): string
{
    return htmlspecialchars(
        (string) ($valeur ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

$titrePage = 'Maisons - ImmoGestion';

require_once __DIR__ . '/../includes/header.php';

?>

<div class="app-layout">

    <?php require_once __DIR__ . '/../includes/navbar.php'; ?>

    <main class="main-content">

        <header class="topbar">

            <button
                class="menu-toggle"
                id="menuToggle"
                type="button"
                aria-label="Ouvrir le menu"
                aria-expanded="false"
            >
                ☰
            </button>

            <h1>Gestion des maisons</h1>

            <div class="user-info">
                <?= echapper($_SESSION['nom'] ?? '') ?>
            </div>

        </header>

        <section class="page-content">

            <div class="page-heading">

                <h2>Liste des maisons</h2>

                <p>
                    Consultez et gérez les biens immobiliers.
                </p>

            </div>

            <?php if ($message !== ''): ?>
                <div class="panel" role="status">
                    <?= echapper($message) ?>
                </div>
            <?php endif; ?>

            <?php if ($messageSucces !== ''): ?>
                <div class="alert alert-success">
                    <?= echapper($messageSucces) ?>
                </div>
            <?php endif; ?>

            <?php if ($messageErreur !== ''): ?>
                <div class="alert alert-danger">
                    <?= echapper($messageErreur) ?>
                </div>
            <?php endif; ?>

            <div style="margin-bottom: 20px;">

                <a href="ajouter.php" class="btn btn-primary">
                    ➕ Ajouter une maison
                </a>

            </div>

            <section class="panel">

                <?php if (empty($maisons)): ?>

                    <p>Aucune maison n'a encore été enregistrée.</p>

                <?php else: ?>

                    <div class="table-responsive">

                        <table class="table">

                            <thead>

                                <tr>
                                    <th>ID</th>
                                    <th>Nom</th>
                                    <th>Adresse</th>
                                    <th>Ville</th>
                                    <th>Actif</th>
                                    <th>Statut</th>
                                    <th>Actions</th>
                                </tr>

                            </thead>

                            <tbody>

                                <?php foreach ($maisons as $maison): ?>

                                    <tr>

                                        <td>
                                            <?= (int) $maison['id'] ?>
                                        </td>

                                        <td>
                                            <?= echapper($maison['nom']) ?>
                                        </td>

                                        <td>
                                            <?= echapper($maison['adresse']) ?>
                                        </td>

                                        <td>
                                            <?= echapper($maison['ville']) ?>
                                        </td>

                                        <td>

                                            <?php if ((int) $maison['actif'] === 1): ?>

                                                <span class="badge badge-success">
                                                    Oui
                                                </span>

                                            <?php else: ?>

                                                <span class="badge badge-secondary">
                                                    Non
                                                </span>

                                            <?php endif; ?>

                                        </td>

                                        <td>
                                            <?= echapper($maison['statut']) ?>
                                        </td>

                                        <td>

                                            <a
                                                href="modifier.php?id=<?= (int) $maison['id'] ?>"
                                                class="btn btn-secondary btn-sm"
                                            >
                                                ✏️ Modifier
                                            </a>

                                            <?php if ((int) $maison['actif'] === 1): ?>

                                                <form
                                                    action="desactiver.php"
                                                    method="POST"
                                                    style="display: inline;"
                                                    onsubmit="return confirm('Voulez-vous vraiment désactiver cette maison ?');"
                                                >

                                                    <input
                                                        type="hidden"
                                                        name="id"
                                                        value="<?= (int) $maison['id'] ?>"
                                                    >

                                                    <input
                                                        type="hidden"
                                                        name="csrf_token"
                                                        value="<?= echapper($_SESSION['csrf_token']) ?>"
                                                    >

                                                    <button
                                                        type="submit"
                                                        class="btn btn-danger btn-sm"
                                                    >
                                                        🚫 Désactiver
                                                    </button>

                                                </form>

                                            <?php else: ?>

                                                <span class="badge badge-secondary">
                                                    Désactivée
                                                </span>

                                            <?php endif; ?>

                                            <?php if ((int) $maison['nombre_appartements'] === 0): ?>

                                                <form
                                                    action="mettre_corbeille.php"
                                                    method="POST"
                                                    style="display: inline;"
                                                    onsubmit="return confirm('Voulez-vous vraiment placer cette maison dans la corbeille ?');"
                                                >

                                                    <input
                                                        type="hidden"
                                                        name="id"
                                                        value="<?= (int) $maison['id'] ?>"
                                                    >

                                                    <input
                                                        type="hidden"
                                                        name="csrf_token"
                                                        value="<?= echapper($_SESSION['csrf_token']) ?>"
                                                    >

                                                    <button
                                                        type="submit"
                                                        class="btn btn-danger btn-sm"
                                                    >
                                                        🗑️ Corbeille
                                                    </button>

                                                </form>

                                            <?php else: ?>

                                                <span
                                                    class="badge badge-secondary"
                                                    title="Placez d'abord les appartements de cette maison dans la corbeille."
                                                >
                                                    Appartements à traiter
                                                </span>

                                            <?php endif; ?>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                <?php endif; ?>

            </section>

            <p style="margin-top: 20px;">

                <a href="../dashboard.php">
                    ← Retour au tableau de bord
                </a>

            </p>

        </section>

        <?php require_once __DIR__ . '/../includes/footer.php'; ?>

    </main>

</div>