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

// Vérifier l'identifiant du locataire.
$locataireId = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

if (!$locataireId || $locataireId <= 0) {
    $_SESSION['message_erreur'] = "Identifiant du locataire invalide.";
    header('Location: index.php');
    exit;
}

try {
    $pdo->beginTransaction();

    // Verrouiller le locataire pendant le traitement.
    $stmt = $pdo->prepare("
        SELECT id, supprime_le
        FROM locataires
        WHERE id = ?
        FOR UPDATE
    ");

    $stmt->execute([$locataireId]);
    $locataire = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$locataire) {
        throw new Exception("Ce locataire n'existe pas.");
    }

    if ($locataire['supprime_le'] !== null) {
        throw new Exception("Ce locataire est déjà dans la corbeille.");
    }

    // Vérifier si le locataire possède une location active.
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM locations
        WHERE locataire_id = ?
          AND statut = 'active'
          AND supprime_le IS NULL
    ");

    $stmt->execute([$locataireId]);
    $locationsActives = (int) $stmt->fetchColumn();

    if ($locationsActives > 0) {
        throw new Exception(
            "Impossible de placer ce locataire dans la corbeille : il possède encore une location active."
        );
    }

    // Placer le locataire dans la corbeille.
    $stmt = $pdo->prepare("
        UPDATE locataires
        SET supprime_le = NOW()
        WHERE id = ?
          AND supprime_le IS NULL
    ");

    $stmt->execute([$locataireId]);

    if ($stmt->rowCount() === 0) {
        throw new Exception("Le locataire n'a pas pu être placé dans la corbeille.");
    }

    $pdo->commit();

    $_SESSION['message_succes'] = "Le locataire a été placé dans la corbeille avec succès.";

} catch (Exception $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    $_SESSION['message_erreur'] = $e->getMessage();

} catch (PDOException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log("Erreur corbeille locataire : " . $e->getMessage());

    $_SESSION['message_erreur'] = "Une erreur technique est survenue. Veuillez réessayer.";
}

header('Location: index.php');
exit;