<?php

require_once __DIR__ . '/../includes/auth.php';

exigerConnexion();

// Récupérer l'identifiant de l'utilisateur connecté.
$utilisateurId = (int) $_SESSION['utilisateur_id'];

// Générer le jeton CSRF si nécessaire.
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$erreurs = [];
$messageSucces = '';

// Récupérer les informations actuelles.
$stmt = $pdo->prepare("
    SELECT id, nom, email, mot_de_passe, role
    FROM utilisateurs
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([$utilisateurId]);

$utilisateur = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$utilisateur) {
    http_response_code(404);
    exit('Utilisateur introuvable.');
}

// Valeurs initiales.
$nom = $utilisateur['nom'];
$email = $utilisateur['email'];

// Traitement du formulaire.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Vérification CSRF.
    $jeton = $_POST['csrf_token'] ?? '';

    if (
        !is_string($jeton) ||
        !hash_equals($_SESSION['csrf_token'], $jeton)
    ) {
        http_response_code(403);
        exit('Requête refusée : jeton de sécurité invalide.');
    }

    // Récupérer les champs.
    $nom = is_string($_POST['nom'] ?? null)
        ? trim($_POST['nom'])
        : '';

    $email = is_string($_POST['email'] ?? null)
        ? trim($_POST['email'])
        : '';

    $ancienMotDePasse = is_string($_POST['ancien_mot_de_passe'] ?? null)
        ? $_POST['ancien_mot_de_passe']
        : '';

    $nouveauMotDePasse = is_string($_POST['nouveau_mot_de_passe'] ?? null)
        ? $_POST['nouveau_mot_de_passe']
        : '';

    $confirmationMotDePasse = is_string($_POST['confirmation_mot_de_passe'] ?? null)
        ? $_POST['confirmation_mot_de_passe']
        : '';

    // Vérifier le nom.
    if ($nom === '') {
        $erreurs[] = 'Le nom est obligatoire.';
    } elseif (mb_strlen($nom) > 100) {
        $erreurs[] = 'Le nom ne doit pas dépasser 100 caractères.';
    }

    // Vérifier l'adresse e-mail.
    if ($email === '') {
        $erreurs[] = 'L’adresse e-mail est obligatoire.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $erreurs[] = 'Veuillez saisir une adresse e-mail valide.';
    } elseif (mb_strlen($email) > 150) {
        $erreurs[] = 'L’adresse e-mail est trop longue.';
    }

    // Vérifier si l'adresse e-mail appartient déjà à un autre utilisateur.
    if (empty($erreurs)) {

        $stmt = $pdo->prepare("
            SELECT id
            FROM utilisateurs
            WHERE email = ?
              AND id <> ?
            LIMIT 1
        ");

        $stmt->execute([$email, $utilisateurId]);

        if ($stmt->fetch(PDO::FETCH_ASSOC)) {
            $erreurs[] = 'Cette adresse e-mail est déjà utilisée.';
        }
    }

    // Le mot de passe actuel est obligatoire pour toute modification.
    if ($ancienMotDePasse === '') {
        $erreurs[] = 'Veuillez saisir votre mot de passe actuel.';
    } elseif (
        !password_verify(
            $ancienMotDePasse,
            $utilisateur['mot_de_passe']
        )
    ) {
        $erreurs[] = 'Votre mot de passe actuel est incorrect.';
    }

    // Vérifier le nouveau mot de passe uniquement s'il est renseigné.
    if ($nouveauMotDePasse !== '') {

        if (strlen($nouveauMotDePasse) < 8) {
            $erreurs[] = 'Le nouveau mot de passe doit contenir au moins 8 caractères.';
        }

        if ($nouveauMotDePasse !== $confirmationMotDePasse) {
            $erreurs[] = 'Les deux nouveaux mots de passe ne correspondent pas.';
        }
    } elseif ($confirmationMotDePasse !== '') {
        $erreurs[] = 'Veuillez saisir un nouveau mot de passe.';
    }

    // Enregistrer les modifications si aucune erreur.
    if (empty($erreurs)) {

        if ($nouveauMotDePasse !== '') {

            $motDePasseHash = password_hash(
                $nouveauMotDePasse,
                PASSWORD_DEFAULT
            );

            $stmt = $pdo->prepare("
                UPDATE utilisateurs
                SET nom = ?,
                    email = ?,
                    mot_de_passe = ?
                WHERE id = ?
            ");

            $stmt->execute([
                $nom,
                $email,
                $motDePasseHash,
                $utilisateurId
            ]);

        } else {

            $stmt = $pdo->prepare("
                UPDATE utilisateurs
                SET nom = ?,
                    email = ?
                WHERE id = ?
            ");

            $stmt->execute([
                $nom,
                $email,
                $utilisateurId
            ]);
        }

        // Actualiser les informations de session.
        $_SESSION['nom'] = $nom;
        $_SESSION['email'] = $email;

        // Renouveler le jeton CSRF.
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

        // Message de confirmation.
        $messageSucces = 'Votre profil a été mis à jour avec succès.';

        // Actualiser les informations affichées.
        $stmt = $pdo->prepare("
            SELECT id, nom, email, mot_de_passe, role
            FROM utilisateurs
            WHERE id = ?
            LIMIT 1
        ");

        $stmt->execute([$utilisateurId]);

        $utilisateur = $stmt->fetch(PDO::FETCH_ASSOC);
    }
}

$titrePage = 'Mon profil';

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';

?>

<div class="app-layout">

    <main class="main-content">

        <div class="topbar">
            <h1>👤 Mon profil</h1>

            <div>
                Bienvenue,
                <strong>
                    <?= htmlspecialchars($_SESSION['nom'], ENT_QUOTES, 'UTF-8') ?>
                </strong>
            </div>
        </div>

        <div class="page-content">

            <div class="panel">

                <h2>Informations personnelles</h2>

                <p>
                    Gérez vos informations personnelles et votre mot de passe.
                </p>

                <?php if ($messageSucces !== ''): ?>
                    <div class="alert alert-success">
                        <?= htmlspecialchars($messageSucces, ENT_QUOTES, 'UTF-8') ?>
                    </div>
                <?php endif; ?>

                <?php if (!empty($erreurs)): ?>
                    <div class="alert alert-danger">
                        <ul>
                            <?php foreach ($erreurs as $erreur): ?>
                                <li>
                                    <?= htmlspecialchars($erreur, ENT_QUOTES, 'UTF-8') ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="POST">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
                    >

                    <div class="form-group">
                        <label for="nom">Nom complet</label>

                        <input
                            type="text"
                            id="nom"
                            name="nom"
                            value="<?= htmlspecialchars($nom, ENT_QUOTES, 'UTF-8') ?>"
                            maxlength="100"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label for="email">Adresse e-mail</label>

                        <input
                            type="email"
                            id="email"
                            name="email"
                            value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>"
                            maxlength="150"
                            required
                        >
                    </div>

                    <hr>

                    <h3>🔐 Changer mon mot de passe</h3>

                    <p>
                        Pour modifier vos informations, saisissez votre mot
                        de passe actuel. Le changement du nouveau mot de passe
                        reste facultatif.
                    </p>

                    <div class="form-group">
                        <label for="ancien_mot_de_passe">
                            Mot de passe actuel
                        </label>

                        <input
                            type="password"
                            id="ancien_mot_de_passe"
                            name="ancien_mot_de_passe"
                            autocomplete="current-password"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label for="nouveau_mot_de_passe">
                            Nouveau mot de passe
                        </label>

                        <input
                            type="password"
                            id="nouveau_mot_de_passe"
                            name="nouveau_mot_de_passe"
                            minlength="8"
                            autocomplete="new-password"
                        >

                        <small>
                            Laissez ce champ vide si vous ne souhaitez pas
                            changer votre mot de passe.
                        </small>
                    </div>

                    <div class="form-group">
                        <label for="confirmation_mot_de_passe">
                            Confirmer le nouveau mot de passe
                        </label>

                        <input
                            type="password"
                            id="confirmation_mot_de_passe"
                            name="confirmation_mot_de_passe"
                            minlength="8"
                            autocomplete="new-password"
                        >
                    </div>

                    <div class="form-group">
                        <label>Rôle du compte</label>

                        <input
                            type="text"
                            value="<?= htmlspecialchars($utilisateur['role'], ENT_QUOTES, 'UTF-8') ?>"
                            disabled
                        >
                    </div>

                    <div class="form-actions">

                        <button type="submit" class="btn btn-success">
                            💾 Enregistrer les modifications
                        </button>

                        <a
                            href="/ImmoGestion/dashboard.php"
                            class="btn btn-secondary"
                        >
                            ↩ Retour
                        </a>

                    </div>

                </form>

            </div>

        </div>

    </main>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>