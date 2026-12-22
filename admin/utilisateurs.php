<?php
/**
 * Gestion des utilisateurs (côté administrateur).
 * CRUD complet sur les comptes agents et administrateurs.
 */
require_once __DIR__ . '/../includes/init.php';
require_role('admin');

$pdo = getDB();

// ─── Actions POST ───
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $nom         = trim($_POST['nom'] ?? '');
        $prenom      = trim($_POST['prenom'] ?? '');
        $identifiant = trim($_POST['identifiant'] ?? '');
        $mot_de_passe= $_POST['mot_de_passe'] ?? '';
        $role        = in_array($_POST['role'] ?? '', ['agent', 'admin']) ? $_POST['role'] : 'agent';

        if ($nom && $prenom && $identifiant && strlen($mot_de_passe) >= 6) {
            // Vérifier unicité de l'identifiant
            $check = $pdo->prepare('SELECT COUNT(*) FROM utilisateurs WHERE identifiant = :ident');
            $check->execute([':ident' => $identifiant]);
            if ($check->fetchColumn() > 0) {
                flash('danger', 'Cet identifiant est déjà utilisé.');
            } else {
                $hash = password_hash($mot_de_passe, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare(
                    'INSERT INTO utilisateurs (nom, prenom, identifiant, mot_de_passe_hash, role)
                     VALUES (:nom, :prenom, :ident, :hash, :role)'
                );
                $stmt->execute([
                    ':nom'    => $nom,
                    ':prenom' => $prenom,
                    ':ident'  => $identifiant,
                    ':hash'   => $hash,
                    ':role'   => $role,
                ]);
                log_action('creation_utilisateur', 'utilisateurs', (int)$pdo->lastInsertId());
                flash('success', "Compte « $identifiant » créé avec succès.");
            }
        } else {
            flash('danger', 'Tous les champs sont requis (mot de passe : 6 caractères minimum).');
        }
    } elseif ($action === 'toggle') {
        $uid   = (int)($_POST['user_id'] ?? 0);
        $actif = (int)($_POST['actif'] ?? 0);
        if ($uid > 0 && $uid !== current_user_id()) {
            $pdo->prepare('UPDATE utilisateurs SET actif = :actif WHERE id = :id')
                ->execute([':actif' => $actif, ':id' => $uid]);
            log_action($actif ? 'activation_utilisateur' : 'desactivation_utilisateur', 'utilisateurs', $uid);
            flash('success', 'Compte mis à jour.');
        }
    } elseif ($action === 'reset_password') {
        $uid     = (int)($_POST['user_id'] ?? 0);
        $newPass = $_POST['nouveau_mot_de_passe'] ?? '';
        if ($uid > 0 && strlen($newPass) >= 6) {
            $hash = password_hash($newPass, PASSWORD_DEFAULT);
            $pdo->prepare('UPDATE utilisateurs SET mot_de_passe_hash = :hash WHERE id = :id')
                ->execute([':hash' => $hash, ':id' => $uid]);
            log_action('reinitialisation_mdp', 'utilisateurs', $uid);
            flash('success', 'Mot de passe réinitialisé avec succès.');
        } else {
            flash('danger', 'Le nouveau mot de passe doit contenir au moins 6 caractères.');
        }
    }

    header('Location: /dcsi/admin/utilisateurs.php');
    exit;
}

// ─── Liste des utilisateurs ───
$utilisateurs = $pdo->query(
    'SELECT id, nom, prenom, identifiant, role, actif, date_creation
     FROM utilisateurs ORDER BY role, nom'
)->fetchAll();

$pageTitle = 'DCSI – Gestion des utilisateurs';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="page-title">
    Gestion des utilisateurs
    <small><?= count($utilisateurs) ?> compte(s) enregistré(s)</small>
</h1>

<!-- Formulaire de création -->
<div class="card" style="margin-bottom:1.25rem;">
    <div class="card-header"><h2>Créer un compte</h2></div>
    <div class="card-body">
        <form method="POST" action="">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">
            <div class="form-row">
                <div class="form-group">
                    <label for="nom">Nom <span class="required">*</span></label>
                    <input type="text" id="nom" name="nom" class="form-control" required>
                </div>
                <div class="form-group">
                    <label for="prenom">Prénom <span class="required">*</span></label>
                    <input type="text" id="prenom" name="prenom" class="form-control" required>
                </div>
                <div class="form-group">
                    <label for="identifiant">Identifiant <span class="required">*</span></label>
                    <input type="text" id="identifiant" name="identifiant" class="form-control" required>
                </div>
                <div class="form-group">
                    <label for="mot_de_passe">Mot de passe <span class="required">*</span></label>
                    <div class="password-wrapper">
                        <input type="password" id="mot_de_passe" name="mot_de_passe" class="form-control" minlength="6" required autocomplete="new-password">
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
                <div class="form-group">
                    <label for="role">Rôle</label>
                    <select id="role" name="role" class="form-control">
                        <option value="agent">Agent</option>
                        <option value="admin">Administrateur</option>
                    </select>
                </div>
            </div>
            <button type="submit" class="btn btn-success">Créer le compte</button>
        </form>
    </div>
</div>

<!-- Liste -->
<div class="card">
    <div class="card-header"><h2>Comptes existants</h2></div>
    <div class="card-body" style="padding:0;">
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>Nom</th>
                        <th>Prénom</th>
                        <th>Identifiant</th>
                        <th>Rôle</th>
                        <th>Actif</th>
                        <th>Créé le</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($utilisateurs as $u): ?>
                    <tr style="<?= !$u['actif'] ? 'opacity:.5;' : '' ?>">
                        <td><?= h($u['nom']) ?></td>
                        <td><?= h($u['prenom']) ?></td>
                        <td><strong><?= h($u['identifiant']) ?></strong></td>
                        <td>
                            <span class="role-badge role-<?= $u['role'] ?>">
                                <?= $u['role'] === 'admin' ? 'Admin' : 'Agent' ?>
                            </span>
                        </td>
                        <td><?= $u['actif'] ? '✅' : '❌' ?></td>
                        <td><?= h($u['date_creation']) ?></td>
                        <td>
                            <?php if ($u['id'] !== current_user_id()): ?>
                                <form method="POST" action="" style="display:inline;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="toggle">
                                    <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                    <input type="hidden" name="actif" value="<?= $u['actif'] ? 0 : 1 ?>">
                                    <button type="submit" class="btn btn-sm <?= $u['actif'] ? 'btn-danger' : 'btn-success' ?>"
                                            onclick="return confirm('<?= $u['actif'] ? 'Désactiver' : 'Réactiver' ?> ce compte ?')">
                                        <?= $u['actif'] ? 'Désactiver' : 'Activer' ?>
                                    </button>
                                </form>
                                <form method="POST" action="" style="display:inline-flex; gap:.3rem; align-items:center; margin-left:.3rem;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="reset_password">
                                    <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                    <input type="password" name="nouveau_mot_de_passe" placeholder="Nouveau MDP (6+)" minlength="6" required
                                           class="form-control" style="width:135px; padding:.25rem .45rem; font-size:.8rem;" autocomplete="new-password">
                                    <button type="submit" class="btn btn-sm btn-primary"
                                            onclick="return confirm('Réinitialiser le mot de passe de <?= h(addslashes($u['prenom'] . ' ' . $u['nom'])) ?> ?')">
                                        🔑 Réinitialiser
                                    </button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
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

<?php require __DIR__ . '/../includes/footer.php'; ?>
