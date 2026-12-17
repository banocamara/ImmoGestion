<?php

require_once __DIR__ . '/../includes/auth.php';

exigerConnexion();
exigerSuperAdmin();

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

/*
|--------------------------------------------------------------------------
| Vérification de la méthode POST et du jeton CSRF
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

if (
    empty($_POST['csrf_token']) ||
    empty($_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
) {
    $_SESSION['message_erreur'] = "Requête invalide. Veuillez réessayer.";
    header('Location: index.php');
    exit;
}

/*
|--------------------------------------------------------------------------
| Récupération et validation des informations
|--------------------------------------------------------------------------
*/

$type = $_POST['type'] ?? '';
$id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);

$tables = [
    'maison' => 'maisons',
    'appartement' => 'appartements',
    'locataire' => 'locataires',
    'location' => 'locations',
    'travaux' => 'travaux',
    'paiement' => 'paiements',
    'utilisateur' => 'utilisateurs'
];

if (!isset($tables[$type]) || !$id || $id <= 0) {
    $_SESSION['message_erreur'] = "Élément invalide.";
    header('Location: index.php');
    exit;
}

$table = $tables[$type];

/*
|--------------------------------------------------------------------------
| Suppression définitive
|--------------------------------------------------------------------------
*/

try {

    $pdo->beginTransaction();

    /*
    |--------------------------------------------------------------------------
    | Vérifier que l'élément existe dans la corbeille
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        SELECT id
        FROM `$table`
        WHERE id = ?
        AND supprime_le IS NOT NULL
        FOR UPDATE
    ");

    $stmt->execute([$id]);

    if (!$stmt->fetch()) {
        throw new Exception(
            "Cet élément n'existe pas dans la corbeille ou a déjà été supprimé."
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Vérifier les dépendances avant la suppression
    |--------------------------------------------------------------------------
    */

    switch ($type) {

        /*
        |--------------------------------------------------------------------------
        | MAISON
        |--------------------------------------------------------------------------
        */

        case 'maison':

            // Vérifier les appartements associés.

            $stmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM appartements
                WHERE maison_id = ?
            ");

            $stmt->execute([$id]);

            if ((int) $stmt->fetchColumn() > 0) {
                throw new Exception(
                    "Suppression impossible : cette maison possède encore des appartements. Supprimez d'abord définitivement les appartements concernés."
                );
            }

            // Vérifier les affectations administratives.

            $stmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM affectations_admins
                WHERE maison_id = ?
            ");

            $stmt->execute([$id]);

            if ((int) $stmt->fetchColumn() > 0) {
                throw new Exception(
                    "Suppression impossible : cette maison possède encore des affectations administratives."
                );
            }

            // Vérifier les travaux associés.

            $stmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM travaux
                WHERE maison_id = ?
            ");

            $stmt->execute([$id]);

            if ((int) $stmt->fetchColumn() > 0) {
                throw new Exception(
                    "Suppression impossible : cette maison possède encore un historique de travaux."
                );
            }

            break;


        /*
        |--------------------------------------------------------------------------
        | APPARTEMENT
        |--------------------------------------------------------------------------
        */

        case 'appartement':

            // Vérifier les locations associées.

            $stmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM locations
                WHERE appartement_id = ?
            ");

            $stmt->execute([$id]);

            if ((int) $stmt->fetchColumn() > 0) {
                throw new Exception(
                    "Suppression impossible : cet appartement possède encore un historique de locations."
                );
            }

            // Vérifier les travaux associés.

            $stmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM travaux
                WHERE appartement_id = ?
            ");

            $stmt->execute([$id]);

            if ((int) $stmt->fetchColumn() > 0) {
                throw new Exception(
                    "Suppression impossible : cet appartement possède encore un historique de travaux."
                );
            }

            break;


        /*
        |--------------------------------------------------------------------------
        | LOCATAIRE
        |--------------------------------------------------------------------------
        */

        case 'locataire':

            $stmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM locations
                WHERE locataire_id = ?
            ");

            $stmt->execute([$id]);

            if ((int) $stmt->fetchColumn() > 0) {
                throw new Exception(
                    "Suppression impossible : ce locataire possède encore un historique de locations."
                );
            }

            break;


        /*
        |--------------------------------------------------------------------------
        | LOCATION
        |--------------------------------------------------------------------------
        */

        case 'location':

            $stmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM paiements
                WHERE location_id = ?
            ");

            $stmt->execute([$id]);

            if ((int) $stmt->fetchColumn() > 0) {
                throw new Exception(
                    "Suppression impossible : cette location possède encore des paiements associés. L'historique financier doit être conservé."
                );
            }

            break;


        /*
        |--------------------------------------------------------------------------
        | UTILISATEUR
        |--------------------------------------------------------------------------
        */

        case 'utilisateur':

            // Vérifier les affectations administratives.

            $stmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM affectations_admins
                WHERE utilisateur_id = ?
            ");

            $stmt->execute([$id]);

            if ((int) $stmt->fetchColumn() > 0) {
                throw new Exception(
                    "Suppression impossible : cet utilisateur possède encore des affectations administratives."
                );
            }

            // Vérifier les paiements enregistrés par cet utilisateur.

            $stmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM paiements
                WHERE enregistre_par = ?
            ");

            $stmt->execute([$id]);

            if ((int) $stmt->fetchColumn() > 0) {
                throw new Exception(
                    "Suppression impossible : cet utilisateur est associé à l'historique de paiements."
                );
            }

            // Vérifier les travaux enregistrés par cet utilisateur.

            $stmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM travaux
                WHERE enregistre_par = ?
            ");

            $stmt->execute([$id]);

            if ((int) $stmt->fetchColumn() > 0) {
                throw new Exception(
                    "Suppression impossible : cet utilisateur est associé à l'historique des travaux."
                );
            }

            break;
    }

    /*
    |--------------------------------------------------------------------------
    | Supprimer les périodes associées à un paiement
    |--------------------------------------------------------------------------
    |
    | Les périodes sont supprimées uniquement lorsque le paiement
    | correspondant est lui-même supprimé définitivement.
    |--------------------------------------------------------------------------
    */

    if ($type === 'paiement') {

        $stmt = $pdo->prepare("
            DELETE FROM paiement_periodes
            WHERE paiement_id = ?
        ");

        $stmt->execute([$id]);
    }

    /*
    |--------------------------------------------------------------------------
    | Suppression définitive de l'élément
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        DELETE FROM `$table`
        WHERE id = ?
        AND supprime_le IS NOT NULL
    ");

    $stmt->execute([$id]);

    if ($stmt->rowCount() !== 1) {
        throw new Exception(
            "La suppression définitive n'a pas pu être effectuée."
        );
    }

    $pdo->commit();

    $_SESSION['message_succes'] =
        "L'élément a été supprimé définitivement.";

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    $_SESSION['message_erreur'] = $e->getMessage();
}

/*
|--------------------------------------------------------------------------
| Retour à la corbeille
|--------------------------------------------------------------------------
*/

header('Location: index.php');
exit;