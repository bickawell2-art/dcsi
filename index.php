<?php
/**
 * Point d'entrée : redirige vers l'espace approprié selon le rôle.
 */
require_once __DIR__ . '/includes/init.php';

if (isset($_SESSION['user_id'])) {
    if ($_SESSION['user_role'] === 'admin') {
        header('Location: /dcsi/admin/index.php');
    } else {
        header('Location: /dcsi/agent/index.php');
    }
    exit;
}

header('Location: /dcsi/login.php');
exit;
