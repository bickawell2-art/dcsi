<?php
/**
 * Déconnexion : détruit la session et redirige vers la page de connexion.
 */
require_once __DIR__ . '/includes/init.php';

if (isset($_SESSION['user_id'])) {
    log_action('deconnexion', 'utilisateurs', $_SESSION['user_id']);
}

$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
}
session_destroy();

header('Location: /dcsi/login.php');
exit;
