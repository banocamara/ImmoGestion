<?php

require_once __DIR__ . '/../includes/auth.php';

exigerConnexion();
exigerSuperAdmin();

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// Accepter uniquement les requêtes POST.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /ImmoGestion/maisons/index.php');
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

// Vérifier l'identifiant de la maison.
$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    $_SESSION['message_erreur'] = 'Identifiant de maison invalide.';
    header('Location: /ImmoGestion/maisons/index.php');
    exit;
}

try {

    $pdo->beginTransaction();

    // Récupérer et verrouiller la maison.
    $stmt = $pdo->prepare("
        SELECT id, supprime_le
        FROM maisons
        WHERE id = ?
        FOR UPDATE
    ");

    $stmt->execute([$id]);

    $maison = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$maison) {
        throw new Exception('La maison demandée est introuvable.');
    }

    if ($maison['supprime_le'] !== null) {
        throw new Exception('Cette maison se trouve déjà dans la corbeille.');
    }

    // Vérifier qu'aucun appartement n'est encore hors de la corbeille.
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM appartements
        WHERE maison_id = ?
          AND supprime_le IS NULL
    ");

    $stmt->execute([$id]);

    $nombreAppartements = (int) $stmt->fetchColumn();

    if ($nombreAppartements > 0) {
        throw new Exception(
            'Impossible de placer cette maison dans la corbeille. Placez d’abord ses appartements dans la corbeille.'
        );
    }

    // Placer la maison dans la corbeille.
    $stmt = $pdo->prepare("
        UPDATE maisons
        SET supprime_le = NOW()
        WHERE id = ?
          AND supprime_le IS NULL
    ");

    $stmt->execute([$id]);

    $pdo->commit();

    $_SESSION['message_succes'] =
        'La maison a été placée dans la corbeille avec succès.';

    header('Location: /ImmoGestion/maisons/index.php');
    exit;

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if ($e instanceof PDOException) {

        error_log(
            'Erreur mise à la corbeille maison : ' . $e->getMessage()
        );

        $_SESSION['message_erreur'] =
            'Une erreur technique est survenue. Impossible de placer cette maison dans la corbeille.';

    } else {

        $_SESSION['message_erreur'] = $e->getMessage();
    }

    header('Location: /ImmoGestion/maisons/index.php');
    exit;
}