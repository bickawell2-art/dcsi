<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="DCSI – Gestion des interventions du service informatique">
    <title><?= h($pageTitle ?? 'DCSI') ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Source+Sans+3:ital,wght@0,300;0,400;0,600;0,700;0,800;1,400;1,600;1,700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/dcsi/assets/css/style.css?v=<?= @filemtime(__DIR__ . '/../assets/css/style.css') ?: '20261204' ?>">
</head>
<body class="<?= isset($_SESSION['user_id']) ? 'has-sidebar' : '' ?>">
<?php if (isset($_SESSION['user_id'])): 
    $currentUri = $_SERVER['REQUEST_URI'] ?? '';
    $cntNouvelles = $_SESSION['user_role'] === 'admin' ? count_nouvelles_demandes() : 0;
    $cntAdminIntervNotifs = $_SESSION['user_role'] === 'admin' ? count_unread_notifications(current_user_id(), 'nouvelle_fiche') : 0;
    $cntAgentEnCours = $_SESSION['user_role'] === 'agent' ? count_agent_interventions_en_cours(current_user_id()) : 0;
?>
<header class="main-header">
    <div class="header-inner">
        <div class="header-top">
            <a href="/dcsi/<?= $_SESSION['user_role'] === 'admin' ? 'admin' : 'agent' ?>/index.php" class="logo-brand-block">
                <img src="/dcsi/assets/images/embleme_gabon.png" alt="République Gabonaise – DCSI" class="logo-emblem-wide">
                <div>
                    <div class="logo-brand-title">DCSI</div>
                    <div class="logo-brand-subtitle">Ministère de la Communication et des Médias</div>
                </div>
            </a>
            <button type="button" class="menu-toggle" id="menuToggle" aria-expanded="false" aria-controls="mobileNav" aria-label="Ouvrir le menu de navigation">
                <svg class="icon-menu" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <line x1="3" y1="6" x2="21" y2="6"></line>
                    <line x1="3" y1="12" x2="21" y2="12"></line>
                    <line x1="3" y1="18" x2="21" y2="18"></line>
                </svg>
                <svg class="icon-close" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <line x1="18" y1="6" x2="6" y2="18"></line>
                    <line x1="6" y1="6" x2="18" y2="18"></line>
                </svg>
            </button>
        </div>
        <div class="header-collapsible" id="mobileNav">
            <nav class="main-nav">
                <?php if ($_SESSION['user_role'] === 'agent'): ?>
                    <a href="/dcsi/agent/index.php" class="<?= strpos($currentUri, '/agent/index.php') !== false ? 'active' : '' ?>">Tableau de bord</a>
                    <a href="/dcsi/agent/intervention_new.php" class="<?= strpos($currentUri, 'intervention_new.php') !== false ? 'active' : '' ?>">Nouvelle fiche</a>
                    <a href="/dcsi/agent/interventions.php" class="<?= strpos($currentUri, '/agent/interventions.php') !== false ? 'active' : '' ?>">
                        Mes interventions<?= $cntAgentEnCours > 0 ? ' <span class="nav-pill-count">' . $cntAgentEnCours . '</span>' : '' ?>
                    </a>
                <?php else: ?>
                    <a href="/dcsi/admin/index.php" class="<?= strpos($currentUri, '/admin/index.php') !== false ? 'active' : '' ?>">Tableau de bord</a>
                    <a href="/dcsi/admin/demandes.php" class="<?= strpos($currentUri, '/admin/demandes') !== false ? 'active' : '' ?>">
                        Demandes<?= $cntNouvelles > 0 ? ' <span class="nav-pill-count">' . $cntNouvelles . '</span>' : '' ?>
                    </a>
                    <a href="/dcsi/admin/interventions.php" class="<?= strpos($currentUri, '/admin/interventions') !== false ? 'active' : '' ?>">
                        Interventions<?= $cntAdminIntervNotifs > 0 ? ' <span class="nav-pill-count">' . $cntAdminIntervNotifs . '</span>' : '' ?>
                    </a>
                    <a href="/dcsi/admin/bilan.php" class="<?= strpos($currentUri, '/admin/bilan') !== false ? 'active' : '' ?>">Bilan &amp; Pannes</a>
                    <a href="/dcsi/admin/utilisateurs.php" class="<?= strpos($currentUri, '/admin/utilisateurs.php') !== false ? 'active' : '' ?>">Utilisateurs</a>
                <?php endif; ?>
            </nav>
            <div class="header-user">
                <a href="/dcsi/demande.php" target="_blank" class="btn btn-outline btn-sm" title="Ouvrir le portail public usager">🌐 Portail usager</a>
                <div class="user-info">
                    <span class="user-badge"><?= h($_SESSION['user_prenom'] . ' ' . $_SESSION['user_nom']) ?></span>
                    <span class="role-badge role-<?= $_SESSION['user_role'] ?>"><?= $_SESSION['user_role'] === 'admin' ? 'Administrateur' : 'Agent' ?></span>
                </div>
                <a href="/dcsi/logout.php" class="btn-logout" title="Déconnexion">⏻ Déconnexion</a>
            </div>
        </div>
    </div>
</header>
<?php endif; ?>

<main class="main-content">
    <?php foreach (get_flashes() as $flash): ?>
        <div class="alert alert-<?= h($flash['type']) ?>">
            <?= h($flash['message']) ?>
        </div>
    <?php endforeach; ?>
