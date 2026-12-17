<?php

require_once __DIR__ . '/../includes/auth.php';

exigerConnexion();
exigerSuperAdmin();

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

/*
|--------------------------------------------------------------------------
| Vérification de la méthode et du jeton CSRF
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
| Récupération des informations
|--------------------------------------------------------------------------
*/

$type = $_POST['type'] ?? '';
$id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);

/*
|--------------------------------------------------------------------------
| Correspondance entre les types et les tables
|--------------------------------------------------------------------------
*/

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
| Restauration
|--------------------------------------------------------------------------
*/

try {

    $pdo->beginTransaction();

    /*
    |--------------------------------------------------------------------------
    | Vérifier que l'élément existe et se trouve dans la corbeille
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        SELECT *
        FROM `$table`
        WHERE id = ?
        AND supprime_le IS NOT NULL
        FOR UPDATE
    ");

    $stmt->execute([$id]);

    $element = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$element) {
        throw new Exception(
            "Cet élément n'existe pas ou a déjà été restauré."
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Vérifications selon le type d'élément
    |--------------------------------------------------------------------------
    */

    switch ($type) {

        /*
        |--------------------------------------------------------------------------
        | APPARTEMENT
        |--------------------------------------------------------------------------
        */

        case 'appartement':

            $stmt = $pdo->prepare("
                SELECT id
                FROM maisons
                WHERE id = ?
                AND supprime_le IS NULL
                FOR UPDATE
            ");

            $stmt->execute([$element['maison_id']]);

            if (!$stmt->fetch()) {
                throw new Exception(
                    "Impossible de restaurer cet appartement : sa maison est encore dans la corbeille."
                );
            }

            break;


        /*
        |--------------------------------------------------------------------------
        | LOCATION
        |--------------------------------------------------------------------------
        */

        case 'location':

            // Vérifier l'appartement.

            $stmt = $pdo->prepare("
                SELECT id
                FROM appartements
                WHERE id = ?
                AND supprime_le IS NULL
                FOR UPDATE
            ");

            $stmt->execute([$element['appartement_id']]);

            if (!$stmt->fetch()) {
                throw new Exception(
                    "Impossible de restaurer cette location : son appartement est encore dans la corbeille."
                );
            }

            // Vérifier le locataire.

            $stmt = $pdo->prepare("
                SELECT id
                FROM locataires
                WHERE id = ?
                AND supprime_le IS NULL
                FOR UPDATE
            ");

            $stmt->execute([$element['locataire_id']]);

            if (!$stmt->fetch()) {
                throw new Exception(
                    "Impossible de restaurer cette location : son locataire est encore dans la corbeille."
                );
            }

            // Éviter deux locations actives pour le même appartement.

            if ($element['statut'] === 'active') {

                $stmt = $pdo->prepare("
                    SELECT id
                    FROM locations
                    WHERE appartement_id = ?
                    AND statut = 'active'
                    AND supprime_le IS NULL
                    AND id <> ?
                    LIMIT 1
                    FOR UPDATE
                ");

                $stmt->execute([
                    $element['appartement_id'],
                    $id
                ]);

                if ($stmt->fetch()) {
                    throw new Exception(
                        "Impossible de restaurer cette location : cet appartement possède déjà une location active."
                    );
                }
            }

            break;


        /*
        |--------------------------------------------------------------------------
        | TRAVAUX
        |--------------------------------------------------------------------------
        */

        case 'travaux':

            // Vérifier l'appartement si un appartement est associé.

            if (!empty($element['appartement_id'])) {

                $stmt = $pdo->prepare("
                    SELECT id
                    FROM appartements
                    WHERE id = ?
                    AND supprime_le IS NULL
                    FOR UPDATE
                ");

                $stmt->execute([$element['appartement_id']]);

                if (!$stmt->fetch()) {
                    throw new Exception(
                        "Impossible de restaurer ces travaux : l'appartement associé est encore dans la corbeille."
                    );
                }
            }

            // Vérifier la maison si une maison est associée.

            if (!empty($element['maison_id'])) {

                $stmt = $pdo->prepare("
                    SELECT id
                    FROM maisons
                    WHERE id = ?
                    AND supprime_le IS NULL
                    FOR UPDATE
                ");

                $stmt->execute([$element['maison_id']]);

                if (!$stmt->fetch()) {
                    throw new Exception(
                        "Impossible de restaurer ces travaux : la maison associée est encore dans la corbeille."
                    );
                }
            }

            break;


        /*
        |--------------------------------------------------------------------------
        | PAIEMENT
        |--------------------------------------------------------------------------
        */

        case 'paiement':

            if (!empty($element['location_id'])) {

                // Vérifier la location.

                $stmt = $pdo->prepare("
                    SELECT appartement_id, locataire_id
                    FROM locations
                    WHERE id = ?
                    AND supprime_le IS NULL
                    FOR UPDATE
                ");

                $stmt->execute([$element['location_id']]);

                $location = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$location) {
                    throw new Exception(
                        "Impossible de restaurer ce paiement : la location associée est encore dans la corbeille."
                    );
                }

                // Vérifier l'appartement.

                $stmt = $pdo->prepare("
                    SELECT id
                    FROM appartements
                    WHERE id = ?
                    AND supprime_le IS NULL
                    FOR UPDATE
                ");

                $stmt->execute([$location['appartement_id']]);

                if (!$stmt->fetch()) {
                    throw new Exception(
                        "Impossible de restaurer ce paiement : l'appartement associé est encore dans la corbeille."
                    );
                }

                // Vérifier le locataire.

                $stmt = $pdo->prepare("
                    SELECT id
                    FROM locataires
                    WHERE id = ?
                    AND supprime_le IS NULL
                    FOR UPDATE
                ");

                $stmt->execute([$location['locataire_id']]);

                if (!$stmt->fetch()) {
                    throw new Exception(
                        "Impossible de restaurer ce paiement : le locataire associé est encore dans la corbeille."
                    );
                }
            }

            break;


        /*
        |--------------------------------------------------------------------------
        | UTILISATEUR
        |--------------------------------------------------------------------------
        */

        case 'utilisateur':

            // Vérifier les affectations à des maisons encore dans la corbeille.

            $stmt = $pdo->prepare("
                SELECT aa.id
                FROM affectations_admins aa
                INNER JOIN maisons m ON m.id = aa.maison_id
                WHERE aa.utilisateur_id = ?
                AND m.supprime_le IS NOT NULL
                LIMIT 1
            ");

            $stmt->execute([$id]);

            if ($stmt->fetch()) {
                throw new Exception(
                    "Impossible de restaurer cet utilisateur : une maison à laquelle il est affecté est encore dans la corbeille."
                );
            }

            break;
    }

    /*
    |--------------------------------------------------------------------------
    | Restaurer l'élément
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        UPDATE `$table`
        SET supprime_le = NULL
        WHERE id = ?
        AND supprime_le IS NOT NULL
    ");

    $stmt->execute([$id]);

    if ($stmt->rowCount() !== 1) {
        throw new Exception(
            "La restauration n'a pas pu être effectuée."
        );
    }

    $pdo->commit();

    $_SESSION['message_succes'] = "L'élément a été restauré avec succès.";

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