<?php

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

exigerConnexion();

$utilisateurId = (int) $_SESSION['utilisateur_id'];
$estSuperAdmin = estSuperAdmin();

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

$erreurs = [];

$locationId = '';
$montant = '';
$periodesSelectionnees = [];
$datePaiement = date('Y-m-d\TH:i');
$modePaiement = 'especes';
$reference = '';
$commentaire = '';

$modesPaiement = [
    'especes' => 'Espèces',
    'virement' => 'Virement bancaire',
    'mobile_money' => 'Mobile Money (Bankily)',
    'autre' => 'Autre'
];

/*
|--------------------------------------------------------------------------
| Récupérer les locations accessibles à l'utilisateur
|--------------------------------------------------------------------------
*/

try {

    $sqlLocations = "
        SELECT
            l.id,
            l.loyer_mensuel,
            l.date_debut,
            l.date_fin,
            loc.nom AS nom_locataire,
            loc.prenom AS prenom_locataire,
            a.numero AS numero_appartement,
            m.nom AS nom_maison
        FROM locations l

        INNER JOIN locataires loc
            ON loc.id = l.locataire_id

        INNER JOIN appartements a
            ON a.id = l.appartement_id

        INNER JOIN maisons m
            ON m.id = a.maison_id

        WHERE l.statut = 'active'
        AND l.supprime_le IS NULL
        AND loc.actif = 1
        AND loc.supprime_le IS NULL
        AND a.actif = 1
        AND a.supprime_le IS NULL
        AND m.actif = 1
        AND m.supprime_le IS NULL
    ";

    $parametresLocations = [];

    if (!$estSuperAdmin) {

        $sqlLocations .= "
            AND EXISTS (
                SELECT 1
                FROM affectations_admins aa
                WHERE aa.maison_id = m.id
                  AND aa.utilisateur_id = :utilisateur_id
            )
        ";

        $parametresLocations['utilisateur_id'] = $utilisateurId;
    }

    $sqlLocations .= "
        ORDER BY m.nom ASC, a.numero ASC, loc.nom ASC
    ";

    $requeteLocations = $pdo->prepare($sqlLocations);

    $requeteLocations->execute($parametresLocations);

    $locations = $requeteLocations->fetchAll(PDO::FETCH_ASSOC);

    /*
    |--------------------------------------------------------------------------
    | Récupérer les montants déjà payés par période
    |--------------------------------------------------------------------------
    */

    $sqlPaiementsExistants = "
        SELECT
            p.location_id,
            pp.periode_mois,
            SUM(pp.montant_affecte) AS montant_paye

        FROM paiements p

        INNER JOIN paiement_periodes pp
            ON pp.paiement_id = p.id

        INNER JOIN locations l
            ON l.id = p.location_id

        INNER JOIN appartements a
            ON a.id = l.appartement_id

        INNER JOIN maisons m
            ON m.id = a.maison_id

        WHERE p.statut = 'valide'
    ";

    $parametresPaiements = [];

    if (!$estSuperAdmin) {

        $sqlPaiementsExistants .= "
            AND EXISTS (
                SELECT 1
                FROM affectations_admins aa
                WHERE aa.maison_id = m.id
                  AND aa.utilisateur_id = :utilisateur_id
            )
        ";

        $parametresPaiements['utilisateur_id'] = $utilisateurId;
    }

    $sqlPaiementsExistants .= "
        GROUP BY
            p.location_id,
            pp.periode_mois
    ";

    $requetePaiementsExistants = $pdo->prepare(
        $sqlPaiementsExistants
    );

    $requetePaiementsExistants->execute(
        $parametresPaiements
    );

    $paiementsExistants = $requetePaiementsExistants->fetchAll(
        PDO::FETCH_ASSOC
    );

    $paiementsParLocation = [];

    foreach ($paiementsExistants as $paiementExistant) {

        $idLocation = (int) $paiementExistant['location_id'];

        $periode = substr(
            $paiementExistant['periode_mois'],
            0,
            7
        );

        $paiementsParLocation[$idLocation][$periode] =
            (float) $paiementExistant['montant_paye'];
    }

} catch (PDOException $e) {

    error_log(
        'Erreur de chargement des données de paiement : '
        . $e->getMessage()
    );

    http_response_code(500);

    exit('Impossible de charger les données de paiement.');

}

/*
|--------------------------------------------------------------------------
| Traitement du formulaire
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $locationId = trim($_POST['location_id'] ?? '');

    $montant = trim($_POST['montant'] ?? '');

    $periodesSelectionnees = $_POST['periodes'] ?? [];

    $datePaiement = trim($_POST['date_paiement'] ?? '');

    $modePaiement = trim($_POST['mode_paiement'] ?? '');

    $reference = trim($_POST['reference'] ?? '');

    $commentaire = trim($_POST['commentaire'] ?? '');

    /*
    |--------------------------------------------------------------------------
    | Vérification CSRF
    |--------------------------------------------------------------------------
    */

    $tokenRecu = $_POST['csrf_token'] ?? '';

    if (
        !is_string($tokenRecu)
        || !hash_equals($csrfToken, $tokenRecu)
    ) {

        $erreurs[] = 'Votre session de formulaire a expiré. Rechargez la page et réessayez.';

    }

    /*
    |--------------------------------------------------------------------------
    | Vérification de la location
    |--------------------------------------------------------------------------
    */

    if (
        $locationId === ''
        || !ctype_digit($locationId)
        || (int) $locationId <= 0
    ) {

        $erreurs[] = 'Veuillez sélectionner une location valide.';

    }

    /*
    |--------------------------------------------------------------------------
    | Vérification des périodes sélectionnées
    |--------------------------------------------------------------------------
    */

    if (
        !is_array($periodesSelectionnees)
        || empty($periodesSelectionnees)
    ) {

        $erreurs[] = 'Veuillez sélectionner au moins un mois à régler.';

    } else {

        $periodesValides = [];

        foreach ($periodesSelectionnees as $periode) {

            if (
                !is_string($periode)
                || !preg_match('/^(\d{4})-(\d{2})$/', $periode, $matches)
                || !checkdate(
                    (int) $matches[2],
                    1,
                    (int) $matches[1]
                )
            ) {

                $erreurs[] = 'Une des périodes sélectionnées est invalide.';

                break;
            }

            $periodesValides[] = $periode;
        }

        $periodesSelectionnees = array_values(
            array_unique($periodesValides)
        );

        sort($periodesSelectionnees);
    }

    /*
    |--------------------------------------------------------------------------
    | Vérification du montant
    |--------------------------------------------------------------------------
    */

    if (
        $montant === ''
        || !preg_match('/^\d{1,10}(\.\d{1,2})?$/', $montant)
        || (float) $montant <= 0
    ) {

        $erreurs[] = 'Le montant doit être un nombre positif avec deux décimales maximum.';

    } elseif (
        strlen($montant) > 20
    ) {

        $erreurs[] = 'Le montant saisi est trop grand.';

    }

    /*
    |--------------------------------------------------------------------------
    | Vérification de la date
    |--------------------------------------------------------------------------
    */

    $dateValide = false;

    if (
        preg_match(
            '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/',
            $datePaiement
        )
    ) {

        $dateObjet = DateTime::createFromFormat(
            '!Y-m-d\TH:i',
            $datePaiement
        );

        $dateValide = $dateObjet !== false
            && $dateObjet->format('Y-m-d\TH:i') === $datePaiement;

    }

    if (!$dateValide) {

        $erreurs[] = 'Veuillez saisir une date et une heure de paiement valides.';

    }

    /*
    |--------------------------------------------------------------------------
    | Vérification du mode de paiement
    |--------------------------------------------------------------------------
    */

    if (!array_key_exists($modePaiement, $modesPaiement)) {

        $erreurs[] = 'Veuillez sélectionner un mode de paiement valide.';

    }

    /*
    |--------------------------------------------------------------------------
    | Vérification de la référence
    |--------------------------------------------------------------------------
    */

    if (strlen($reference) > 100) {

        $erreurs[] = 'La référence ne doit pas dépasser 100 caractères.';

    }

    /*
    |--------------------------------------------------------------------------
    | Vérification du commentaire
    |--------------------------------------------------------------------------
    */

    if (strlen($commentaire) > 5000) {

        $erreurs[] = 'Le commentaire ne doit pas dépasser 5 000 caractères.';

    }

    /*
    |--------------------------------------------------------------------------
    | Enregistrement du paiement
    |--------------------------------------------------------------------------
    */

    if (empty($erreurs)) {

        try {

            $pdo->beginTransaction();

            /*
            |--------------------------------------------------------------------------
            | Vérifier la location et les autorisations
            |--------------------------------------------------------------------------
            */

            $sqlVerification = "
                SELECT
                    l.id,
                    l.loyer_mensuel,
                    l.date_debut,
                    l.date_fin,
                    l.statut,
                    a.maison_id

                FROM locations l

                INNER JOIN locataires loc
                    ON loc.id = l.locataire_id

                INNER JOIN appartements a
                    ON a.id = l.appartement_id

                INNER JOIN maisons m
                    ON m.id = a.maison_id

                WHERE l.id = :location_id
                AND l.statut = 'active'
                AND l.supprime_le IS NULL

                AND loc.actif = 1
                AND loc.supprime_le IS NULL

                AND a.actif = 1
                AND a.supprime_le IS NULL

                AND m.actif = 1
                AND m.supprime_le IS NULL
            ";

            $parametresVerification = [
                'location_id' => (int) $locationId
            ];

            if (!$estSuperAdmin) {

                $sqlVerification .= "
                    AND EXISTS (
                        SELECT 1
                        FROM affectations_admins aa
                        WHERE aa.maison_id = m.id
                          AND aa.utilisateur_id = :utilisateur_id
                    )
                ";

                $parametresVerification['utilisateur_id'] =
                    $utilisateurId;
            }

            $sqlVerification .= " FOR UPDATE";

            $requeteVerification = $pdo->prepare(
                $sqlVerification
            );

            $requeteVerification->execute(
                $parametresVerification
            );

            $location = $requeteVerification->fetch(
                PDO::FETCH_ASSOC
            );

            if (!$location) {

                throw new RuntimeException(
                    'Cette location est introuvable, inactive ou vous n’êtes pas autorisé à y enregistrer un paiement.'
                );

            }

            /*
            |--------------------------------------------------------------------------
            | Vérifier les périodes et calculer les montants disponibles
            |--------------------------------------------------------------------------
            */

            $loyerMensuelCentimes = (int) round(
                (float) $location['loyer_mensuel'] * 100
            );

            $capacitesPeriodes = [];

            $totalDisponibleCentimes = 0;

            $dateDebut = new DateTime(
                $location['date_debut']
            );

            $dateFin = $location['date_fin'] !== null
                ? new DateTime($location['date_fin'])
                : null;

            foreach ($periodesSelectionnees as $periode) {

                $premierJour = new DateTime(
                    $periode . '-01'
                );

                $dernierJour = clone $premierJour;

                $dernierJour->modify('last day of this month');

                /*
                 * Vérifier que le mois correspond à la période
                 * réelle de la location.
                 */

                if (
                    $dernierJour < $dateDebut
                    || (
                        $dateFin !== null
                        && $premierJour > $dateFin
                    )
                ) {

                    throw new RuntimeException(
                        'La période ' . $periode . ' ne correspond pas aux dates de cette location.'
                    );

                }

                /*
                 * Récupérer les paiements déjà affectés à ce mois.
                 */

                $sqlMontantDejaPaye = "
                    SELECT
                        COALESCE(SUM(pp.montant_affecte), 0)

                    FROM paiement_periodes pp

                    INNER JOIN paiements p
                        ON p.id = pp.paiement_id

                    WHERE p.location_id = :location_id
                      AND pp.periode_mois = :periode_mois
                      AND p.statut = 'valide'
                ";

                $requeteMontantDejaPaye = $pdo->prepare(
                    $sqlMontantDejaPaye
                );

                $requeteMontantDejaPaye->execute([
                    'location_id' => (int) $locationId,
                    'periode_mois' => $periode . '-01'
                ]);

                $montantDejaPayeCentimes = (int) round(
                    (float) $requeteMontantDejaPaye->fetchColumn() * 100
                );

                $resteCentimes = max(
                    0,
                    $loyerMensuelCentimes - $montantDejaPayeCentimes
                );

                $capacitesPeriodes[$periode] = $resteCentimes;

                $totalDisponibleCentimes += $resteCentimes;
            }

            /*
            |--------------------------------------------------------------------------
            | Vérifier le montant reçu
            |--------------------------------------------------------------------------
            */

            $montantCentimes = (int) round(
                (float) $montant * 100
            );

            if ($montantCentimes <= 0) {

                throw new RuntimeException(
                    'Le montant du paiement est invalide.'
                );

            }

            if ($totalDisponibleCentimes <= 0) {

                throw new RuntimeException(
                    'Les mois sélectionnés sont déjà entièrement payés.'
                );

            }

            if ($montantCentimes > $totalDisponibleCentimes) {

                throw new RuntimeException(
                    'Le montant saisi dépasse le total restant dû pour les mois sélectionnés.'
                );

            }

            /*
            |--------------------------------------------------------------------------
            | Répartir le paiement entre les différentes périodes
            |--------------------------------------------------------------------------
            */

            $repartition = [];

            $montantRestantCentimes = $montantCentimes;

            foreach ($capacitesPeriodes as $periode => $capaciteCentimes) {

                if ($montantRestantCentimes <= 0) {
                    break;
                }

                if ($capaciteCentimes <= 0) {
                    continue;
                }

                $montantAffecteCentimes = min(
                    $montantRestantCentimes,
                    $capaciteCentimes
                );

                $repartition[$periode] = $montantAffecteCentimes;

                $montantRestantCentimes -= $montantAffecteCentimes;
            }

            if ($montantRestantCentimes > 0) {

                throw new RuntimeException(
                    'Impossible de répartir correctement le montant entre les périodes sélectionnées.'
                );

            }

            /*
            |--------------------------------------------------------------------------
            | Insérer le paiement principal
            |--------------------------------------------------------------------------
            |
            | On conserve periode_mois temporairement pour assurer
            | la compatibilité avec les anciens fichiers PHP.
            |
            */

            $premierePeriode = $periodesSelectionnees[0];

            $sqlInsertion = "
                INSERT INTO paiements (
                    location_id,
                    enregistre_par,
                    montant,
                    periode_mois,
                    date_paiement,
                    mode_paiement,
                    reference,
                    statut,
                    commentaire
                ) VALUES (
                    :location_id,
                    :enregistre_par,
                    :montant,
                    :periode_mois,
                    :date_paiement,
                    :mode_paiement,
                    :reference,
                    'valide',
                    :commentaire
                )
            ";

            $requeteInsertion = $pdo->prepare(
                $sqlInsertion
            );

            $requeteInsertion->execute([
                'location_id' => (int) $locationId,
                'enregistre_par' => $utilisateurId,
                'montant' => number_format(
                    $montantCentimes / 100,
                    2,
                    '.',
                    ''
                ),
                'periode_mois' => $premierePeriode . '-01',
                'date_paiement' => str_replace(
                    'T',
                    ' ',
                    $datePaiement
                ) . ':00',
                'mode_paiement' => $modePaiement,
                'reference' => $reference !== ''
                    ? $reference
                    : null,
                'commentaire' => $commentaire !== ''
                    ? $commentaire
                    : null
            ]);

            $paiementId = (int) $pdo->lastInsertId();

            /*
            |--------------------------------------------------------------------------
            | Insérer les périodes associées au paiement
            |--------------------------------------------------------------------------
            */

            $sqlInsertionPeriode = "
                INSERT INTO paiement_periodes (
                    paiement_id,
                    periode_mois,
                    montant_affecte
                ) VALUES (
                    :paiement_id,
                    :periode_mois,
                    :montant_affecte
                )
            ";

            $requeteInsertionPeriode = $pdo->prepare(
                $sqlInsertionPeriode
            );

            foreach ($repartition as $periode => $montantAffecteCentimes) {

                $requeteInsertionPeriode->execute([
                    'paiement_id' => $paiementId,
                    'periode_mois' => $periode . '-01',
                    'montant_affecte' => number_format(
                        $montantAffecteCentimes / 100,
                        2,
                        '.',
                        ''
                    )
                ]);

            }

            /*
            |--------------------------------------------------------------------------
            | Valider la transaction
            |--------------------------------------------------------------------------
            */


            /*
             * CONTRÔLE D'INTÉGRITÉ AVANT VALIDATION :
             * les lignes réellement enregistrées doivent correspondre
             * exactement à la répartition calculée par cette requête.
             */
            $requeteControleAffectations = $pdo->prepare("
                SELECT periode_mois, montant_affecte
                FROM paiement_periodes
                WHERE paiement_id = :paiement_id
                ORDER BY periode_mois ASC
            ");
            $requeteControleAffectations->execute([
                'paiement_id' => $paiementId
            ]);
            $affectationsEnBase = $requeteControleAffectations->fetchAll(PDO::FETCH_ASSOC);

            $affectationsAttendues = [];
            foreach ($repartition as $periodeAttendue => $montantAttenduCentimes) {
                $affectationsAttendues[$periodeAttendue . '-01'] = number_format(
                    $montantAttenduCentimes / 100,
                    2,
                    '.',
                    ''
                );
            }

            $affectationsReelles = [];
            foreach ($affectationsEnBase as $affectationReelle) {
                $affectationsReelles[$affectationReelle['periode_mois']] = number_format(
                    (float) $affectationReelle['montant_affecte'],
                    2,
                    '.',
                    ''
                );
            }

            ksort($affectationsAttendues);
            ksort($affectationsReelles);

            $sommeAffecteeCentimes = 0;
            foreach ($affectationsEnBase as $affectationReelle) {
                $sommeAffecteeCentimes += (int) round(
                    (float) $affectationReelle['montant_affecte'] * 100
                );
            }

            if (
                $affectationsReelles !== $affectationsAttendues
                || $sommeAffecteeCentimes !== $montantCentimes
            ) {
                throw new RuntimeException(
                    'Contrôle de sécurité : les affectations enregistrées ne correspondent pas exactement au paiement. '
                    . 'La transaction a été annulée.'
                );
            }

            $pdo->commit();

            $_SESSION['message_succes'] =
                'Le paiement de '
                . number_format($montantCentimes / 100, 2, ',', ' ')
                . ' MRU a été enregistré avec succès.';

            header('Location: /ImmoGestion/paiements/index.php');

            exit;

        } catch (RuntimeException $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $erreurs[] = $e->getMessage();

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log(
                'Erreur lors de l’enregistrement d’un paiement : '
                . $e->getMessage()
            );

            $erreurs[] =
                'Une erreur est survenue pendant l’enregistrement du paiement. Vérifiez les informations et réessayez.';

        }

    }

}

/*
|--------------------------------------------------------------------------
| Fonction d'échappement HTML
|--------------------------------------------------------------------------
*/

function echapperPaiement($valeur): string
{
    return htmlspecialchars(
        (string) $valeur,
        ENT_QUOTES,
        'UTF-8'
    );
}

?>

<?php require_once __DIR__ . '/../includes/header.php'; ?>
<?php require_once __DIR__ . '/../includes/navbar.php'; ?>

<div class="app-layout">

    <main class="main-content">

        <div class="page-content">

            <div class="topbar">

                <div>
                    <h1>Enregistrer un paiement</h1>
                    <p>Enregistrez un règlement de loyer.</p>
                </div>

                <a
                    href="/ImmoGestion/paiements/index.php"
                    class="btn btn-secondary"
                >
                    Retour aux paiements
                </a>

            </div>

            <?php if (!empty($erreurs)): ?>

                <div class="alert alert-danger">

                    <strong>Impossible d'enregistrer le paiement :</strong>

                    <ul>

                        <?php foreach ($erreurs as $erreur): ?>

                            <li><?= echapperPaiement($erreur) ?></li>

                        <?php endforeach; ?>

                    </ul>

                </div>

            <?php endif; ?>

            <?php if (empty($locations)): ?>

                <div class="alert alert-danger">
                    Aucune location active accessible n'est disponible pour enregistrer un paiement.
                </div>

            <?php else: ?>

                <div class="panel">

                    <form method="POST" action="" id="formPaiement">

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= echapperPaiement($csrfToken) ?>"
                        >

                        <div class="form-group">

                            <label for="location_id">
                                Location / Locataire
                            </label>

                            <select
                                name="location_id"
                                id="location_id"
                                class="form-control"
                                required
                            >

                                <option value="">
                                    -- Sélectionner une location --
                                </option>

                                <?php foreach ($locations as $locationOption): ?>

                                    <option
                                        value="<?= (int) $locationOption['id'] ?>"
                                        data-loyer="<?= echapperPaiement($locationOption['loyer_mensuel']) ?>"
                                        data-date-debut="<?= echapperPaiement($locationOption['date_debut']) ?>"
                                        data-date-fin="<?= echapperPaiement($locationOption['date_fin'] ?? '') ?>"
                                        data-paiements="<?= echapperPaiement(
                                            json_encode(
                                                $paiementsParLocation[(int) $locationOption['id']] ?? []
                                            )
                                        ) ?>"
                                        <?= (string) $locationId === (string) $locationOption['id'] ? 'selected' : '' ?>
                                    >

                                        <?= echapperPaiement($locationOption['nom_maison']) ?>

                                        — Appartement
                                        <?= echapperPaiement($locationOption['numero_appartement']) ?>

                                        —
                                        <?= echapperPaiement(
                                            $locationOption['nom_locataire']
                                            . ' '
                                            . $locationOption['prenom_locataire']
                                        ) ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div class="form-group">

                            <label for="mois_ajout">
                                Ajouter un mois à régler
                            </label>

                            <div style="display:flex; gap:10px; flex-wrap:wrap;">

                                <input
                                    type="month"
                                    id="mois_ajout"
                                    class="form-control"
                                    style="flex:1; min-width:180px;"
                                >

                                <button
                                    type="button"
                                    id="ajouterMois"
                                    class="btn btn-secondary"
                                >
                                    + Ajouter ce mois
                                </button>

                            </div>

                            <small>
                                Vous pouvez ajouter plusieurs mois, y compris des mois à venir.
                            </small>

                        </div>

                        <div class="form-group">

                            <label>Mois sélectionnés</label>

                            <div id="listePeriodes">

                                <p>
                                    Aucun mois sélectionné pour le moment.
                                </p>

                            </div>

                        </div>

                        <div class="form-group">

                            <label for="montant">
                                Montant reçu (MRU)
                            </label>

                            <input
                                type="number"
                                name="montant"
                                id="montant"
                                class="form-control"
                                min="0.01"
                                step="0.01"
                                value="<?= echapperPaiement($montant) ?>"
                                required
                            >

                            <small>
                                Le montant restant dû sera calculé automatiquement.
                                Vous pouvez le modifier pour enregistrer un paiement partiel.
                            </small>

                        </div>

                        <div class="form-group">

                            <div class="panel" style="padding:15px;">

                                <p>
                                    <strong>Total restant pour les mois sélectionnés :</strong>
                                </p>

                                <h2 id="totalDisponible">
                                    0,00 MRU
                                </h2>

                            </div>

                        </div>

                        <div class="form-group">

                            <label for="date_paiement">
                                Date et heure du paiement
                            </label>

                            <input
                                type="datetime-local"
                                name="date_paiement"
                                id="date_paiement"
                                class="form-control"
                                value="<?= echapperPaiement($datePaiement) ?>"
                                required
                            >

                        </div>

                        <div class="form-group">

                            <label for="mode_paiement">
                                Mode de paiement
                            </label>

                            <select
                                name="mode_paiement"
                                id="mode_paiement"
                                class="form-control"
                                required
                            >

                                <?php foreach ($modesPaiement as $valeur => $libelle): ?>

                                    <option
                                        value="<?= echapperPaiement($valeur) ?>"
                                        <?= $modePaiement === $valeur ? 'selected' : '' ?>
                                    >
                                        <?= echapperPaiement($libelle) ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div class="form-group">

                            <label for="reference">
                                Référence du paiement (facultatif)
                            </label>

                            <input
                                type="text"
                                name="reference"
                                id="reference"
                                class="form-control"
                                maxlength="100"
                                value="<?= echapperPaiement($reference) ?>"
                                placeholder="Ex. : référence de transaction"
                            >

                        </div>

                        <div class="form-group">

                            <label for="commentaire">
                                Commentaire (facultatif)
                            </label>

                            <textarea
                                name="commentaire"
                                id="commentaire"
                                class="form-control"
                                rows="4"
                                maxlength="5000"
                                placeholder="Informations complémentaires..."
                            ><?= echapperPaiement($commentaire) ?></textarea>

                        </div>

                        <button
                            type="submit"
                            class="btn btn-primary"
                        >
                            Enregistrer le paiement
                        </button>

                        <a
                            href="/ImmoGestion/paiements/index.php"
                            class="btn btn-secondary"
                        >
                            Annuler
                        </a>

                    </form>

                </div>

            <?php endif; ?>

        </div>

    </main>

</div>

<script>

document.addEventListener('DOMContentLoaded', function () {

    const selectLocation = document.getElementById('location_id');

    const champMontant = document.getElementById('montant');

    const champMois = document.getElementById('mois_ajout');

    const boutonAjouter = document.getElementById('ajouterMois');

    const listePeriodes = document.getElementById('listePeriodes');

    const totalDisponible = document.getElementById('totalDisponible');

    const formPaiement = document.getElementById('formPaiement');

    if (
        !selectLocation
        || !champMontant
        || !champMois
        || !boutonAjouter
        || !listePeriodes
        || !totalDisponible
    ) {
        return;
    }

    let periodes = [];

    function obtenirOptionLocation() {

        return selectLocation.options[
            selectLocation.selectedIndex
        ];

    }

    function obtenirLoyer() {

        const option = obtenirOptionLocation();

        if (!option || !option.dataset.loyer) {
            return 0;
        }

        return Math.round(
            parseFloat(option.dataset.loyer) * 100
        );

    }

    function obtenirPaiementsExistants() {

        const option = obtenirOptionLocation();

        if (!option || !option.dataset.paiements) {
            return {};
        }

        try {

            return JSON.parse(option.dataset.paiements);

        } catch (erreur) {

            return {};

        }

    }

    function formaterMontant(centimes) {

        return (centimes / 100).toLocaleString('fr-FR', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        }) + ' MRU';

    }

    function calculerReste(periode) {

        const loyer = obtenirLoyer();

        const paiements = obtenirPaiementsExistants();

        const dejaPaye = Math.round(
            parseFloat(paiements[periode] || 0) * 100
        );

        return Math.max(
            0,
            loyer - dejaPaye
        );

    }

    function afficherPeriodes() {

    listePeriodes.innerHTML = '';

    if (periodes.length === 0) {

        listePeriodes.innerHTML =
            '<p>Aucun mois sélectionné pour le moment.</p>';

        totalDisponible.textContent = '0,00 MRU';

        champMontant.value = '';

        return;

    }

    periodes.sort();

    const conteneur = document.createElement('div');

    conteneur.style.display = 'flex';
    conteneur.style.flexWrap = 'wrap';
    conteneur.style.gap = '10px';

    let total = 0;

    periodes.forEach(function (periode) {

        const reste = calculerReste(periode);

        total += reste;

        const element = document.createElement('div');

        element.style.padding = '10px';
        element.style.border = '1px solid #ddd';
        element.style.borderRadius = '8px';
        element.style.display = 'flex';
        element.style.alignItems = 'center';
        element.style.gap = '10px';

        const texte = document.createElement('span');

        texte.textContent =
            periode + ' — Reste : ' + formaterMontant(reste);

        const bouton = document.createElement('button');

        bouton.type = 'button';
        bouton.textContent = 'Retirer';
        bouton.className = 'btn btn-secondary';

        bouton.addEventListener('click', function () {

            periodes = periodes.filter(function (item) {

                return item !== periode;

            });

            afficherPeriodes();

        });

        element.appendChild(texte);
        element.appendChild(bouton);

        conteneur.appendChild(element);

        /*
         * Créer un champ caché pour transmettre
         * chaque mois sélectionné au serveur PHP.
         */

        const champCache = document.createElement('input');

        champCache.type = 'hidden';
        champCache.name = 'periodes[]';
        champCache.value = periode;

        listePeriodes.appendChild(champCache);

    });

    listePeriodes.appendChild(conteneur);

    totalDisponible.textContent = formaterMontant(total);

    champMontant.value = (total / 100).toFixed(2);

    }

    function ajouterPeriode() {

        const periode = champMois.value;

        const option = obtenirOptionLocation();

        if (!option || !option.value) {

            alert('Veuillez d’abord sélectionner une location.');

            return;

        }

        if (!periode) {

            alert('Veuillez sélectionner un mois.');

            return;

        }

        if (periodes.includes(periode)) {

            alert('Ce mois est déjà sélectionné.');

            return;

        }

        const dateDebut = option.dataset.dateDebut;

        const dateFin = option.dataset.dateFin;

        const debutMois = new Date(periode + '-01T00:00:00');

        const dernierJour = new Date(
            debutMois.getFullYear(),
            debutMois.getMonth() + 1,
            0
        );

        const debutLocation = new Date(dateDebut + 'T00:00:00');

        if (dernierJour < debutLocation) {

            alert('Ce mois est antérieur au début de la location.');

            return;

        }

        if (dateFin) {

            const finLocation = new Date(dateFin + 'T00:00:00');

            if (debutMois > finLocation) {

                alert('Ce mois est postérieur à la fin de la location.');

                return;

            }

        }

        if (calculerReste(periode) <= 0) {

            alert('Ce mois est déjà entièrement payé.');

            return;

        }

        periodes.push(periode);

        afficherPeriodes();

    }

    boutonAjouter.addEventListener('click', ajouterPeriode);

    selectLocation.addEventListener('change', function () {

        periodes = [];

        champMontant.value = '';

        afficherPeriodes();

    });

    if (formPaiement) {

        formPaiement.addEventListener('submit', function (event) {

            if (periodes.length === 0) {

                event.preventDefault();

                alert('Veuillez sélectionner au moins un mois.');

                return;

            }

        });

    }

});

</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>