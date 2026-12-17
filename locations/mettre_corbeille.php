<?php

require_once __DIR__ . '/../includes/auth.php';

exigerConnexion();
exigerSuperAdmin();

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// Accepter uniquement les requêtes POST.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /ImmoGestion/locations/index.php');
    exit;
}

// Vérifier le jeton CSRF.
$jeton = $_POST['csrf_token'] ?? '';

if (
    empty($_SESSION['csrf_token']) ||
    !is_string($jeton) ||
    !hash_equals($_SESSION['csrf_token'], $jeton)
) {
    http_response_code(403);
    exit('Requête refusée : jeton de sécurité invalide.');
}

// Vérifier l'identifiant.
$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    $_SESSION['message_erreur'] = 'Identifiant de location invalide.';
    header('Location: /ImmoGestion/locations/index.php');
    exit;
}

try {

    $pdo->beginTransaction();

    // Récupérer et verrouiller la location.
    $stmt = $pdo->prepare("
        SELECT id, statut, supprime_le
        FROM locations
        WHERE id = ?
        FOR UPDATE
    ");

    $stmt->execute([$id]);

    $location = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$location) {
        throw new Exception('La location demandée est introuvable.');
    }

    // Vérifier si elle est déjà dans la corbeille.
    if ($location['supprime_le'] !== null) {
        throw new Exception('Cette location se trouve déjà dans la corbeille.');
    }

    // Interdire la mise à la corbeille d'une location active.
    if ($location['statut'] === 'active') {
        throw new Exception(
            'Impossible de placer une location active dans la corbeille. Veuillez d’abord la terminer ou la résilier.'
        );
    }

    // Mettre la location dans la corbeille.
    $stmt = $pdo->prepare("
        UPDATE locations
        SET supprime_le = NOW()
        WHERE id = ?
          AND supprime_le IS NULL
    ");

    $stmt->execute([$id]);

    $pdo->commit();

    $_SESSION['message_succes'] =
        'La location a été placée dans la corbeille. Ses paiements associés sont conservés.';

    header('Location: /ImmoGestion/locations/index.php');
    exit;

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if ($e instanceof PDOException) {
        error_log(
            'Erreur mise à la corbeille location : ' . $e->getMessage()
        );

        $_SESSION['message_erreur'] =
            'Une erreur technique est survenue. Impossible de placer cette location dans la corbeille.';

    } else {
        $_SESSION['message_erreur'] = $e->getMessage();
    }

    header('Location: /ImmoGestion/locations/index.php');
    exit;
}