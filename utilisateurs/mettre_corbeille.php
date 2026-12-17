<?php

require_once __DIR__ . '/../includes/auth.php';

exigerConnexion();
exigerSuperAdmin();

// Vérifier que la requête est envoyée en POST.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

// Vérification du jeton CSRF.
if (
    empty($_POST['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])
) {
    $_SESSION['message_erreur'] = "La requête n'est pas valide. Veuillez réessayer.";
    header('Location: index.php');
    exit;
}

// Vérifier l'identifiant de l'utilisateur.
$utilisateurId = filter_var(
    $_POST['id'] ?? null,
    FILTER_VALIDATE_INT
);

if (!$utilisateurId || $utilisateurId <= 0) {
    $_SESSION['message_erreur'] = "Identifiant de l'utilisateur invalide.";
    header('Location: index.php');
    exit;
}

// Empêcher la mise à la corbeille de son propre compte.
if ($utilisateurId === (int) $_SESSION['utilisateur_id']) {
    $_SESSION['message_erreur'] = "Vous ne pouvez pas placer votre propre compte dans la corbeille.";
    header('Location: index.php');
    exit;
}

try {

    $pdo->beginTransaction();

    // Verrouiller le compte pendant le traitement.
    $stmt = $pdo->prepare("
        SELECT id, role, supprime_le
        FROM utilisateurs
        WHERE id = ?
        FOR UPDATE
    ");

    $stmt->execute([$utilisateurId]);

    $utilisateur = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$utilisateur) {
        throw new Exception("Cet utilisateur n'existe pas.");
    }

    // Protéger les comptes super-administrateurs.
    if ($utilisateur['role'] === 'super_admin') {
        throw new Exception(
            "Un compte super-administrateur ne peut pas être placé dans la corbeille depuis cette opération."
        );
    }

    if ($utilisateur['supprime_le'] !== null) {
        throw new Exception("Cet utilisateur est déjà dans la corbeille.");
    }

    // Vérifier les affectations de maisons.
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM affectations_admins
        WHERE utilisateur_id = ?
    ");

    $stmt->execute([$utilisateurId]);

    $nombreAffectations = (int) $stmt->fetchColumn();

    if ($nombreAffectations > 0) {
        throw new Exception(
            "Impossible de placer cet utilisateur dans la corbeille : il possède encore des affectations de maisons. Retirez d'abord ses affectations."
        );
    }

    // Placer l'utilisateur dans la corbeille.
    $stmt = $pdo->prepare("
        UPDATE utilisateurs
        SET supprime_le = NOW()
        WHERE id = ?
          AND supprime_le IS NULL
    ");

    $stmt->execute([$utilisateurId]);

    if ($stmt->rowCount() === 0) {
        throw new Exception(
            "L'utilisateur n'a pas pu être placé dans la corbeille."
        );
    }

    $pdo->commit();

    $_SESSION['message_succes'] =
        "L'utilisateur a été placé dans la corbeille avec succès.";

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if ($e instanceof PDOException) {

        error_log(
            "Erreur corbeille utilisateur : " . $e->getMessage()
        );

        $_SESSION['message_erreur'] =
            "Une erreur technique est survenue. Veuillez réessayer.";

    } else {

        $_SESSION['message_erreur'] = $e->getMessage();
    }
}

header('Location: index.php');
exit;