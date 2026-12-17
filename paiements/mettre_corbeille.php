<?php

require_once __DIR__ . '/../includes/auth.php';

exigerConnexion();
exigerSuperAdmin();

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

/*
|--------------------------------------------------------------------------
| Vérifier la méthode HTTP
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /ImmoGestion/paiements/index.php');
    exit;
}

/*
|--------------------------------------------------------------------------
| Vérifier le jeton CSRF
|--------------------------------------------------------------------------
*/

$jeton = $_POST['csrf_token'] ?? '';

if (
    empty($_SESSION['csrf_token']) ||
    !is_string($jeton) ||
    !hash_equals($_SESSION['csrf_token'], $jeton)
) {
    http_response_code(403);
    exit('Requête refusée : jeton de sécurité invalide.');
}

/*
|--------------------------------------------------------------------------
| Vérifier l'identifiant du paiement
|--------------------------------------------------------------------------
*/

$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    $_SESSION['message_erreur'] = 'Identifiant de paiement invalide.';

    header('Location: /ImmoGestion/paiements/index.php');
    exit;
}

try {

    /*
    |--------------------------------------------------------------------------
    | Démarrer une transaction
    |--------------------------------------------------------------------------
    */

    $pdo->beginTransaction();

    /*
    |--------------------------------------------------------------------------
    | Vérifier et verrouiller le paiement
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        SELECT id, supprime_le
        FROM paiements
        WHERE id = ?
        FOR UPDATE
    ");

    $stmt->execute([$id]);

    $paiement = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$paiement) {

        $pdo->rollBack();

        $_SESSION['message_erreur'] =
            'Le paiement demandé est introuvable.';

        header('Location: /ImmoGestion/paiements/index.php');
        exit;
    }

    /*
    |--------------------------------------------------------------------------
    | Vérifier si le paiement est déjà dans la corbeille
    |--------------------------------------------------------------------------
    */

    if ($paiement['supprime_le'] !== null) {

        $pdo->rollBack();

        $_SESSION['message_erreur'] =
            'Ce paiement se trouve déjà dans la corbeille.';

        header('Location: /ImmoGestion/paiements/index.php');
        exit;
    }

    /*
    |--------------------------------------------------------------------------
    | Mise à la corbeille
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        UPDATE paiements
        SET supprime_le = NOW()
        WHERE id = ?
    ");

    $stmt->execute([$id]);

    /*
    |--------------------------------------------------------------------------
    | Confirmer la transaction
    |--------------------------------------------------------------------------
    */

    $pdo->commit();

    $_SESSION['message_succes'] =
        'Le paiement a été placé dans la corbeille avec succès.';

    header('Location: /ImmoGestion/paiements/index.php');
    exit;

} catch (PDOException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log(
        'Erreur mise à la corbeille paiement : '
        . $e->getMessage()
    );

    $_SESSION['message_erreur'] =
        'Impossible de placer ce paiement dans la corbeille.';

    header('Location: /ImmoGestion/paiements/index.php');
    exit;
}