<?php

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

exigerConnexion();
exigerSuperAdmin();

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// Accepter uniquement les requêtes POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /ImmoGestion/travaux/index.php');
    exit;
}

// Vérifier le jeton CSRF
$jeton = $_POST['csrf_token'] ?? '';

if (
    empty($_SESSION['csrf_token']) ||
    !is_string($jeton) ||
    !hash_equals($_SESSION['csrf_token'], $jeton)
) {
    http_response_code(403);
    exit('Requête refusée : jeton de sécurité invalide.');
}

// Récupérer et vérifier l'identifiant du travail
$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    header('Location: /ImmoGestion/travaux/index.php?erreur=id');
    exit;
}

try {

    // Démarrer une transaction
    $pdo->beginTransaction();

    // Vérifier que le travail existe et verrouiller sa ligne
    $stmt = $pdo->prepare('
        SELECT id
        FROM travaux
        WHERE id = ?
        FOR UPDATE
    ');

    $stmt->execute([$id]);

    if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
        $pdo->rollBack();

        header('Location: /ImmoGestion/travaux/index.php?erreur=introuvable');
        exit;
    }

    // Supprimer le travail
    $stmt = $pdo->prepare('DELETE FROM travaux WHERE id = ?');
    $stmt->execute([$id]);

    // Confirmer la suppression
    $pdo->commit();

    header('Location: /ImmoGestion/travaux/index.php?succes=suppression');
    exit;

} catch (PDOException $e) {

    // Annuler la transaction en cas d'erreur
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    // Enregistrer l'erreur dans les journaux PHP
    error_log('Erreur suppression travail : ' . $e->getMessage());

    header('Location: /ImmoGestion/travaux/index.php?erreur=suppression');
    exit;
}