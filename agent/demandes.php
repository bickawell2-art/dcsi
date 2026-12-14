<?php
/**
 * Espace Agent : Les demandes usagers sont gérées exclusivement par l'administrateur.
 * L'agent est redirigé vers ses interventions.
 */
require_once __DIR__ . '/../includes/init.php';
require_role('agent');

header('Location: /dcsi/agent/interventions.php');
exit;
