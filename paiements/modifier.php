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

$modesPaiement = [
    'especes' => 'Espèces',
    'virement' => 'Virement bancaire',
    'mobile_money' => 'Mobile Money (Bankily)',
    'autre' => 'Autre'
];

/*
|--------------------------------------------------------------------------
| Récupérer l'identifiant du paiement
|--------------------------------------------------------------------------
*/

$paiementId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $paiementId = filter_var(
        $_POST['paiement_id'] ?? null,
        FILTER_VALIDATE_INT
    );
}

if (!$paiementId || $paiementId <= 0) {
    http_response_code(400);
    exit('Identifiant de paiement invalide.');
}

/*
|--------------------------------------------------------------------------
| Fonction d'échappement HTML
|--------------------------------------------------------------------------
*/

function echapperPaiementModification($valeur): string
{
    return htmlspecialchars(
        (string) $valeur,
        ENT_QUOTES,
        'UTF-8'
    );
}

/*
|--------------------------------------------------------------------------
| Récupérer le paiement et vérifier les autorisations
|--------------------------------------------------------------------------
*/

function recupererPaiement(PDO $pdo, int $paiementId, bool $estSuperAdmin, int $utilisateurId): ?array
{
    $sql = "
        SELECT
            p.*,
            l.loyer_mensuel,
            l.date_debut,
            l.date_fin,
            l.appartement_id,
            loc.nom AS nom_locataire,
            loc.prenom AS prenom_locataire,
            a.numero AS numero_appartement,
            m.id AS maison_id,
            m.nom AS nom_maison

        FROM paiements p

        INNER JOIN locations l
            ON l.id = p.location_id

        INNER JOIN locataires loc
            ON loc.id = l.locataire_id

        INNER JOIN appartements a
            ON a.id = l.appartement_id

        INNER JOIN maisons m
            ON m.id = a.maison_id

        WHERE p.id = :paiement_id
          AND p.statut = 'valide'
    ";

    $parametres = [
        'paiement_id' => $paiementId
    ];

    if (!$estSuperAdmin) {
        $sql .= "
            AND EXISTS (
                SELECT 1
                FROM affectations_admins aa
                WHERE aa.maison_id = m.id
                  AND aa.utilisateur_id = :utilisateur_id
            )
        ";

        $parametres['utilisateur_id'] = $utilisateurId;
    }

    $requete = $pdo->prepare($sql);
    $requete->execute($parametres);

    $paiement = $requete->fetch(PDO::FETCH_ASSOC);

    return $paiement ?: null;
}

try {

    $paiement = recupererPaiement(
        $pdo,
        (int) $paiementId,
        $estSuperAdmin,
        $utilisateurId
    );

    if (!$paiement) {
        http_response_code(404);
        exit('Paiement introuvable, annulé ou accès non autorisé.');
    }

} catch (PDOException $e) {

    error_log('Erreur récupération paiement : ' . $e->getMessage());

    http_response_code(500);
    exit('Impossible de récupérer ce paiement.');

}

/*
|--------------------------------------------------------------------------
| Récupérer les périodes du paiement
|--------------------------------------------------------------------------
*/

$requetePeriodes = $pdo->prepare("
    SELECT
        periode_mois,
        montant_affecte
    FROM paiement_periodes
    WHERE paiement_id = :paiement_id
    ORDER BY periode_mois ASC
");

$requetePeriodes->execute([
    'paiement_id' => $paiementId
]);

$periodesExistantes = $requetePeriodes->fetchAll(PDO::FETCH_ASSOC);

/*
 * Compatibilité avec un ancien paiement qui ne posséderait
 * pas encore de ligne dans paiement_periodes.
 */

if (empty($periodesExistantes)) {
    $periodesExistantes[] = [
        'periode_mois' => $paiement['periode_mois'],
        'montant_affecte' => $paiement['montant']
    ];
}

$periodesInitiales = [];

foreach ($periodesExistantes as $periode) {
    $periodesInitiales[] = substr(
        $periode['periode_mois'],
        0,
        7
    );
}

$periodesInitiales = array_values(array_unique($periodesInitiales));
sort($periodesInitiales);

/*
|--------------------------------------------------------------------------
| Récupérer les sommes déjà payées par période
|--------------------------------------------------------------------------
|
| On exclut le paiement que nous sommes en train de modifier.
| Ainsi, ses propres montants ne bloquent pas sa modification.
|
*/

$requetePaiementsExistants = $pdo->prepare("
    SELECT
        pp.periode_mois,
        SUM(pp.montant_affecte) AS montant_paye

    FROM paiement_periodes pp

    INNER JOIN paiements p
        ON p.id = pp.paiement_id

    WHERE p.location_id = :location_id
      AND p.statut = 'valide'
      AND p.id <> :paiement_id

    GROUP BY pp.periode_mois
");

$requetePaiementsExistants->execute([
    'location_id' => $paiement['location_id'],
    'paiement_id' => $paiementId
]);

$paiementsParPeriode = [];

foreach ($requetePaiementsExistants->fetchAll(PDO::FETCH_ASSOC) as $ligne) {

    $periode = substr($ligne['periode_mois'], 0, 7);

    $paiementsParPeriode[$periode] = (float) $ligne['montant_paye'];

}

/*
|--------------------------------------------------------------------------
| Valeurs initiales du formulaire
|--------------------------------------------------------------------------
*/

$montant = $paiement['montant'];

$datePaiement = date(
    'Y-m-d\TH:i',
    strtotime($paiement['date_paiement'])
);

$modePaiement = $paiement['mode_paiement'];

$reference = $paiement['reference'] ?? '';

$commentaire = $paiement['commentaire'] ?? '';

$periodesSelectionnees = $periodesInitiales;

/*
|--------------------------------------------------------------------------
| Traitement du formulaire
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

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
        $erreurs[] = 'Votre session a expiré. Rechargez la page.';
    }

    /*
    |--------------------------------------------------------------------------
    | Vérification des périodes
    |--------------------------------------------------------------------------
    */

    if (
        !is_array($periodesSelectionnees)
        || empty($periodesSelectionnees)
    ) {

        $erreurs[] = 'Sélectionnez au moins un mois.';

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

                $erreurs[] = 'Une période sélectionnée est invalide.';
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

        $erreurs[] = 'Saisissez un montant positif valide.';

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
        $erreurs[] = 'La date du paiement est invalide.';
    }

    /*
    |--------------------------------------------------------------------------
    | Vérification du mode de paiement
    |--------------------------------------------------------------------------
    */

    if (!array_key_exists($modePaiement, $modesPaiement)) {
        $erreurs[] = 'Le mode de paiement est invalide.';
    }

    /*
    |--------------------------------------------------------------------------
    | Vérification de la référence et du commentaire
    |--------------------------------------------------------------------------
    */

    if (strlen($reference) > 100) {
        $erreurs[] = 'La référence ne doit pas dépasser 100 caractères.';
    }

    if (strlen($commentaire) > 5000) {
        $erreurs[] = 'Le commentaire ne doit pas dépasser 5 000 caractères.';
    }

    /*
    |--------------------------------------------------------------------------
    | Enregistrement des modifications
    |--------------------------------------------------------------------------
    */

    if (empty($erreurs)) {

        try {

            $pdo->beginTransaction();

            /*
             * Recharger le paiement dans la transaction.
             * Cela vérifie à nouveau son statut et les droits d'accès.
             */

            $sqlVerification = "
                SELECT
                    p.id,
                    p.location_id,
                    p.enregistre_par,
                    p.statut

                FROM paiements p

                INNER JOIN locations l
                    ON l.id = p.location_id

                INNER JOIN appartements a
                    ON a.id = l.appartement_id

                INNER JOIN maisons m
                    ON m.id = a.maison_id

                WHERE p.id = :paiement_id
                  AND p.statut = 'valide'
            ";

            $parametresVerification = [
                'paiement_id' => $paiementId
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

                $parametresVerification['utilisateur_id'] = $utilisateurId;
            }

            $sqlVerification .= " FOR UPDATE";

            $requeteVerification = $pdo->prepare($sqlVerification);

            $requeteVerification->execute($parametresVerification);

            $paiementVerifie = $requeteVerification->fetch(PDO::FETCH_ASSOC);

            if (!$paiementVerifie) {
                throw new RuntimeException(
                    'Ce paiement est introuvable, annulé ou vous n’avez pas le droit de le modifier.'
                );
            }

            $locationId = (int) $paiementVerifie['location_id'];

            /*
             * Verrouiller la location pour éviter deux modifications
             * concurrentes des paiements de cette location.
             */

            $requeteLocation = $pdo->prepare("
                SELECT
                    l.id,
                    l.loyer_mensuel,
                    l.date_debut,
                    l.date_fin

                FROM locations l

                WHERE l.id = :location_id

                FOR UPDATE
            ");

            $requeteLocation->execute([
                'location_id' => $locationId
            ]);

            $location = $requeteLocation->fetch(PDO::FETCH_ASSOC);

            if (!$location) {
                throw new RuntimeException('La location associée est introuvable.');
            }

            /*
             * Vérifier les périodes et calculer les montants disponibles.
             */

            $loyerCentimes = (int) round(
                (float) $location['loyer_mensuel'] * 100
            );

            $dateDebut = new DateTime($location['date_debut']);

            $dateFin = $location['date_fin'] !== null
                ? new DateTime($location['date_fin'])
                : null;

            $capacites = [];

            $totalDisponible = 0;

            $requeteDejaPaye = $pdo->prepare("
                SELECT COALESCE(SUM(pp.montant_affecte), 0)

                FROM paiement_periodes pp

                INNER JOIN paiements p
                    ON p.id = pp.paiement_id

                WHERE p.location_id = :location_id
                  AND pp.periode_mois = :periode_mois
                  AND p.statut = 'valide'
                  AND p.id <> :paiement_id
            ");

            foreach ($periodesSelectionnees as $periode) {

                $premierJour = new DateTime($periode . '-01');

                $dernierJour = clone $premierJour;

                $dernierJour->modify('last day of this month');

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

                $requeteDejaPaye->execute([
                    'location_id' => $locationId,
                    'periode_mois' => $periode . '-01',
                    'paiement_id' => $paiementId
                ]);

                $dejaPayeCentimes = (int) round(
                    (float) $requeteDejaPaye->fetchColumn() * 100
                );

                $reste = max(
                    0,
                    $loyerCentimes - $dejaPayeCentimes
                );

                $capacites[$periode] = $reste;

                $totalDisponible += $reste;
            }

            /*
             * Vérifier le montant total.
             */

            $montantCentimes = (int) round(
                (float) $montant * 100
            );

            if ($montantCentimes <= 0) {
                throw new RuntimeException('Le montant est invalide.');
            }

            if ($montantCentimes > $totalDisponible) {
                throw new RuntimeException(
                    'Le montant dépasse le total restant dû pour les mois sélectionnés.'
                );
            }

            /*
             * Répartir le montant entre les périodes.
             */

            $repartition = [];

            $montantRestant = $montantCentimes;

            foreach ($capacites as $periode => $capacite) {

                if ($montantRestant <= 0) {
                    break;
                }

                if ($capacite <= 0) {
                    continue;
                }

                $affecte = min(
                    $montantRestant,
                    $capacite
                );

                $repartition[$periode] = $affecte;

                $montantRestant -= $affecte;
            }

            if ($montantRestant > 0) {
                throw new RuntimeException(
                    'Impossible de répartir correctement le montant.'
                );
            }

            /*
             * Mettre à jour le paiement existant.
             *
             * On conserve notamment enregistre_par.
             */

            $premierePeriode = $periodesSelectionnees[0];

            $requeteModification = $pdo->prepare("
                UPDATE paiements

                SET
                    montant = :montant,
                    periode_mois = :periode_mois,
                    date_paiement = :date_paiement,
                    mode_paiement = :mode_paiement,
                    reference = :reference,
                    commentaire = :commentaire

                WHERE id = :paiement_id
                  AND statut = 'valide'
            ");

            $requeteModification->execute([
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
                    : null,

                'paiement_id' => $paiementId
            ]);

            /*
             * Supprimer les anciennes affectations du paiement.
             */

            $requeteSuppression = $pdo->prepare("
                DELETE FROM paiement_periodes
                WHERE paiement_id = :paiement_id
            ");

            $requeteSuppression->execute([
                'paiement_id' => $paiementId
            ]);

            /*
             * Insérer les nouvelles affectations.
             */

            $requeteInsertion = $pdo->prepare("
                INSERT INTO paiement_periodes (
                    paiement_id,
                    periode_mois,
                    montant_affecte
                ) VALUES (
                    :paiement_id,
                    :periode_mois,
                    :montant_affecte
                )
            ");

            foreach ($repartition as $periode => $montantAffecte) {

                $requeteInsertion->execute([
                    'paiement_id' => $paiementId,

                    'periode_mois' => $periode . '-01',

                    'montant_affecte' => number_format(
                        $montantAffecte / 100,
                        2,
                        '.',
                        ''
                    )
                ]);
            }

            /*
             * Valider toutes les modifications.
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
                'Le paiement a été modifié avec succès.';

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
                'Erreur modification paiement : ' . $e->getMessage()
            );

            $erreurs[] =
                'Une erreur est survenue pendant la modification du paiement. Réessayez.';
        }
    }
}

?>

<?php require_once __DIR__ . '/../includes/header.php'; ?>
<?php require_once __DIR__ . '/../includes/navbar.php'; ?>

<div class="app-layout">

    <main class="main-content">

        <div class="page-content">

            <div class="topbar">

                <div>
                    <h1>Modifier un paiement</h1>
                    <p>Modifiez les informations du règlement enregistré.</p>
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

                    <strong>Impossible de modifier le paiement :</strong>

                    <ul>
                        <?php foreach ($erreurs as $erreur): ?>
                            <li>
                                <?= echapperPaiementModification($erreur) ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>

                </div>

            <?php endif; ?>

            <div class="panel">

                <div class="form-group">

                    <label>Locataire</label>

                    <input
                        type="text"
                        class="form-control"
                        value="<?= echapperPaiementModification(
                            $paiement['nom_locataire'] . ' ' . $paiement['prenom_locataire']
                        ) ?>"
                        readonly
                    >

                </div>

                <div class="form-group">

                    <label>Maison et appartement</label>

                    <input
                        type="text"
                        class="form-control"
                        value="<?= echapperPaiementModification(
                            $paiement['nom_maison'] . ' - Appartement ' . $paiement['numero_appartement']
                        ) ?>"
                        readonly
                    >

                </div>

                <form method="POST" action="" id="formModification">

                    <input
                        type="hidden"
                        name="paiement_id"
                        value="<?= (int) $paiementId ?>"
                    >

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= echapperPaiementModification($csrfToken) ?>"
                    >

                    <div class="form-group">

                        <label for="mois_ajout">Ajouter un mois à régler</label>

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

                    </div>

                    <div class="form-group">

                        <label>Mois concernés par le paiement</label>

                        <div id="listePeriodes"></div>

                    </div>

                    <div class="form-group">

                        <label for="montant">Montant reçu (MRU)</label>

                        <input
                            type="number"
                            name="montant"
                            id="montant"
                            class="form-control"
                            min="0.01"
                            step="0.01"
                            value="<?= echapperPaiementModification($montant) ?>"
                            required
                        >

                    </div>

                    <div class="form-group">

                        <div class="panel" style="padding:15px;">

                            <strong>Total restant pour les mois sélectionnés :</strong>

                            <h2 id="totalDisponible">0,00 MRU</h2>

                        </div>

                    </div>

                    <div class="form-group">

                        <label for="date_paiement">Date et heure du paiement</label>

                        <input
                            type="datetime-local"
                            name="date_paiement"
                            id="date_paiement"
                            class="form-control"
                            value="<?= echapperPaiementModification($datePaiement) ?>"
                            required
                        >

                    </div>

                    <div class="form-group">

                        <label for="mode_paiement">Mode de paiement</label>

                        <select
                            name="mode_paiement"
                            id="mode_paiement"
                            class="form-control"
                            required
                        >

                            <?php foreach ($modesPaiement as $valeur => $libelle): ?>

                                <option
                                    value="<?= echapperPaiementModification($valeur) ?>"
                                    <?= $modePaiement === $valeur ? 'selected' : '' ?>
                                >
                                    <?= echapperPaiementModification($libelle) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="form-group">

                        <label for="reference">Référence (facultatif)</label>

                        <input
                            type="text"
                            name="reference"
                            id="reference"
                            class="form-control"
                            maxlength="100"
                            value="<?= echapperPaiementModification($reference) ?>"
                        >

                    </div>

                    <div class="form-group">

                        <label for="commentaire">Commentaire (facultatif)</label>

                        <textarea
                            name="commentaire"
                            id="commentaire"
                            class="form-control"
                            rows="4"
                            maxlength="5000"
                        ><?= echapperPaiementModification($commentaire) ?></textarea>

                    </div>

                    <button
                        type="submit"
                        class="btn btn-primary"
                    >
                        💾 Enregistrer les modifications
                    </button>

                    <a
                        href="/ImmoGestion/paiements/index.php"
                        class="btn btn-secondary"
                    >
                        Annuler
                    </a>

                </form>

            </div>

        </div>

    </main>

</div>

<script>

document.addEventListener('DOMContentLoaded', function () {

    const champMois = document.getElementById('mois_ajout');
    const boutonAjouter = document.getElementById('ajouterMois');
    const listePeriodes = document.getElementById('listePeriodes');
    const champMontant = document.getElementById('montant');
    const totalDisponible = document.getElementById('totalDisponible');
    const formulaire = document.getElementById('formModification');

    let periodes = <?= json_encode(
        $periodesSelectionnees,
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
    ) ?>;

    const paiementsExistants = <?= json_encode(
        $paiementsParPeriode,
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
    ) ?>;

    const loyerCentimes = Math.round(
        <?= json_encode((float) $paiement['loyer_mensuel']) ?> * 100
    );

    const dateDebut = <?= json_encode($paiement['date_debut']) ?>;
    const dateFin = <?= json_encode($paiement['date_fin']) ?>;

    function formaterMontant(centimes) {

        return (centimes / 100).toLocaleString('fr-FR', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        }) + ' MRU';

    }

    function calculerReste(periode) {

        const dejaPaye = Math.round(
            parseFloat(paiementsExistants[periode] || 0) * 100
        );

        return Math.max(
            0,
            loyerCentimes - dejaPaye
        );

    }

    function afficherPeriodes() {

        listePeriodes.innerHTML = '';

        periodes.sort();

        let total = 0;

        if (periodes.length === 0) {

            listePeriodes.textContent = 'Aucun mois sélectionné.';

            totalDisponible.textContent = '0,00 MRU';

            return;
        }

        const conteneur = document.createElement('div');

        conteneur.style.display = 'flex';
        conteneur.style.flexWrap = 'wrap';
        conteneur.style.gap = '10px';

        periodes.forEach(function (periode) {

            const reste = calculerReste(periode);

            total += reste;

            const bloc = document.createElement('div');

            bloc.style.display = 'flex';
            bloc.style.alignItems = 'center';
            bloc.style.gap = '10px';
            bloc.style.padding = '10px';
            bloc.style.border = '1px solid #ddd';
            bloc.style.borderRadius = '8px';

            const texte = document.createElement('span');

            texte.textContent =
                periode + ' — Reste : ' + formaterMontant(reste);

            const boutonRetirer = document.createElement('button');

            boutonRetirer.type = 'button';
            boutonRetirer.className = 'btn btn-secondary';
            boutonRetirer.textContent = 'Retirer';

            boutonRetirer.addEventListener('click', function () {

                periodes = periodes.filter(function (item) {
                    return item !== periode;
                });

                afficherPeriodes();

            });

            bloc.appendChild(texte);
            bloc.appendChild(boutonRetirer);

            conteneur.appendChild(bloc);

            const champCache = document.createElement('input');

            champCache.type = 'hidden';
            champCache.name = 'periodes[]';
            champCache.value = periode;

            listePeriodes.appendChild(champCache);

        });

        listePeriodes.appendChild(conteneur);

        totalDisponible.textContent = formaterMontant(total);

    }

    function ajouterPeriode() {

        const periode = champMois.value;

        if (!periode) {
            alert('Veuillez sélectionner un mois.');
            return;
        }

        if (periodes.includes(periode)) {
            alert('Ce mois est déjà sélectionné.');
            return;
        }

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

    formulaire.addEventListener('submit', function (event) {

        if (periodes.length === 0) {

            event.preventDefault();

            alert('Sélectionnez au moins un mois.');

        }

    });

    afficherPeriodes();

});

</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>