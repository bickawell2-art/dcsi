<?php
/**
 * Initialisation de la session sécurisée et fonctions utilitaires.
 */

// Démarrer la session sécurisée
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Strict');
    session_start();
}

require_once __DIR__ . '/../config/database.php';

/* ─── CSRF ─── */

/**
 * Génère (ou renvoie) le jeton CSRF de la session courante.
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Renvoie un champ caché HTML contenant le jeton CSRF.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token()) . '">';
}

/**
 * Vérifie le jeton CSRF soumis. Termine le script si invalide.
 */
function csrf_verify(): void
{
    if (
        empty($_POST['csrf_token']) ||
        !hash_equals(csrf_token(), $_POST['csrf_token'])
    ) {
        http_response_code(403);
        exit('Erreur CSRF : jeton invalide.');
    }
}

/* ─── Session utilisateur ─── */

/**
 * Vérifie que l'utilisateur est connecté, sinon redirige vers la page de connexion.
 */
function require_login(): void
{
    if (!isset($_SESSION['user_id'])) {
        header('Location: /dcsi/login.php');
        exit;
    }
}

/**
 * Vérifie que l'utilisateur connecté a le rôle requis, sinon erreur 403.
 */
function require_role(string $role): void
{
    require_login();
    if ($_SESSION['user_role'] !== $role) {
        http_response_code(403);
        exit('Accès interdit : rôle « ' . htmlspecialchars($role) . ' » requis.');
    }
}

/**
 * Retourne l'identifiant numérique de l'utilisateur connecté.
 */
function current_user_id(): int
{
    return (int)$_SESSION['user_id'];
}

/**
 * Retourne le rôle de l'utilisateur connecté ('agent' ou 'admin').
 */
function current_user_role(): string
{
    return $_SESSION['user_role'] ?? '';
}

/* ─── Journalisation ─── */

/**
 * Enregistre une action dans le journal (traçabilité).
 */
function log_action(string $action, ?string $table = null, ?int $enregistrement_id = null): void
{
    $pdo = getDB();
    $stmt = $pdo->prepare(
        'INSERT INTO journal_actions (utilisateur_id, action, table_concernee, enregistrement_id)
         VALUES (:uid, :action, :tbl, :eid)'
    );
    $stmt->execute([
        ':uid'    => $_SESSION['user_id'] ?? null,
        ':action' => $action,
        ':tbl'    => $table,
        ':eid'    => $enregistrement_id,
    ]);
}

/* ─── Helpers d'affichage ─── */

/**
 * Échappe une valeur pour un affichage HTML sûr (anti-XSS).
 */
function h($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/**
 * Flash messages : stocker un message pour la prochaine page.
 */
function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

/**
 * Récupère et supprime les flash messages.
 */
function get_flashes(): array
{
    $flashes = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $flashes;
}

/* ─── Notifications ─── */

/**
 * Crée une notification pour un utilisateur spécifique.
 */
function create_notification(int $utilisateur_id, string $type, ?int $reference_id, string $texte): void
{
    $pdo = getDB();
    $stmt = $pdo->prepare(
        'INSERT INTO notifications (utilisateur_id, type, reference_id, texte, lue, date_creation)
         VALUES (:uid, :type, :ref, :texte, 0, NOW())'
    );
    $stmt->execute([
        ':uid'   => $utilisateur_id,
        ':type'  => $type,
        ':ref'   => $reference_id,
        ':texte' => $texte,
    ]);
}

/**
 * Notifie tous les administrateurs actifs (ex: nouvelle demande déposée).
 */
function notify_admins(string $type, ?int $reference_id, string $texte): void
{
    $pdo = getDB();
    $admins = $pdo->query("SELECT id FROM utilisateurs WHERE role = 'admin' AND actif = 1")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($admins as $admin_id) {
        create_notification((int)$admin_id, $type, $reference_id, $texte);
    }
}

/**
 * Compte les notifications non lues d'un utilisateur (optionnellement filtrées par type).
 */
function count_unread_notifications(int $utilisateur_id, ?string $type = null): int
{
    $pdo = getDB();
    if ($type !== null) {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE utilisateur_id = :uid AND type = :type AND lue = 0');
        $stmt->execute([':uid' => $utilisateur_id, ':type' => $type]);
    } else {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE utilisateur_id = :uid AND lue = 0');
        $stmt->execute([':uid' => $utilisateur_id]);
    }
    return (int)$stmt->fetchColumn();
}

/**
 * Marque comme lues les notifications d'un utilisateur (optionnellement par type et référence).
 */
function mark_notifications_read(int $utilisateur_id, ?string $type = null, ?int $reference_id = null): void
{
    $pdo = getDB();
    $sql = 'UPDATE notifications SET lue = 1 WHERE utilisateur_id = :uid AND lue = 0';
    $params = [':uid' => $utilisateur_id];
    if ($type !== null) {
        $sql .= ' AND type = :type';
        $params[':type'] = $type;
    }
    if ($reference_id !== null) {
        $sql .= ' AND reference_id = :ref';
        $params[':ref'] = $reference_id;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
}

/**
 * Compte les demandes en attente de traitement (pour l'admin ou l'agent).
 */
function count_nouvelles_demandes(): int
{
    $pdo = getDB();
    return (int)$pdo->query("SELECT COUNT(*) FROM demandes_intervention WHERE statut = 'nouvelle'")->fetchColumn();
}

function count_agent_interventions_en_cours(int $agent_id): int
{
    $pdo = getDB();
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM interventions
         WHERE (agent_designe_id = :aid1 OR cree_par = :aid2)
           AND archivee = 0 AND date_fin IS NULL"
    );
    $stmt->execute([':aid1' => $agent_id, ':aid2' => $agent_id]);
    return (int)$stmt->fetchColumn();
}

/* ─── Formatage badges Demandes ─── */

/**
 * Renvoie le badge HTML correspondant au statut d'une demande.
 */
function format_statut_demande(string $statut): string
{
    $labels = [
        'nouvelle'   => 'Nouvelle',
        'affectee'   => 'Affectée',
        'en_cours'   => 'En cours',
        'en_attente' => 'En attente',
        'resolue'    => 'Résolue',
        'cloturee'   => 'Clôturée',
        'rejetee'    => 'Rejetée',
    ];
    $libelle = $labels[$statut] ?? ucfirst($statut);
    return '<span class="badge badge-statut badge-' . htmlspecialchars($statut) . '">' . htmlspecialchars($libelle) . '</span>';
}

/**
 * Renvoie le badge HTML correspondant à la priorité d'une demande.
 */
function format_priorite_demande(string $priorite): string
{
    $labels = [
        'basse'   => 'Basse',
        'normale' => 'Normale',
        'haute'   => 'Haute',
        'urgente' => 'Urgente',
    ];
    $libelle = $labels[$priorite] ?? ucfirst($priorite);
    return '<span class="badge badge-prio badge-prio-' . htmlspecialchars($priorite) . '">' . htmlspecialchars($libelle) . '</span>';
}

