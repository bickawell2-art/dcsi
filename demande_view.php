<?php
/**
 * Consultation détaillée et traitement d'une demande d'intervention (Admin).
 * Affectation d'un agent, mise à jour du statut, conversion en intervention.
 */
require_once __DIR__ . '/../includes/init.php';
require_role('admin');

$pdo = getDB();
$id = (int)($_GET['id'] ?? 0);

if ($id < 1) {
    header('Location: /dcsi/admin/demandes.php');
    exit;
}

// ─── Traitement de l'affectation de l'intervention à un agent ───
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_affecter'])) {
    csrf_verify();
    $agent_id = (int)($_POST['agent_assigne_id'] ?? 0);

    // Vérifier l'agent
    $stmtCheckAgent = $pdo->prepare("SELECT id, prenom, nom FROM utilisateurs WHERE id = :id AND role = 'agent' AND actif = 1");
    $stmtCheckAgent->execute([':id' => $agent_id]);
    $agent = $stmtCheckAgent->fetch();

    if ($agent) {
        $stmtDem = $pdo->prepare(
            'SELECT d.*, dir.libelle AS direction_libelle
             FROM demandes_intervention d
             JOIN directions dir ON dir.id = d.direction_id
             WHERE d.id = :id'
        );
        $stmtDem->execute([':id' => $id]);
        $dem = $stmtDem->fetch();

        if ($dem) {
            // Vérifier si une fiche d'intervention existe déjà pour cette demande
            $stmtExist = $pdo->prepare('SELECT id, numero FROM interventions WHERE demande_id = :did LIMIT 1');
            $stmtExist->execute([':did' => $id]);
            $existingInterv = $stmtExist->fetch();

            if ($existingInterv) {
                $stmtUpInterv = $pdo->prepare('UPDATE interventions SET agent_designe_id = :aid WHERE id = :iid');
                $stmtUpInterv->execute([':aid' => $agent_id, ':iid' => $existingInterv['id']]);

                $nouveauStatut = in_array($dem['statut'], ['nouvelle', 'rejetee'], true) ? 'affectee' : $dem['statut'];
                $stmtUp = $pdo->prepare(
                    'UPDATE demandes_intervention
                     SET agent_assigne_id = :aid,
                         statut = :statut,
                         date_affectation = IF(date_affectation IS NULL, NOW(), date_affectation)
                     WHERE id = :id'
                );
                $stmtUp->execute([':aid' => $agent_id, ':statut' => $nouveauStatut, ':id' => $id]);

                create_notification(
                    $agent_id,
                    'nouvelle_fiche',
                    (int)$existingInterv['id'],
                    "L'intervention {$existingInterv['numero']} vous a été affectée (Bureau : {$dem['bureau']})."
                );

                log_action('affectation_demande', 'demandes_intervention', $id);
                flash('success', "L'intervention {$existingInterv['numero']} a été réaffectée à {$agent['prenom']} {$agent['nom']}.");
            } else {
                $site_id = (int)($_POST['site_id'] ?? ($dem['site_id'] ?? 0));
                $type_id = (int)($_POST['type_id'] ?? ($dem['type_id'] ?? 0));

                if ($site_id < 1 || $type_id < 1) {
                    flash('danger', 'Veuillez sélectionner le site et le type d\'intervention pour créer et affecter la fiche à l\'agent.');
                    header('Location: /dcsi/admin/demande_view.php?id=' . $id);
                    exit;
                }

                // Générer le numéro unique INT-AAAA-XXXXX
                $annee = date('Y');
                $stmtMax = $pdo->prepare(
                    "SELECT MAX(CAST(SUBSTRING_INDEX(numero, '-', -1) AS UNSIGNED)) AS max_num
                     FROM interventions WHERE numero LIKE :prefix"
                );
                $stmtMax->execute([':prefix' => "INT-$annee-%"]);
                $maxNum = $stmtMax->fetchColumn();
                $numeroInterv = 'INT-' . $annee . '-' . str_pad(($maxNum ?: 0) + 1, 5, '0', STR_PAD_LEFT);

                $usagerNom = trim(($dem['demandeur_prenom'] ?? '') . ' ' . $dem['demandeur_nom']);
                $travauxInit = trim($dem['objet'] . "\n" . $dem['description']);
                $observationInit = "Suite à la demande usager N° {$dem['numero']} ({$dem['direction_libelle']})";

                $stmtIns = $pdo->prepare(
                    'INSERT INTO interventions
                     (demande_id, numero, date_demande, heure_demande, bureau, site_id,
                      type_id, agent_designe_id, travaux_executes, usager_nom_prenom,
                      observation, cree_par)
                     VALUES
                     (:demande_id, :numero, :date_demande, :heure_demande, :bureau, :site_id,
                      :type_id, :agent_designe_id, :travaux, :usager_nom,
                      :observation, :cree_par)'
                );
                $stmtIns->execute([
                    ':demande_id'       => $id,
                    ':numero'           => $numeroInterv,
                    ':date_demande'     => date('Y-m-d', strtotime($dem['date_demande'])),
                    ':heure_demande'    => date('H:i:s', strtotime($dem['date_demande'])),
                    ':bureau'           => $dem['bureau'],
                    ':site_id'          => $site_id,
                    ':type_id'          => $type_id,
                    ':agent_designe_id' => $agent_id,
                    ':travaux'          => $travauxInit,
                    ':usager_nom'       => $usagerNom ?: null,
                    ':observation'      => $observationInit,
                    ':cree_par'         => current_user_id(),
                ]);
                $newIntervId = (int)$pdo->lastInsertId();

                $nouveauStatut = in_array($dem['statut'], ['nouvelle', 'rejetee'], true) ? 'affectee' : $dem['statut'];
                $stmtUp = $pdo->prepare(
                    'UPDATE demandes_intervention
                     SET agent_assigne_id = :aid,
                         statut = :statut,
                         date_affectation = IF(date_affectation IS NULL, NOW(), date_affectation)
                     WHERE id = :id'
                );
                $stmtUp->execute([':aid' => $agent_id, ':statut' => $nouveauStatut, ':id' => $id]);

                create_notification(
                    $agent_id,
                    'nouvelle_fiche',
                    $newIntervId,
                    "L'intervention $numeroInterv vous a été affectée (Bureau : {$dem['bureau']})."
                );

                log_action('creation_fiche', 'interventions', $newIntervId);
                log_action('affectation_demande', 'demandes_intervention', $id);
                flash('success', "La fiche d'intervention $numeroInterv a été créée et affectée à {$agent['prenom']} {$agent['nom']}.");
            }
        }
    } else {
        flash('danger', 'Veuillez sélectionner un technicien valide.');
    }
    header('Location: /dcsi/admin/demande_view.php?id=' . $id);
    exit;
}

// ─── Traitement du changement de statut ───
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_statut'])) {
    csrf_verify();
    $statut = $_POST['nouveau_statut'] ?? '';
    $motif_rejet = trim($_POST['motif_rejet'] ?? '');
    $commentaire_resolution = trim($_POST['commentaire_resolution'] ?? '');

    $autorises = ['nouvelle', 'affectee', 'en_cours', 'en_attente', 'resolue', 'cloturee', 'rejetee'];
    if (in_array($statut, $autorises, true)) {
        $sql = 'UPDATE demandes_intervention SET statut = :st';
        $p = [':st' => $statut, ':id' => $id];

        if ($statut === 'rejetee') {
            $sql .= ', motif_rejet = :motif';
            $p[':motif'] = $motif_rejet;
        } elseif ($statut === 'resolue') {
            $sql .= ', date_resolution = IF(date_resolution IS NULL, NOW(), date_resolution)';
            if ($commentaire_resolution !== '') {
                $sql .= ', commentaire_resolution = :comm';
                $p[':comm'] = $commentaire_resolution;
            }
        } elseif ($statut === 'cloturee') {
            $sql .= ', date_cloture = IF(date_cloture IS NULL, NOW(), date_cloture)';
        }

        $sql .= ' WHERE id = :id';
        $stmtUp = $pdo->prepare($sql);
        $stmtUp->execute($p);

        log_action('changement_statut_demande', 'demandes_intervention', $id);
        flash('success', "Le statut de la demande a été mis à jour.");
    }
    header('Location: /dcsi/admin/demande_view.php?id=' . $id);
    exit;
}

// ─── Récupération de la demande ───
$stmt = $pdo->prepare(
    "SELECT d.*, dir.libelle AS direction_libelle, s.libelle AS site_libelle,
            t.libelle AS type_libelle,
            CONCAT(u.prenom, ' ', u.nom) AS agent_nom, u.identifiant AS agent_identifiant,
            i.id AS intervention_id, i.numero AS intervention_numero, i.date_fin AS intervention_fin
     FROM demandes_intervention d
     JOIN directions dir ON dir.id = d.direction_id
     LEFT JOIN sites s ON s.id = d.site_id
     LEFT JOIN types_intervention t ON t.id = d.type_id
     LEFT JOIN utilisateurs u ON u.id = d.agent_assigne_id
     LEFT JOIN interventions i ON i.demande_id = d.id
     WHERE d.id = :id"
);
$stmt->execute([':id' => $id]);
$demande = $stmt->fetch();

if (!$demande) {
    flash('danger', 'Demande introuvable.');
    header('Location: /dcsi/admin/demandes.php');
    exit;
}

// Liste des agents actifs (avec charge en cours), sites et types pour affectation d'intervention
$agents = $pdo->query(
    "SELECT u.id, u.nom, u.prenom,
            (SELECT COUNT(*) FROM interventions i
             WHERE i.agent_designe_id = u.id AND i.archivee = 0 AND i.date_fin IS NULL) AS nb_en_cours
     FROM utilisateurs u
     WHERE u.role = 'agent' AND u.actif = 1
     ORDER BY u.nom, u.prenom"
)->fetchAll();
$sites  = $pdo->query('SELECT id, libelle FROM sites WHERE actif = 1 ORDER BY libelle')->fetchAll();
$types  = $pdo->query('SELECT id, libelle FROM types_intervention WHERE actif = 1 ORDER BY libelle')->fetchAll();

$pageTitle = 'DCSI – Demande ' . $demande['numero'];
require __DIR__ . '/../includes/header.php';
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem; flex-wrap: wrap; gap: 1rem;">
    <div>
        <a href="/dcsi/admin/demandes.php" class="btn btn-outline btn-sm" style="margin-bottom: .5rem;">← Retour aux demandes</a>
        <h1 class="page-title" style="margin-bottom: 0;">
            Demande <?= h($demande['numero']) ?>
            <small>Déposée le <?= date('d/m/Y à H:i', strtotime($demande['date_demande'])) ?></small>
        </h1>
    </div>
    <div class="action-bar-group">
        <?= format_priorite_demande($demande['priorite']) ?>
        <?= format_statut_demande($demande['statut']) ?>

        <?php if ($demande['intervention_id']): ?>
            <a href="/dcsi/admin/intervention_view.php?id=<?= $demande['intervention_id'] ?>" class="btn btn-primary btn-sm">
                📋 Voir la fiche N° <?= h($demande['intervention_numero']) ?>
            </a>
        <?php else: ?>
            <a href="/dcsi/admin/intervention_new.php?demande_id=<?= $demande['id'] ?>" class="btn btn-success btn-sm">
                ⚡ Créer et affecter l'intervention
            </a>
        <?php endif; ?>
    </div>
</div>

<!-- Chronologie visuelle -->
<div class="card" style="margin-bottom: 1.5rem;">
    <div class="card-body">
        <?php
        $statutActuel = $demande['statut'];
        $etapes = [
            'nouvelle' => ['label' => 'Déposée', 'num' => 1],
            'affectee' => ['label' => 'Affectée', 'num' => 2],
            'en_cours' => ['label' => 'En cours', 'num' => 3],
            'resolue'  => ['label' => 'Résolue', 'num' => 4],
            'cloturee' => ['label' => 'Clôturée', 'num' => 5],
        ];
        $ordreStatut = [
            'nouvelle'   => 1,
            'affectee'   => 2,
            'en_cours'   => 3,
            'en_attente' => 3,
            'resolue'    => 4,
            'cloturee'   => 5,
            'rejetee'    => 0,
        ];
        $rangActuel = $ordreStatut[$statutActuel] ?? 1;
        ?>

        <?php if ($statutActuel === 'rejetee'): ?>
            <div class="alert alert-danger" style="margin-bottom: 0;">
                <strong>⛔ Cette demande a été rejetée / classée sans suite</strong>
                <p style="margin-top:.4rem;"><?= nl2br(h($demande['motif_rejet'] ?: 'Aucun motif renseigné.')) ?></p>
            </div>
        <?php else: ?>
            <div class="stepper-timeline" style="margin: .5rem 0 1rem;">
                <?php foreach ($etapes as $key => $meta): ?>
                    <?php
                    $isCompleted = $meta['num'] < $rangActuel || $statutActuel === 'cloturee';
                    $isActive    = ($meta['num'] === $rangActuel && $statutActuel !== 'cloturee') || ($key === 'cloturee' && $statutActuel === 'cloturee');
                    $cls = $isCompleted ? 'completed' : ($isActive ? 'active' : '');
                    ?>
                    <div class="stepper-step <?= $cls ?>">
                        <div class="stepper-dot">
                            <?= $isCompleted ? '✓' : $meta['num'] ?>
                        </div>
                        <div class="stepper-label"><?= $meta['label'] ?></div>
                        <?php if ($key === 'nouvelle'): ?>
                            <div class="stepper-date"><?= date('d/m/Y H:i', strtotime($demande['date_demande'])) ?></div>
                        <?php elseif ($key === 'affectee' && !empty($demande['date_affectation'])): ?>
                            <div class="stepper-date"><?= date('d/m/Y H:i', strtotime($demande['date_affectation'])) ?></div>
                        <?php elseif ($key === 'resolue' && !empty($demande['date_resolution'])): ?>
                            <div class="stepper-date"><?= date('d/m/Y H:i', strtotime($demande['date_resolution'])) ?></div>
                        <?php elseif ($key === 'cloturee' && !empty($demande['date_cloture'])): ?>
                            <div class="stepper-date"><?= date('d/m/Y H:i', strtotime($demande['date_cloture'])) ?></div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="split-layout">
    <!-- Colonne gauche : Détails de la demande -->
    <div>
        <div class="card" style="margin-bottom: 1.5rem;">
            <div class="card-header">
                <h2>Détails du problème</h2>
            </div>
            <div class="card-body">
                <dl class="detail-grid">
                    <dt>Objet</dt>
                    <dd><strong style="font-size: 1.05rem; color: var(--vert-profond);"><?= h($demande['objet']) ?></strong></dd>

                    <dt>Catégorie</dt>
                    <dd><?= h($demande['type_libelle'] ?: 'Non spécifiée') ?></dd>

                    <dt>Description</dt>
                    <dd style="white-space: pre-wrap; line-height: 1.6;"><?= h($demande['description']) ?></dd>

                    <?php if (!empty($demande['commentaire_resolution'])): ?>
                        <dt>Commentaire clôture</dt>
                        <dd style="color: var(--vert); font-weight: 500; white-space: pre-wrap;"><?= h($demande['commentaire_resolution']) ?></dd>
                    <?php endif; ?>
                </dl>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h2>Localisation & Demandeur</h2>
            </div>
            <div class="card-body">
                <dl class="detail-grid">
                    <dt>Demandeur</dt>
                    <dd>
                        <strong><?= h(trim($demande['demandeur_prenom'] . ' ' . $demande['demandeur_nom'])) ?></strong>
                    </dd>

                    <dt>Direction</dt>
                    <dd><?= h($demande['direction_libelle']) ?></dd>

                    <dt>Bureau</dt>
                    <dd><strong><?= h($demande['bureau']) ?></strong></dd>

                    <dt>Site</dt>
                    <dd><?= h($demande['site_libelle'] ?: 'Non spécifié') ?></dd>

                    <dt>Téléphone / Poste</dt>
                    <dd><?= h($demande['demandeur_telephone'] ?: 'Non renseigné') ?></dd>

                    <dt>Email</dt>
                    <dd><?= h($demande['demandeur_email'] ?: 'Non renseigné') ?></dd>
                </dl>
            </div>
        </div>
    </div>

    <!-- Colonne droite : Actions de gestion et d'affectation -->
    <div>
        <!-- Bloc 1 : Affectation de l'intervention à un agent -->
        <div class="card" style="margin-bottom: 1.5rem;">
            <div class="card-header">
                <h2>👨‍🔧 Affectation à un agent</h2>
            </div>
            <div class="card-body">
                <?php if ($demande['agent_nom']): ?>
                    <div style="margin-bottom: 1rem; padding: .75rem; background: #E6EEF8; border-radius: var(--radius-sm); border: 1px solid var(--bordure);">
                        <div style="font-size: 13px; color: var(--texte-2);">Intervention assignée à :</div>
                        <strong style="color: var(--vert-profond); font-size: 1.05rem;"><?= h($demande['agent_nom']) ?></strong>
                        <?php if ($demande['date_affectation']): ?>
                            <div style="font-size: .75rem; color: var(--color-text-muted); margin-top: .2rem;">
                                le <?= date('d/m/Y à H:i', strtotime($demande['date_affectation'])) ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="alert alert-danger" style="padding: .6rem .8rem; font-size: .85rem; margin-bottom: 1rem;">
                        ⚠️ Aucun agent n'est encore affecté à cette intervention.
                    </div>
                <?php endif; ?>

                <form method="POST" action="">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action_affecter" value="1">

                    <div class="form-group">
                        <label for="agent_assigne_id"><?= $demande['agent_nom'] ? 'Réaffecter à un autre agent :' : 'Désigner l\'agent :' ?></label>
                        <select name="agent_assigne_id" id="agent_assigne_id" class="form-control" required>
                            <option value="">-- Choisir un agent --</option>
                            <?php foreach ($agents as $ag): ?>
                                <option value="<?= $ag['id'] ?>" <?= (int)$demande['agent_assigne_id'] === (int)$ag['id'] ? 'selected' : '' ?>>
                                    <?= h($ag['prenom'] . ' ' . $ag['nom']) ?> (<?= (int)$ag['nb_en_cours'] ?> en cours)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <?php if (!$demande['intervention_id']): ?>
                        <div class="form-group">
                            <label for="affect_site_id">Site d'intervention <span class="required">*</span></label>
                            <select name="site_id" id="affect_site_id" class="form-control" required>
                                <option value="">-- Sélectionner un site --</option>
                                <?php foreach ($sites as $s): ?>
                                    <option value="<?= $s['id'] ?>" <?= (int)$demande['site_id'] === (int)$s['id'] ? 'selected' : '' ?>>
                                        <?= h($s['libelle']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="affect_type_id">Type d'intervention <span class="required">*</span></label>
                            <select name="type_id" id="affect_type_id" class="form-control" required>
                                <option value="">-- Sélectionner un type --</option>
                                <?php foreach ($types as $t): ?>
                                    <option value="<?= $t['id'] ?>" <?= (int)$demande['type_id'] === (int)$t['id'] ? 'selected' : '' ?>>
                                        <?= h($t['libelle']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>

                    <button type="submit" class="btn btn-primary" style="width: 100%;">
                        💾 <?= $demande['intervention_id'] ? 'Réaffecter l\'intervention' : 'Créer et affecter l\'intervention' ?>
                    </button>
                </form>
            </div>
        </div>

        <!-- Bloc 2 : Changer le statut -->
        <div class="card" style="margin-bottom: 1.5rem;">
            <div class="card-header">
                <h2>⚙ Statut du traitement</h2>
            </div>
            <div class="card-body">
                <form method="POST" action="">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action_statut" value="1">

                    <div class="form-group">
                        <label for="nouveau_statut">Modifier le statut :</label>
                        <select name="nouveau_statut" id="nouveau_statut" class="form-control" onchange="toggleMotifs(this.value)">
                            <option value="nouvelle" <?= $demande['statut'] === 'nouvelle' ? 'selected' : '' ?>>Nouvelle</option>
                            <option value="affectee" <?= $demande['statut'] === 'affectee' ? 'selected' : '' ?>>Affectée</option>
                            <option value="en_cours" <?= $demande['statut'] === 'en_cours' ? 'selected' : '' ?>>En cours d'intervention</option>
                            <option value="en_attente" <?= $demande['statut'] === 'en_attente' ? 'selected' : '' ?>>En attente (pièces / usager)</option>
                            <option value="resolue" <?= $demande['statut'] === 'resolue' ? 'selected' : '' ?>>Résolue</option>
                            <option value="cloturee" <?= $demande['statut'] === 'cloturee' ? 'selected' : '' ?>>Clôturée définitivement</option>
                            <option value="rejetee" <?= $demande['statut'] === 'rejetee' ? 'selected' : '' ?>>Rejetée / Sans suite</option>
                        </select>
                    </div>

                    <div id="bloc_rejet" class="form-group" style="display: <?= $demande['statut'] === 'rejetee' ? 'block' : 'none' ?>;">
                        <label for="motif_rejet">Motif du rejet (visible par l'usager) :</label>
                        <textarea name="motif_rejet" id="motif_rejet" class="form-control" rows="2"><?= h($demande['motif_rejet'] ?? '') ?></textarea>
                    </div>

                    <div id="bloc_resolue" class="form-group" style="display: <?= in_array($demande['statut'], ['resolue', 'cloturee']) ? 'block' : 'none' ?>;">
                        <label for="commentaire_resolution">Compte-rendu de résolution :</label>
                        <textarea name="commentaire_resolution" id="commentaire_resolution" class="form-control" rows="2"><?= h($demande['commentaire_resolution'] ?? '') ?></textarea>
                    </div>

                    <button type="submit" class="btn btn-outline" style="width: 100%;">
                        Mettre à jour le statut
                    </button>
                </form>
            </div>
        </div>

        <!-- Bloc 3 : Liaison fiche d'intervention -->
        <div class="card">
            <div class="card-header">
                <h2>📋 Fiche d'intervention</h2>
            </div>
            <div class="card-body">
                <?php if ($demande['intervention_id']): ?>
                    <p style="font-size: .88rem; color: var(--color-text-muted); margin-bottom: .75rem;">
                        Statut de la fiche d'intervention :
                        <?php if (!empty($demande['intervention_fin'])): ?>
                            <span class="badge badge-done" style="margin-left:.25rem;">Terminée</span>
                        <?php else: ?>
                            <span class="badge badge-progress" style="margin-left:.25rem;">En cours</span>
                        <?php endif; ?>
                    </p>
                    <a href="/dcsi/admin/intervention_view.php?id=<?= $demande['intervention_id'] ?>" class="btn btn-primary" style="width: 100%;">
                        Ouvrir la fiche <?= h($demande['intervention_numero']) ?> →
                    </a>
                <?php else: ?>
                    <p style="font-size: .88rem; color: var(--color-text-muted); margin-bottom: 1rem;">
                        Aucune fiche d'intervention n'est encore rattachée à cette demande.
                    </p>
                    <a href="/dcsi/admin/intervention_new.php?demande_id=<?= $demande['id'] ?>" class="btn btn-success" style="width: 100%;">
                        ⚡ Créer la fiche personnalisée
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script>
function toggleMotifs(val) {
    document.getElementById('bloc_rejet').style.display = (val === 'rejetee') ? 'block' : 'none';
    document.getElementById('bloc_resolue').style.display = (val === 'resolue' || val === 'cloturee') ? 'block' : 'none';
}
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
