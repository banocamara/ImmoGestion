<?php

require_once __DIR__ . '/../includes/auth.php';

exigerConnexion();
exigerSuperAdmin();

/*
|--------------------------------------------------------------------------
| Vérifier la méthode POST
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

/*
|--------------------------------------------------------------------------
| Vérifier le jeton CSRF
|--------------------------------------------------------------------------
*/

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
| Vérifier l'identifiant
|--------------------------------------------------------------------------
*/

$id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    $_SESSION['message_erreur'] = "Identifiant d'appartement invalide.";
    header('Location: index.php');
    exit;
}

/*
|--------------------------------------------------------------------------
| Réactiver l'appartement
|--------------------------------------------------------------------------
*/

try {

    $pdo->beginTransaction();

    // Récupérer et verrouiller l'appartement.

    $stmt = $pdo->prepare("
        SELECT id, maison_id, actif
        FROM appartements
        WHERE id = ?
        AND supprime_le IS NULL
        FOR UPDATE
    ");

    $stmt->execute([$id]);

    $appartement = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$appartement) {
        throw new Exception(
            "Appartement introuvable ou placé dans la corbeille."
        );
    }

    // Vérifier si l'appartement est déjà actif.

    if ((int) $appartement['actif'] === 1) {
        throw new Exception(
            "Cet appartement est déjà actif."
        );
    }

    // Vérifier et verrouiller la maison associée.

    $stmt = $pdo->prepare("
        SELECT id, actif
        FROM maisons
        WHERE id = ?
        AND supprime_le IS NULL
        FOR UPDATE
    ");

    $stmt->execute([$appartement['maison_id']]);

    $maison = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$maison) {
        throw new Exception(
            "Impossible de réactiver cet appartement : sa maison est introuvable ou dans la corbeille."
        );
    }

    if ((int) $maison['actif'] !== 1) {
        throw new Exception(
            "Impossible de réactiver cet appartement : veuillez d'abord réactiver sa maison."
        );
    }

    // Réactiver l'appartement.

    $stmt = $pdo->prepare("
        UPDATE appartements
        SET actif = 1
        WHERE id = ?
        AND actif = 0
        AND supprime_le IS NULL
    ");

    $stmt->execute([$id]);

    if ($stmt->rowCount() !== 1) {
        throw new Exception(
            "La réactivation de l'appartement a échoué."
        );
    }

    $pdo->commit();

    $_SESSION['message_succes'] =
        "L'appartement a été réactivé avec succès.";

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    $_SESSION['message_erreur'] = $e->getMessage();
}

/*
|--------------------------------------------------------------------------
| Retour à la liste des appartements
|--------------------------------------------------------------------------
*/

header('Location: index.php');
exit;