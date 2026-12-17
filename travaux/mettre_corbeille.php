<?php

require_once __DIR__ . '/../includes/auth.php';

exigerConnexion();
exigerSuperAdmin();

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// Vérifier que la requête est envoyée en POST.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /ImmoGestion/travaux/index.php');
    exit;
}

// Vérification du jeton CSRF.
$jeton = $_POST['csrf_token'] ?? '';

if (
    empty($_SESSION['csrf_token']) ||
    !is_string($jeton) ||
    !hash_equals($_SESSION['csrf_token'], $jeton)
) {
    http_response_code(403);
    exit('Requête refusée : jeton de sécurité invalide.');
}

// Vérifier l'identifiant du travail.
$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    $_SESSION['message_erreur'] = 'Identifiant de travail invalide.';
    header('Location: /ImmoGestion/travaux/index.php');
    exit;
}

try {

    $pdo->beginTransaction();

    // Vérifier que le travail existe et qu'il n'est pas déjà dans la corbeille.
    $stmt = $pdo->prepare("
        SELECT id, supprime_le
        FROM travaux
        WHERE id = ?
        FOR UPDATE
    ");

    $stmt->execute([$id]);

    $travail = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$travail) {

        $pdo->rollBack();

        $_SESSION['message_erreur'] = 'Le travail demandé est introuvable.';

        header('Location: /ImmoGestion/travaux/index.php');
        exit;
    }

    if ($travail['supprime_le'] !== null) {

        $pdo->rollBack();

        $_SESSION['message_erreur'] = 'Ce travail se trouve déjà dans la corbeille.';

        header('Location: /ImmoGestion/travaux/index.php');
        exit;
    }

    // Placer le travail dans la corbeille sans le supprimer définitivement.
    $stmt = $pdo->prepare("
        UPDATE travaux
        SET supprime_le = NOW()
        WHERE id = ?
    ");

    $stmt->execute([$id]);

    $pdo->commit();

    $_SESSION['message_succes'] = 'Le travail a été placé dans la corbeille avec succès.';

    header('Location: /ImmoGestion/travaux/index.php?succes=corbeille');
    exit;

} catch (PDOException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Erreur mise à la corbeille travail : ' . $e->getMessage());

    $_SESSION['message_erreur'] = 'Impossible de placer ce travail dans la corbeille.';

    header('Location: /ImmoGestion/travaux/index.php');
    exit;
}