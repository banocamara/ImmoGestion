<?php

require_once __DIR__ . '/../includes/auth.php';

exigerConnexion();
exigerSuperAdmin();

// Vérifier que la requête est envoyée en POST.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /ImmoGestion/appartements/index.php');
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
    $_SESSION['message_erreur'] = 'Identifiant d’appartement invalide.';
    header('Location: /ImmoGestion/appartements/index.php');
    exit;
}

try {

    $pdo->beginTransaction();

    // Verrouiller l'appartement pendant le traitement.
    $stmt = $pdo->prepare("
        SELECT id, supprime_le
        FROM appartements
        WHERE id = ?
        FOR UPDATE
    ");

    $stmt->execute([$id]);

    $appartement = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$appartement) {
        throw new Exception('L’appartement demandé est introuvable.');
    }

    if ($appartement['supprime_le'] !== null) {
        throw new Exception('Cet appartement se trouve déjà dans la corbeille.');
    }

    // Vérifier qu'aucune location active n'est associée.
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM locations
        WHERE appartement_id = ?
          AND statut = 'active'
          AND supprime_le IS NULL
    ");

    $stmt->execute([$id]);

    $nombreLocationsActives = (int) $stmt->fetchColumn();

    if ($nombreLocationsActives > 0) {
        throw new Exception(
            'Impossible de placer cet appartement dans la corbeille : une location est encore active.'
        );
    }

    // Effectuer la suppression logique.
    $stmt = $pdo->prepare("
        UPDATE appartements
        SET supprime_le = NOW()
        WHERE id = ?
          AND supprime_le IS NULL
    ");

    $stmt->execute([$id]);

    if ($stmt->rowCount() !== 1) {
        throw new Exception(
            'La mise à la corbeille de cet appartement a échoué.'
        );
    }

    $pdo->commit();

    $_SESSION['message_succes'] =
        'L’appartement a été placé dans la corbeille. Son historique est conservé.';

    header('Location: /ImmoGestion/appartements/index.php');
    exit;

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if ($e instanceof PDOException) {

        error_log(
            'Erreur mise à la corbeille appartement : ' . $e->getMessage()
        );

        $_SESSION['message_erreur'] =
            'Une erreur technique est survenue. Impossible de placer cet appartement dans la corbeille.';

    } else {

        $_SESSION['message_erreur'] = $e->getMessage();

    }

    header('Location: /ImmoGestion/appartements/index.php');
    exit;
}