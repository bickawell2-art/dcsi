<?php
/**
 * Page de connexion.
 * Sécurité : requêtes préparées, password_verify, régénération de session, CSRF.
 */
require_once __DIR__ . '/includes/init.php';

// Si déjà connecté, rediriger
if (isset($_SESSION['user_id'])) {
    header('Location: /dcsi/index.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $identifiant = trim($_POST['identifiant'] ?? '');
    $mot_de_passe = $_POST['mot_de_passe'] ?? '';

    if ($identifiant === '' || $mot_de_passe === '') {
        $error = 'Veuillez remplir tous les champs.';
    } else {
        $pdo = getDB();
        $stmt = $pdo->prepare(
            'SELECT id, nom, prenom, identifiant, mot_de_passe_hash, role
             FROM utilisateurs
             WHERE identifiant = :identifiant AND actif = 1'
        );
        $stmt->execute([':identifiant' => $identifiant]);
        $user = $stmt->fetch();

        if ($user && password_verify($mot_de_passe, $user['mot_de_passe_hash'])) {
            // Régénérer l'identifiant de session pour éviter le fixation
            session_regenerate_id(true);

            $_SESSION['user_id']     = $user['id'];
            $_SESSION['user_nom']    = $user['nom'];
            $_SESSION['user_prenom'] = $user['prenom'];
            $_SESSION['user_role']   = $user['role'];

            log_action('connexion', 'utilisateurs', $user['id']);

            // Rediriger selon le rôle
            if ($user['role'] === 'admin') {
                header('Location: /dcsi/admin/index.php');
            } else {
                header('Location: /dcsi/agent/index.php');
            }
            exit;
        } else {
            $error = 'Identifiant ou mot de passe incorrect.';
        }
    }
}

// ─── Affichage ───
$pageTitle = 'DCSI – Connexion';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Connexion à l'application DCSI">
    <title><?= h($pageTitle) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Source+Sans+3:ital,wght@0,300;0,400;0,600;0,700;0,800;1,400;1,600;1,700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/dcsi/assets/css/style.css?v=<?= @filemtime(__DIR__ . '/assets/css/style.css') ?: '20261204' ?>">
</head>
<body>
<div class="login-page-shell">
    <div class="login-wrapper">
        <div class="login-card">
            <div class="login-emblem-wrap">
                <img src="/dcsi/assets/images/embleme_gabon.png" alt="République Gabonaise – DCSI" class="login-emblem-img">
            </div>
            <h1>DCSI</h1>
            <p class="subtitle">Ministère de la Communication et des Médias<br>Gestion des interventions informatiques</p>

        <?php if ($error): ?>
            <div class="alert alert-danger"><?= h($error) ?></div>
        <?php endif; ?>

        <form method="POST" action="" autocomplete="off">
            <?= csrf_field() ?>

            <div class="form-group">
                <label for="identifiant">Identifiant</label>
                <input type="text" id="identifiant" name="identifiant" class="form-control"
                       value="<?= h($_POST['identifiant'] ?? '') ?>" required autofocus>
            </div>

            <div class="form-group">
                <label for="mot_de_passe">Mot de passe</label>
                <div class="password-wrapper">
                    <input type="password" id="mot_de_passe" name="mot_de_passe" class="form-control" required>
                    <button type="button" class="password-toggle-btn" onclick="togglePasswordVisibility(this)" aria-label="Afficher le mot de passe" title="Afficher le mot de passe">
                        <svg class="eye-open" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                            <circle cx="12" cy="12" r="3"></circle>
                        </svg>
                        <svg class="eye-closed" style="display:none;" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path>
                            <line x1="1" y1="1" x2="23" y2="23"></line>
                        </svg>
                    </button>
                </div>
            </div>

            <button type="submit" class="btn btn-primary">Se connecter</button>
        </form>

        <div style="margin-top: 1.75rem; padding-top: 1.25rem; border-top: 1px solid var(--bordure); text-align: center;">
            <p style="color: var(--texte-2); font-size: 14px; margin-bottom: .75rem;">Besoin d'assistance informatique ?</p>
            <a href="/dcsi/demande.php" class="btn btn-outline" style="width: 100%; justify-content: center;">
                📩 Déposer une demande d'intervention
            </a>
        </div>
    </div>
    </div>
    <footer class="main-footer portal-footer">
        &copy; <?= date('Y') ?> Ministère de la Communication et des Médias (DCSI) – Tous droits réservés.
    </footer>
</div>

<script>
function togglePasswordVisibility(button) {
    const input = document.getElementById('mot_de_passe');
    if (!input) return;
    const eyeOpen = button.querySelector('.eye-open');
    const eyeClosed = button.querySelector('.eye-closed');
    const isPassword = input.type === 'password';

    input.type = isPassword ? 'text' : 'password';
    if (eyeOpen) eyeOpen.style.display = isPassword ? 'none' : 'block';
    if (eyeClosed) eyeClosed.style.display = isPassword ? 'block' : 'none';

    const label = isPassword ? 'Masquer le mot de passe' : 'Afficher le mot de passe';
    button.setAttribute('aria-label', label);
    button.setAttribute('title', label);
}
</script>
</body>
</html>
