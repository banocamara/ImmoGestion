<?php

require_once __DIR__ . '/../includes/auth.php';

exigerConnexion();
exigerSuperAdmin();

/*
|--------------------------------------------------------------------------
| Vérification de la méthode POST
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

/*
|--------------------------------------------------------------------------
| Vérification CSRF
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
| Validation de l'identifiant
|--------------------------------------------------------------------------
*/

$id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    $_SESSION['message_erreur'] = "Identifiant utilisateur invalide.";
    header('Location: index.php');
    exit;
}

try {

    $pdo->beginTransaction();

    /*
    |--------------------------------------------------------------------------
    | Vérifier et verrouiller l'utilisateur
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        SELECT id, role, actif
        FROM utilisateurs
        WHERE id = ?
        AND supprime_le IS NULL
        FOR UPDATE
    ");

    $stmt->execute([$id]);

    $utilisateur = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$utilisateur) {
        throw new Exception(
            "Utilisateur introuvable ou placé dans la corbeille."
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Empêcher la réactivation d'un super administrateur
    |--------------------------------------------------------------------------
    */

    if ($utilisateur['role'] === 'super_admin') {
        throw new Exception(
            "Cette opération ne concerne pas les comptes super administrateur."
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Vérifier si le compte est déjà actif
    |--------------------------------------------------------------------------
    */

    if ((int) $utilisateur['actif'] === 1) {
        throw new Exception(
            "Ce compte utilisateur est déjà actif."
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Réactiver le compte
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        UPDATE utilisateurs
        SET actif = 1
        WHERE id = ?
        AND actif = 0
        AND supprime_le IS NULL
    ");

    $stmt->execute([$id]);

    if ($stmt->rowCount() !== 1) {
        throw new Exception(
            "La réactivation du compte a échoué."
        );
    }

    $pdo->commit();

    $_SESSION['message_succes'] =
        "Le compte utilisateur a été réactivé avec succès.";

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    $_SESSION['message_erreur'] = $e->getMessage();
}

header('Location: index.php');
exit;