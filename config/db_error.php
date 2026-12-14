<?php
/**
 * Vue d'aide diagnostique en cas d'erreur de connexion à la base de données MySQL.
 */
$errorMessage = isset($e) && $e instanceof Exception ? $e->getMessage() : 'Serveur MySQL injoignable.';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DCSI – Service MySQL non démarré</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Source+Sans+3:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/dcsi/assets/css/style.css?v=<?= @filemtime(__DIR__ . '/../assets/css/style.css') ?: '20261204' ?>">
    <style>
        .db-error-wrapper {
            position: relative;
            z-index: 1;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background-color: transparent;
            padding: 1.5rem;
        }
        .db-error-card {
            background-color: rgba(255, 255, 255, 0.88);
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            border: 1px solid var(--bordure);
            border-radius: 8px;
            box-shadow: none;
            padding: 2.5rem 2rem;
            max-width: 600px;
            width: 100%;
        }
        .db-error-card h1 {
            font-size: 24px;
            font-weight: 700;
            color: var(--vert-profond);
            margin-bottom: 0.75rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        .step-list {
            background-color: var(--fond);
            border: 1px solid var(--bordure);
            border-radius: 6px;
            padding: 1.25rem 1.5rem;
            margin: 1.25rem 0;
        }
        .step-list ol {
            margin-left: 1.2rem;
        }
        .step-list li {
            margin-bottom: 0.6rem;
            font-size: 15px;
            color: var(--texte);
            line-height: 1.4;
        }
        .step-list li strong {
            color: var(--vert-profond);
        }
        .error-technical {
            background: #FBE9E7;
            border-left: 4px solid var(--rouge);
            padding: 0.75rem 1rem;
            border-radius: 4px;
            font-family: var(--font-mono);
            font-size: 13px;
            color: #8C1D18;
            margin: 1rem 0;
            word-break: break-word;
        }
        @media (max-width: 600px) {
            .db-error-wrapper { padding: 1rem; }
            .db-error-card { padding: 1.5rem 1.15rem; }
            .db-error-card h1 { font-size: 20px; }
        }
    </style>
</head>
<body>
<div class="db-error-wrapper">
    <div class="db-error-card">
        <h1>⚠️ Service MySQL non démarré dans XAMPP</h1>
        <p style="color: var(--texte); font-size: 16px;">
            Le serveur web Apache fonctionne correctement, mais <strong>MySQL n'est pas actif</strong>. L'application ne peut donc pas se connecter à la base de données.
        </p>

        <div class="error-technical">
            <strong>Détail :</strong> <?= htmlspecialchars($errorMessage) ?>
        </div>

        <div class="step-list">
            <h3 style="font-size: 15px; font-weight: 700; color: var(--vert-profond); margin-bottom: 0.75rem;">
                👉 Solution rapide :
            </h3>
            <ol>
                <li>Ouvrez le <strong>Panneau de configuration XAMPP</strong> (<em>XAMPP Control Panel</em>).</li>
                <li>Sur la ligne <strong>MySQL</strong>, cliquez sur le bouton <strong>« Start »</strong> (le voyant doit passer au vert).</li>
                <li>Une fois le voyant vert allumé, cliquez sur le bouton ci-dessous pour recharger.</li>
            </ol>
        </div>

        <div style="display: flex; gap: 0.75rem; flex-wrap: wrap; margin-top: 1.5rem;">
            <button onclick="window.location.reload();" class="btn btn-primary" style="flex: 1;">
                🔄 Réessayer la connexion
            </button>
            <a href="/dcsi/ouvrir_application.html" class="btn btn-outline">
                Accueil
            </a>
        </div>
    </div>
</div>
</body>
</html>

