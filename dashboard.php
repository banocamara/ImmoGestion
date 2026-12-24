<?php

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';

exigerConnexion();

$nom = $_SESSION['nom'] ?? 'Utilisateur';

$utilisateurId = (int) $_SESSION['utilisateur_id'];
$estSuperAdmin = estSuperAdmin();

// Mois en cours
$debutMois = date('Y-m-01');
$debutMoisSuivant = date('Y-m-01', strtotime('first day of next month'));
$periodeMois = date('Y-m-01');

// Initialiser les statistiques
$nombreMaisons = 0;
$nombreAppartements = 0;
$nombreAppartementsLibres = 0;
$nombreAppartementsOccupes = 0;
$nombreLocataires = 0;
$nombreUtilisateurs = 0;

$totalPaiements = 0;
$totalPaiementsHistorique = 0;

$totalDepenses = 0;
$totalLoyersAttendus = 0;
$totalLoyersRestants = 0;

$derniersPaiements = [];

try {

    /*
     * 1. Nombre de maisons actives.
     * Exclure les maisons dans la corbeille.
     */

    if ($estSuperAdmin) {

        $stmt = $pdo->query(
            "SELECT COUNT(*)
             FROM maisons
             WHERE actif = 1
               AND supprime_le IS NULL"
        );

    } else {

        $stmt = $pdo->prepare(
            "SELECT COUNT(DISTINCT m.id)
             FROM maisons m

             INNER JOIN affectations_admins aa
                ON aa.maison_id = m.id

             WHERE m.actif = 1
               AND m.supprime_le IS NULL
               AND aa.utilisateur_id = :utilisateur_id"
        );

        $stmt->execute([
            ':utilisateur_id' => $utilisateurId
        ]);

    }

    $nombreMaisons = (int) $stmt->fetchColumn();


    /*
     * 2. Nombre d'appartements actifs.
     */

    if ($estSuperAdmin) {

        $stmt = $pdo->query(
            "SELECT COUNT(*)
             FROM appartements a

             INNER JOIN maisons m
                ON a.maison_id = m.id

             WHERE a.actif = 1
               AND a.supprime_le IS NULL
               AND m.supprime_le IS NULL"
        );

    } else {

        $stmt = $pdo->prepare(
            "SELECT COUNT(DISTINCT a.id)
             FROM appartements a

             INNER JOIN maisons m
                ON a.maison_id = m.id

             INNER JOIN affectations_admins aa
                ON aa.maison_id = m.id

             WHERE a.actif = 1
               AND a.supprime_le IS NULL
               AND m.actif = 1
               AND m.supprime_le IS NULL
               AND aa.utilisateur_id = :utilisateur_id"
        );

        $stmt->execute([
            ':utilisateur_id' => $utilisateurId
        ]);

    }

    $nombreAppartements = (int) $stmt->fetchColumn();


    /*
     * 3. Appartements libres.
     */

    if ($estSuperAdmin) {

        $stmt = $pdo->query(
            "SELECT COUNT(*)
             FROM appartements a

             INNER JOIN maisons m
                ON a.maison_id = m.id

             WHERE a.actif = 1
               AND a.statut = 'libre'
               AND a.supprime_le IS NULL
               AND m.supprime_le IS NULL"
        );

    } else {

        $stmt = $pdo->prepare(
            "SELECT COUNT(DISTINCT a.id)
             FROM appartements a

             INNER JOIN maisons m
                ON a.maison_id = m.id

             INNER JOIN affectations_admins aa
                ON aa.maison_id = m.id

             WHERE a.actif = 1
               AND a.statut = 'libre'
               AND a.supprime_le IS NULL
               AND m.actif = 1
               AND m.supprime_le IS NULL
               AND aa.utilisateur_id = :utilisateur_id"
        );

        $stmt->execute([
            ':utilisateur_id' => $utilisateurId
        ]);

    }

    $nombreAppartementsLibres = (int) $stmt->fetchColumn();


    /*
     * 4. Appartements occupés.
     */

    if ($estSuperAdmin) {

        $stmt = $pdo->query(
            "SELECT COUNT(*)
             FROM appartements a

             INNER JOIN maisons m
                ON a.maison_id = m.id

             WHERE a.actif = 1
               AND a.statut = 'occupe'
               AND a.supprime_le IS NULL
               AND m.supprime_le IS NULL"
        );

    } else {

        $stmt = $pdo->prepare(
            "SELECT COUNT(DISTINCT a.id)
             FROM appartements a

             INNER JOIN maisons m
                ON a.maison_id = m.id

             INNER JOIN affectations_admins aa
                ON aa.maison_id = m.id

             WHERE a.actif = 1
               AND a.statut = 'occupe'
               AND a.supprime_le IS NULL
               AND m.actif = 1
               AND m.supprime_le IS NULL
               AND aa.utilisateur_id = :utilisateur_id"
        );

        $stmt->execute([
            ':utilisateur_id' => $utilisateurId
        ]);

    }

    $nombreAppartementsOccupes = (int) $stmt->fetchColumn();


    /*
    * 5. Nombre de locataires actifs.
    *
    * Exclure les locataires dont l'appartement
    * ou la maison est désactivé ou dans la corbeille.
    */

    if ($estSuperAdmin) {

        $stmt = $pdo->query(
            "SELECT COUNT(DISTINCT loc.id)

            FROM locataires loc

            INNER JOIN locations l
                ON l.locataire_id = loc.id

            INNER JOIN appartements a
                ON l.appartement_id = a.id

            INNER JOIN maisons m
                ON a.maison_id = m.id

            WHERE loc.actif = 1
            AND loc.supprime_le IS NULL
            AND l.supprime_le IS NULL
            AND l.statut = 'active'
            AND a.actif = 1
            AND a.supprime_le IS NULL
            AND m.actif = 1
            AND m.supprime_le IS NULL"
        );

    } else {

        $stmt = $pdo->prepare(
            "SELECT COUNT(DISTINCT loc.id)

            FROM locataires loc

            INNER JOIN locations l
                ON l.locataire_id = loc.id

            INNER JOIN appartements a
                ON l.appartement_id = a.id

            INNER JOIN maisons m
                ON a.maison_id = m.id

            INNER JOIN affectations_admins aa
                ON aa.maison_id = m.id

            WHERE loc.actif = 1
            AND loc.supprime_le IS NULL
            AND l.supprime_le IS NULL
            AND l.statut = 'active'
            AND a.actif = 1
            AND a.supprime_le IS NULL
            AND m.actif = 1
            AND m.supprime_le IS NULL
            AND aa.utilisateur_id = :utilisateur_id"
        );

        $stmt->execute([
            ':utilisateur_id' => $utilisateurId
        ]);

    }

    $nombreLocataires = (int) $stmt->fetchColumn();

    /*
     * 6. Nombre d'utilisateurs actifs.
     * Réservé au super-administrateur.
     */

    if ($estSuperAdmin) {

        $stmt = $pdo->query(
            "SELECT COUNT(*)
             FROM utilisateurs
             WHERE actif = 1
               AND supprime_le IS NULL"
        );

        $nombreUtilisateurs = (int) $stmt->fetchColumn();

    }


        /*
    * 7. Loyers encaissés pendant le mois en cours.
    *
    * Exclure les paiements supprimés, les locations supprimées,
    * les appartements désactivés et les maisons désactivées.
    */

    if ($estSuperAdmin) {

        $stmt = $pdo->prepare(
            "SELECT COALESCE(SUM(p.montant), 0)

            FROM paiements p

            INNER JOIN locations l
                ON p.location_id = l.id

            INNER JOIN appartements a
                ON l.appartement_id = a.id

            INNER JOIN maisons m
                ON a.maison_id = m.id

            WHERE p.statut = 'valide'
            AND p.supprime_le IS NULL

            AND l.supprime_le IS NULL

            AND a.actif = 1
            AND a.supprime_le IS NULL

            AND m.actif = 1
            AND m.supprime_le IS NULL

            AND p.date_paiement >= :debut
            AND p.date_paiement < :fin"
        );

        $stmt->execute([
            ':debut' => $debutMois,
            ':fin' => $debutMoisSuivant
        ]);

    } else {

        $stmt = $pdo->prepare(
            "SELECT COALESCE(SUM(p.montant), 0)

            FROM paiements p

            INNER JOIN locations l
                ON p.location_id = l.id

            INNER JOIN appartements a
                ON l.appartement_id = a.id

            INNER JOIN maisons m
                ON a.maison_id = m.id

            INNER JOIN affectations_admins aa
                ON aa.maison_id = m.id

            WHERE p.statut = 'valide'
            AND p.supprime_le IS NULL

            AND l.supprime_le IS NULL

            AND a.actif = 1
            AND a.supprime_le IS NULL

            AND m.actif = 1
            AND m.supprime_le IS NULL

            AND p.date_paiement >= :debut
            AND p.date_paiement < :fin

            AND aa.utilisateur_id = :utilisateur_id"
        );

        $stmt->execute([
            ':debut' => $debutMois,
            ':fin' => $debutMoisSuivant,
            ':utilisateur_id' => $utilisateurId
        ]);

    }

    $totalPaiements = (float) $stmt->fetchColumn();


    /*
     * 8. Total des loyers encaissés depuis le début.
     *
     * Tous les paiements validés sont comptabilisés,
     * quelle que soit leur date.
     *
     * Les paiements dans la corbeille sont exclus.
     */

    if ($estSuperAdmin) {

        $stmt = $pdo->query(
            "SELECT COALESCE(SUM(p.montant), 0)

             FROM paiements p

             WHERE p.statut = 'valide'
               AND p.supprime_le IS NULL"
        );

    } else {

        $stmt = $pdo->prepare(
            "SELECT COALESCE(SUM(p.montant), 0)

             FROM paiements p

             INNER JOIN locations l
                ON p.location_id = l.id

             INNER JOIN appartements a
                ON l.appartement_id = a.id

             INNER JOIN maisons m
                ON a.maison_id = m.id

             INNER JOIN affectations_admins aa
                ON aa.maison_id = m.id

             WHERE p.statut = 'valide'
               AND p.supprime_le IS NULL
               AND l.supprime_le IS NULL
               AND a.supprime_le IS NULL
               AND m.supprime_le IS NULL
               AND aa.utilisateur_id = :utilisateur_id"
        );

        $stmt->execute([
            ':utilisateur_id' => $utilisateurId
        ]);

    }

    $totalPaiementsHistorique = (float) $stmt->fetchColumn();


    /*
     * 9. Dépenses de travaux du mois en cours.
     *
     * Les travaux dans la corbeille sont exclus.
     */

    if ($estSuperAdmin) {

        $stmt = $pdo->prepare(
            "SELECT COALESCE(SUM(t.montant), 0)

             FROM travaux t

             WHERE t.supprime_le IS NULL
               AND t.date_travail >= :debut
               AND t.date_travail < :fin"
        );

        $stmt->execute([
            ':debut' => $debutMois,
            ':fin' => $debutMoisSuivant
        ]);

    } else {

        $stmt = $pdo->prepare(
            "SELECT COALESCE(SUM(t.montant), 0)

             FROM travaux t

             INNER JOIN maisons m
                ON t.maison_id = m.id

             INNER JOIN affectations_admins aa
                ON aa.maison_id = m.id

             WHERE t.supprime_le IS NULL
               AND m.supprime_le IS NULL
               AND t.date_travail >= :debut
               AND t.date_travail < :fin
               AND aa.utilisateur_id = :utilisateur_id"
        );

        $stmt->execute([
            ':debut' => $debutMois,
            ':fin' => $debutMoisSuivant,
            ':utilisateur_id' => $utilisateurId
        ]);

    }

    $totalDepenses = (float) $stmt->fetchColumn();


    /*
    * 10. Loyers attendus et loyers restants.
    *
    * Exclure les locations supprimées, les appartements
    * désactivés ou supprimés et les maisons désactivées
    * ou supprimées.
    */

    if ($estSuperAdmin) {

        $stmt = $pdo->prepare(
            "SELECT
                l.id,
                l.loyer_mensuel,

                COALESCE(
                    (
                        SELECT SUM(pp.montant_affecte)

                        FROM paiement_periodes pp

                        INNER JOIN paiements p
                            ON pp.paiement_id = p.id

                        WHERE p.location_id = l.id
                        AND p.statut = 'valide'
                        AND p.supprime_le IS NULL
                        AND pp.periode_mois = :periode
                    ),
                    0
                ) AS montant_paye

            FROM locations l

            INNER JOIN appartements a
                ON l.appartement_id = a.id

            INNER JOIN maisons m
                ON a.maison_id = m.id

            WHERE l.statut = 'active'
            AND l.supprime_le IS NULL

            AND a.actif = 1
            AND a.supprime_le IS NULL

            AND m.actif = 1
            AND m.supprime_le IS NULL

            AND l.date_debut < :fin
            AND (
                    l.date_fin IS NULL
                    OR l.date_fin >= :debut
            )"
        );

        $stmt->execute([
            ':periode' => $periodeMois,
            ':debut' => $debutMois,
            ':fin' => $debutMoisSuivant
        ]);

    } else {

        $stmt = $pdo->prepare(
            "SELECT
                l.id,
                l.loyer_mensuel,

                COALESCE(
                    (
                        SELECT SUM(pp.montant_affecte)

                        FROM paiement_periodes pp

                        INNER JOIN paiements p
                            ON pp.paiement_id = p.id

                        WHERE p.location_id = l.id
                        AND p.statut = 'valide'
                        AND p.supprime_le IS NULL
                        AND pp.periode_mois = :periode
                    ),
                    0
                ) AS montant_paye

            FROM locations l

            INNER JOIN appartements a
                ON l.appartement_id = a.id

            INNER JOIN maisons m
                ON a.maison_id = m.id

            INNER JOIN affectations_admins aa
                ON aa.maison_id = m.id

            WHERE l.statut = 'active'
            AND l.supprime_le IS NULL

            AND a.actif = 1
            AND a.supprime_le IS NULL

            AND m.actif = 1
            AND m.supprime_le IS NULL

            AND l.date_debut < :fin
            AND (
                    l.date_fin IS NULL
                    OR l.date_fin >= :debut
            )

            AND aa.utilisateur_id = :utilisateur_id"
        );

        $stmt->execute([
            ':periode' => $periodeMois,
            ':debut' => $debutMois,
            ':fin' => $debutMoisSuivant,
            ':utilisateur_id' => $utilisateurId
        ]);

    }

    $locationsActives = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($locationsActives as $location) {

        $loyer = (float) $location['loyer_mensuel'];
        $paye = (float) $location['montant_paye'];

        $totalLoyersAttendus += $loyer;

        $totalLoyersRestants += max(0, $loyer - $paye);

    }


    /*
     * 11. Derniers paiements enregistrés.
     *
     * Les paiements dans la corbeille sont exclus.
     * Les données liées aux éléments supprimés
     * de la corbeille ne sont pas affichées.
     */

    if ($estSuperAdmin) {

        $stmt = $pdo->query(
            "SELECT
                p.montant,
                p.periode_mois,
                p.date_paiement,
                p.mode_paiement,
                p.statut,

                loc.nom AS locataire_nom,
                loc.prenom AS locataire_prenom,

                a.numero AS appartement_numero,
                m.nom AS maison_nom

             FROM paiements p

             INNER JOIN locations l
                ON p.location_id = l.id

             INNER JOIN locataires loc
                ON l.locataire_id = loc.id

             INNER JOIN appartements a
                ON l.appartement_id = a.id

             INNER JOIN maisons m
                ON a.maison_id = m.id

             WHERE p.supprime_le IS NULL
               AND l.supprime_le IS NULL
               AND loc.supprime_le IS NULL
               AND a.supprime_le IS NULL
               AND m.supprime_le IS NULL

             ORDER BY p.date_paiement DESC, p.id DESC

             LIMIT 5"
        );

    } else {

        $stmt = $pdo->prepare(
            "SELECT
                p.montant,
                p.periode_mois,
                p.date_paiement,
                p.mode_paiement,
                p.statut,

                loc.nom AS locataire_nom,
                loc.prenom AS locataire_prenom,

                a.numero AS appartement_numero,
                m.nom AS maison_nom

             FROM paiements p

             INNER JOIN locations l
                ON p.location_id = l.id

             INNER JOIN locataires loc
                ON l.locataire_id = loc.id

             INNER JOIN appartements a
                ON l.appartement_id = a.id

             INNER JOIN maisons m
                ON a.maison_id = m.id

             INNER JOIN affectations_admins aa
                ON aa.maison_id = m.id

             WHERE p.supprime_le IS NULL
               AND l.supprime_le IS NULL
               AND loc.supprime_le IS NULL
               AND a.supprime_le IS NULL
               AND m.supprime_le IS NULL
               AND aa.utilisateur_id = :utilisateur_id

             ORDER BY p.date_paiement DESC, p.id DESC

             LIMIT 5"
        );

        $stmt->execute([
            ':utilisateur_id' => $utilisateurId
        ]);

    }

    $derniersPaiements = $stmt->fetchAll(PDO::FETCH_ASSOC);


} catch (PDOException $e) {

    error_log('Erreur tableau de bord ImmoGestion : ' . $e->getMessage());

    http_response_code(500);

    exit(
        'Une erreur est survenue lors du chargement du tableau de bord. '
        . 'Consultez les journaux PHP pour plus de détails.'
    );

}


// Formater les montants en MRU
function formaterMontantDashboard($montant)
{
    return number_format((float) $montant, 0, ',', ' ') . ' MRU';
}

?>

<!DOCTYPE html>
<html lang="fr">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Tableau de bord - ImmoGestion</title>

    <link rel="stylesheet" href="assets/css/style.css">

</head>

<body>

<div class="app-layout">

    <?php require_once __DIR__ . '/includes/navbar.php'; ?>

    <main class="main-content">

        <header class="topbar">

            <div style="display: flex; align-items: center; gap: 12px;">

                <button
                    type="button"
                    class="menu-toggle"
                    id="menuToggle"
                    aria-label="Ouvrir le menu"
                >
                    ☰
                </button>

                <h1>Tableau de bord</h1>

            </div>

            <div style="display: flex; align-items: center; gap: 15px; flex-wrap: wrap;">

                <div class="user-info">

                    Bonjour,

                    <strong>
                        <?= htmlspecialchars($nom, ENT_QUOTES, 'UTF-8') ?>
                    </strong>

                </div>

                <!-- Déconnexion -->

                <form
                    action="logout.php"
                    method="POST"
                    style="margin: 0;"
                >

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= htmlspecialchars(
                            $_SESSION['csrf_token'] ?? '',
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?>"
                    >

                    <button type="submit" class="btn">
                        🚪 Se déconnecter
                    </button>

                </form>

            </div>

        </header>


        <section class="page-content">

            <div class="page-heading">

                <h2>Vue d'ensemble</h2>

                <p>
                    Bienvenue dans votre espace de gestion immobilière.
                </p>

                <p>

                    <strong>Mois :</strong>

                    <?= htmlspecialchars(date('m/Y'), ENT_QUOTES, 'UTF-8') ?>

                </p>

            </div>


            <!-- Statistiques générales -->

            <div class="stats-grid">

                <article class="stat-card">

                    <div class="stat-icon">🏠</div>

                    <p>Maisons actives</p>

                    <h3><?= $nombreMaisons ?></h3>

                </article>


                <article class="stat-card">

                    <div class="stat-icon">🏢</div>

                    <p>Appartements actifs</p>

                    <h3><?= $nombreAppartements ?></h3>

                </article>


                <article class="stat-card">

                    <div class="stat-icon">🟢</div>

                    <p>Appartements libres</p>

                    <h3><?= $nombreAppartementsLibres ?></h3>

                </article>


                <article class="stat-card">

                    <div class="stat-icon">🔑</div>

                    <p>Appartements occupés</p>

                    <h3><?= $nombreAppartementsOccupes ?></h3>

                </article>


                <article class="stat-card">

                    <div class="stat-icon">👥</div>

                    <p>Locataires actifs</p>

                    <h3><?= $nombreLocataires ?></h3>

                </article>


                <?php if ($estSuperAdmin): ?>

                    <article class="stat-card">

                        <div class="stat-icon">⚙️</div>

                        <p>Utilisateurs actifs</p>

                        <h3><?= $nombreUtilisateurs ?></h3>

                    </article>

                <?php endif; ?>

            </div>


            <!-- Statistiques financières -->

            <h2 style="margin-top: 30px;">
                Finances
            </h2>

            <div class="stats-grid">

                <article class="stat-card">

                    <div class="stat-icon">💰</div>

                    <p>Loyers encaissés ce mois-ci</p>

                    <h3>
                        <?= formaterMontantDashboard($totalPaiements) ?>
                    </h3>

                </article>


                <article class="stat-card">

                    <div class="stat-icon">📈</div>

                    <p>Total encaissé depuis le début</p>

                    <h3>
                        <?= formaterMontantDashboard($totalPaiementsHistorique) ?>
                    </h3>

                </article>


                <article class="stat-card">

                    <div class="stat-icon">📋</div>

                    <p>Loyers attendus</p>

                    <h3>
                        <?= formaterMontantDashboard($totalLoyersAttendus) ?>
                    </h3>

                </article>


                <article class="stat-card">

                    <div class="stat-icon">⚠️</div>

                    <p>Loyers restant à payer</p>

                    <h3>
                        <?= formaterMontantDashboard($totalLoyersRestants) ?>
                    </h3>

                </article>


                <article class="stat-card">

                    <div class="stat-icon">🧾</div>

                    <p>Dépenses de travaux</p>

                    <h3>
                        <?= formaterMontantDashboard($totalDepenses) ?>
                    </h3>

                </article>

            </div>


            <!-- Derniers paiements -->

            <section class="panel" style="margin-top: 30px;">

                <h3>📑 Derniers paiements enregistrés</h3>

                <div class="table-responsive">

                    <table class="table">

                        <thead>

                            <tr>

                                <th>Locataire</th>
                                <th>Maison</th>
                                <th>Appartement</th>
                                <th>Période</th>
                                <th>Date de paiement</th>
                                <th>Montant</th>
                                <th>Mode</th>
                                <th>Statut</th>

                            </tr>

                        </thead>


                        <tbody>

                            <?php if (empty($derniersPaiements)): ?>

                                <tr>

                                    <td colspan="8">
                                        Aucun paiement enregistré.
                                    </td>

                                </tr>

                            <?php else: ?>

                                <?php foreach ($derniersPaiements as $paiement): ?>

                                    <tr>

                                        <td>

                                            <?= htmlspecialchars(
                                                trim(
                                                    $paiement['locataire_nom']
                                                    . ' '
                                                    . $paiement['locataire_prenom']
                                                ),
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ) ?>

                                        </td>


                                        <td>

                                            <?= htmlspecialchars(
                                                $paiement['maison_nom'],
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ) ?>

                                        </td>


                                        <td>

                                            <?= htmlspecialchars(
                                                $paiement['appartement_numero'],
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ) ?>

                                        </td>


                                        <td>

                                            <?= htmlspecialchars(
                                                $paiement['periode_mois'],
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ) ?>

                                        </td>


                                        <td>

                                            <?= htmlspecialchars(
                                                $paiement['date_paiement'],
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ) ?>

                                        </td>


                                        <td>

                                            <?= formaterMontantDashboard(
                                                $paiement['montant']
                                            ) ?>

                                        </td>


                                        <td>

                                            <?= htmlspecialchars(
                                                $paiement['mode_paiement'],
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ) ?>

                                        </td>


                                        <td>

                                            <?php if ($paiement['statut'] === 'valide'): ?>

                                                <span class="badge badge-success">
                                                    Validé
                                                </span>

                                            <?php else: ?>

                                                <span class="badge badge-secondary">
                                                    Annulé
                                                </span>

                                            <?php endif; ?>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>


                <div style="margin-top: 15px;">

                    <a href="paiements/index.php" class="btn btn-primary">
                        💰 Voir tous les paiements
                    </a>

                </div>

            </section>


            <!-- Présentation -->

            <section class="panel" style="margin-top: 25px;">

                <h3>Bienvenue sur ImmoGestion</h3>

                <p>

                    Votre application centralise la gestion des maisons,
                    des appartements, des locataires, des paiements et des travaux.

                </p>


                <p>

                    <strong>Votre rôle :</strong>

                    <?= htmlspecialchars(
                        $_SESSION['role'] ?? '',
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>

                </p>

            </section>

        </section>


        <?php require_once __DIR__ . '/includes/footer.php'; ?>

    </main>

</div>

</body>

</html>