<?php
/**
 * Portail Usager : Dépôt des demandes d'intervention informatique.
 * Accessible sans authentification requise.
 */
require_once __DIR__ . '/includes/init.php';

$pdo = getDB();

// Chargement des listes de référence pour le formulaire
$directions = $pdo->query('SELECT id, libelle FROM directions WHERE actif = 1 ORDER BY libelle')->fetchAll();
$sites      = $pdo->query('SELECT id, libelle FROM sites WHERE actif = 1 ORDER BY libelle')->fetchAll();
$types      = $pdo->query('SELECT id, libelle FROM types_intervention WHERE actif = 1 ORDER BY libelle')->fetchAll();

$errors = [];
$successDemande = null;

// ─── Traitement soumission nouvelle demande ───
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_demande'])) {
    csrf_verify();

    $nom          = trim($_POST['demandeur_nom'] ?? '');
    $prenom       = trim($_POST['demandeur_prenom'] ?? '');
    $email        = trim($_POST['demandeur_email'] ?? '');
    $telephone    = trim($_POST['demandeur_telephone'] ?? '');
    $direction_id = (int)($_POST['direction_id'] ?? 0);
    $bureau       = trim($_POST['bureau'] ?? '');
    $site_id      = (int)($_POST['site_id'] ?? 0) ?: null;
    $type_id      = (int)($_POST['type_id'] ?? 0) ?: null;
    $priorite     = $_POST['priorite'] ?? 'normale';
    $objet        = trim($_POST['objet'] ?? '');
    $description  = trim($_POST['description'] ?? '');

    // Validations
    if ($nom === '')          $errors[] = 'Votre nom est obligatoire.';
    if ($direction_id < 1)    $errors[] = 'Veuillez sélectionner votre direction.';
    if ($bureau === '')       $errors[] = 'Le numéro ou nom de votre bureau est obligatoire.';
    if ($objet === '')        $errors[] = 'L\'objet de votre demande est obligatoire.';
    if ($description === '')  $errors[] = 'La description détaillée du problème est obligatoire.';

    if (!in_array($priorite, ['basse', 'normale', 'haute', 'urgente'], true)) {
        $priorite = 'normale';
    }

    if (empty($errors)) {
        // Génération numéro unique : DEM-AAAA-XXXXX
        $annee = date('Y');
        $stmtMax = $pdo->prepare(
            "SELECT MAX(CAST(SUBSTRING_INDEX(numero, '-', -1) AS UNSIGNED)) AS max_num
             FROM demandes_intervention WHERE numero LIKE :prefix"
        );
        $stmtMax->execute([':prefix' => "DEM-$annee-%"]);
        $maxNum = $stmtMax->fetchColumn();
        $numero = 'DEM-' . $annee . '-' . str_pad(($maxNum ?: 0) + 1, 5, '0', STR_PAD_LEFT);

        $stmtIns = $pdo->prepare(
            'INSERT INTO demandes_intervention
             (numero, demandeur_nom, demandeur_prenom, demandeur_email, demandeur_telephone,
              direction_id, bureau, site_id, type_id, priorite, objet, description,
              statut, date_demande)
             VALUES
             (:numero, :nom, :prenom, :email, :tel,
              :dir_id, :bureau, :site_id, :type_id, :prio, :objet, :description,
              "nouvelle", NOW())'
        );
        $stmtIns->execute([
            ':numero'      => $numero,
            ':nom'         => $nom,
            ':prenom'      => $prenom ?: null,
            ':email'       => $email ?: null,
            ':tel'         => $telephone ?: null,
            ':dir_id'      => $direction_id,
            ':bureau'      => $bureau,
            ':site_id'     => $site_id,
            ':type_id'     => $type_id,
            ':prio'        => $priorite,
            ':objet'       => $objet,
            ':description' => $description,
        ]);

        $demandeId = (int)$pdo->lastInsertId();

        // Traçabilité
        log_action('creation_demande', 'demandes_intervention', $demandeId);

        // Notification de tous les administrateurs
        $demandeurComplet = trim("$prenom $nom");
        notify_admins(
            'nouvelle_demande',
            $demandeId,
            "Nouvelle demande $numero déposée par $demandeurComplet (Bureau $bureau)"
        );

        $successDemande = [
            'id'     => $demandeId,
            'numero' => $numero,
            'nom'    => $demandeurComplet,
            'objet'  => $objet,
        ];
    }
}

$pageTitle = 'DCSI – Portail d\'assistance usager';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Demande d'intervention informatique par l'usager – Service DCSI">
    <title><?= h($pageTitle) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Source+Sans+3:ital,wght@0,300;0,400;0,600;0,700;0,800;1,400;1,600;1,700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/dcsi/assets/css/style.css?v=<?= @filemtime(__DIR__ . '/assets/css/style.css') ?: '20261204' ?>">
</head>
<body>

<header class="portal-header">
    <a href="/dcsi/demande.php" class="portal-logo-wrap">
        <img src="/dcsi/assets/images/embleme_gabon.png" alt="République Gabonaise – DCSI" class="portal-logo-emblem">
        <span class="portal-logo-text">
            <strong>DCSI</strong>
            <span>Ministère de la Communication et des Médias</span>
        </span>
    </a>
    <div>
        <?php if (isset($_SESSION['user_id'])): ?>
            <a href="/dcsi/<?= $_SESSION['user_role'] === 'admin' ? 'admin' : 'agent' ?>/index.php" class="btn btn-primary btn-sm">
                Mon Espace (<?= $_SESSION['user_role'] === 'admin' ? 'Admin' : 'Agent' ?>) →
            </a>
        <?php else: ?>
            <a href="/dcsi/login.php" class="btn btn-outline btn-sm">
                🔒 Espace Techniciens / Admin
            </a>
        <?php endif; ?>
    </div>
</header>

<div class="portal-hero">
    <h1>Assistance & Interventions DCSI</h1>
    <p>Signalez un dysfonctionnement matériel, logiciel ou réseau dans votre bureau.</p>
</div>

<main class="portal-container">
    <?php foreach (get_flashes() as $flash): ?>
        <div class="alert alert-<?= h($flash['type']) ?>">
            <?= h($flash['message']) ?>
        </div>
    <?php endforeach; ?>

    <?php if ($successDemande): ?>
        <!-- Écran de succès immédiat -->
        <div class="success-box">
            <div style="font-size: 3rem; margin-bottom:.5rem;">✅</div>
            <h2 style="font-size: 1.6rem; color: var(--vert-profond);">Votre demande a été transmise !</h2>
            <p style="color: var(--texte-2); max-width: 600px; margin: .5rem auto 0;">
                Le service informatique DCSI a bien reçu votre demande. Un technicien vous sera assigné dans les plus brefs délais.
            </p>

            <div class="success-num">
                <?= h($successDemande['numero']) ?>
            </div>

            <p style="font-size: 14px; color: var(--texte-2);">
                Conservez ce numéro de référence pour vos échanges avec le service DCSI.
            </p>

            <div style="margin-top: 1.8rem; display: flex; justify-content: center; gap: 1rem; flex-wrap: wrap;">
                <a href="/dcsi/demande.php" class="btn btn-primary">
                    ➕ Déposer une nouvelle demande
                </a>
            </div>
        </div>
    <?php else: ?>
        <!-- Formulaire de nouvelle demande -->
        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger">
                <strong>Merci de corriger les erreurs suivantes :</strong>
                <ul style="margin:.3rem 0 0 1.2rem">
                    <?php foreach ($errors as $e): ?>
                        <li><?= h($e) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <div class="card">
            <div class="card-header">
                <h2>📝 Formulaire de demande d'intervention</h2>
                <span style="font-size: 13px; color: var(--texte-2);">Tous les champs marqués d'un <span class="required">*</span> sont obligatoires</span>
            </div>
            <div class="card-body">
                <form method="POST" action="/dcsi/demande.php">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action_demande" value="1">

                        <h3 style="font-size: 1rem; text-transform: uppercase; letter-spacing: .5px; color: var(--vert-profond); margin-bottom: 1rem;">
                            1. Vos coordonnées (Demandeur)
                        </h3>

                        <div class="form-row">
                            <div class="form-group">
                                <label for="demandeur_nom">Nom <span class="required">*</span></label>
                                <input type="text" id="demandeur_nom" name="demandeur_nom" class="form-control"
                                       placeholder="ex. Dupont" value="<?= h($_POST['demandeur_nom'] ?? '') ?>" required>
                            </div>
                            <div class="form-group">
                                <label for="demandeur_prenom">Prénom</label>
                                <input type="text" id="demandeur_prenom" name="demandeur_prenom" class="form-control"
                                       placeholder="ex. Jean" value="<?= h($_POST['demandeur_prenom'] ?? '') ?>">
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-group">
                                <label for="demandeur_email">Adresse Email</label>
                                <input type="email" id="demandeur_email" name="demandeur_email" class="form-control"
                                       placeholder="jean.dupont@organisme.gouv" value="<?= h($_POST['demandeur_email'] ?? '') ?>">
                            </div>
                            <div class="form-group">
                                <label for="demandeur_telephone">Téléphone ou Poste interne</label>
                                <input type="text" id="demandeur_telephone" name="demandeur_telephone" class="form-control"
                                       placeholder="ex. 4022 ou 06 12 34 56 78" value="<?= h($_POST['demandeur_telephone'] ?? '') ?>">
                            </div>
                        </div>

                        <h3 style="font-size: 1rem; text-transform: uppercase; letter-spacing: .5px; color: var(--vert-profond); margin: 1.5rem 0 1rem;">
                            2. Localisation du besoin
                        </h3>

                        <div class="form-row">
                            <div class="form-group">
                                <label for="direction_id">Direction <span class="required">*</span></label>
                                <select id="direction_id" name="direction_id" class="form-control" required>
                                    <option value="">-- Sélectionnez votre direction --</option>
                                    <?php foreach ($directions as $dir): ?>
                                        <option value="<?= $dir['id'] ?>" <?= (int)($_POST['direction_id'] ?? 0) === (int)$dir['id'] ? 'selected' : '' ?>>
                                            <?= h($dir['libelle']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="form-group">
                                <label for="bureau">Bureau <span class="required">*</span></label>
                                <input type="text" id="bureau" name="bureau" class="form-control"
                                       placeholder="ex. Bâtiment B, Bureau 204" value="<?= h($_POST['bureau'] ?? '') ?>" required>
                            </div>

                            <div class="form-group">
                                <label for="site_id">Site géographique</label>
                                <select id="site_id" name="site_id" class="form-control">
                                    <option value="">-- Non spécifié --</option>
                                    <?php foreach ($sites as $s): ?>
                                        <option value="<?= $s['id'] ?>" <?= (int)($_POST['site_id'] ?? 0) === (int)$s['id'] ? 'selected' : '' ?>>
                                            <?= h($s['libelle']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <h3 style="font-size: 1rem; text-transform: uppercase; letter-spacing: .5px; color: var(--vert-profond); margin: 1.5rem 0 1rem;">
                            3. Description du problème
                        </h3>

                        <div class="form-row">
                            <div class="form-group">
                                <label for="type_id">Type de panne / Catégorie</label>
                                <select id="type_id" name="type_id" class="form-control">
                                    <option value="">-- Sélectionnez une catégorie --</option>
                                    <?php foreach ($types as $t): ?>
                                        <option value="<?= $t['id'] ?>" <?= (int)($_POST['type_id'] ?? 0) === (int)$t['id'] ? 'selected' : '' ?>>
                                            <?= h($t['libelle']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="form-group">
                                <label for="priorite">Niveau d'urgence</label>
                                <select id="priorite" name="priorite" class="form-control">
                                    <option value="basse" <?= ($_POST['priorite'] ?? '') === 'basse' ? 'selected' : '' ?>>🟢 Basse (bloque peu le travail)</option>
                                    <option value="normale" <?= ($_POST['priorite'] ?? 'normale') === 'normale' ? 'selected' : '' ?>>🔵 Normale</option>
                                    <option value="haute" <?= ($_POST['priorite'] ?? '') === 'haute' ? 'selected' : '' ?>>🟠 Haute (travail très perturbé)</option>
                                    <option value="urgente" <?= ($_POST['priorite'] ?? '') === 'urgente' ? 'selected' : '' ?>>🔴 Urgente (panne totale / critique)</option>
                                </select>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="objet">Objet du problème <span class="required">*</span></label>
                            <input type="text" id="objet" name="objet" class="form-control"
                                   placeholder="ex. Écran qui ne s'allume plus, Imprimante bloquée..."
                                   value="<?= h($_POST['objet'] ?? '') ?>" required>
                        </div>

                        <div class="form-group">
                            <label for="description">Description détaillée <span class="required">*</span></label>
                            <textarea id="description" name="description" class="form-control" rows="5"
                                      placeholder="Décrivez précisément les symptômes observés, les messages d'erreur affichés et les circonstances du problème (texte uniquement)..." required><?= h($_POST['description'] ?? '') ?></textarea>
                            <small style="color:var(--color-text-muted); font-size:.78rem;">Note : Conformément aux consignes de sécurité DCSI, aucune pièce jointe n'est autorisée.</small>
                        </div>

                        <div class="form-actions" style="justify-content: flex-end; margin-top: 1.5rem;">
                            <button type="submit" class="btn btn-primary btn-lg" style="padding: .75rem 2rem; font-size: 1rem;">
                                🚀 Envoyer ma demande d'intervention
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        <?php endif; ?>
</main>

<footer class="main-footer portal-footer">
    &copy; <?= date('Y') ?> Ministère de la Communication et des Médias (DCSI) – Tous droits réservés.
</footer>

</body>
</html>
