<?php
/**
 * Visualisation d'une fiche d'intervention (agent).
 * L'agent ne peut voir que ses propres fiches.
 */
require_once __DIR__ . '/../includes/init.php';
require_role('agent');

$pdo = getDB();
$id = (int)($_GET['id'] ?? 0);

if ($id < 1) {
    flash('danger', 'Fiche introuvable.');
    header('Location: /dcsi/agent/index.php');
    exit;
}

// Récupérer la fiche (créée par l'agent connecté ou qui lui est affectée)
$stmt = $pdo->prepare(
    'SELECT i.*,
            s.libelle AS site_libelle,
            t.libelle AS type_libelle,
            CONCAT(a.prenom, \' \', a.nom) AS agent_designe_nom,
            CONCAT(c.prenom, \' \', c.nom) AS createur_nom
     FROM interventions i
     LEFT JOIN sites s ON s.id = i.site_id
     JOIN types_intervention t ON t.id = i.type_id
     JOIN utilisateurs a ON a.id = i.agent_designe_id
     JOIN utilisateurs c ON c.id = i.cree_par
     WHERE i.id = :id AND (i.agent_designe_id = :uid1 OR i.cree_par = :uid2)'
);
$stmt->execute([':id' => $id, ':uid1' => current_user_id(), ':uid2' => current_user_id()]);
$fiche = $stmt->fetch();

if (!$fiche) {
    flash('danger', 'Fiche introuvable ou accès non autorisé.');
    header('Location: /dcsi/agent/index.php');
    exit;
}

// Clôture rapide de l'intervention par l'agent
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_terminer_intervention'])) {
    csrf_verify();
    if (empty($fiche['date_fin']) && empty($fiche['archivee'])) {
        $stmtFin = $pdo->prepare(
            'UPDATE interventions
             SET date_fin = CURRENT_DATE,
                 heure_fin = COALESCE(heure_fin, CURRENT_TIME)
             WHERE id = :id AND (agent_designe_id = :uid1 OR cree_par = :uid2) AND archivee = 0'
        );
        $stmtFin->execute([':id' => $id, ':uid1' => current_user_id(), ':uid2' => current_user_id()]);

        if (!empty($fiche['demande_id'])) {
            $stmtUpDem = $pdo->prepare(
                "UPDATE demandes_intervention
                 SET statut = 'resolue',
                     date_resolution = COALESCE(date_resolution, NOW()),
                     commentaire_resolution = COALESCE(commentaire_resolution, :travaux)
                 WHERE id = :did AND statut IN ('affectee', 'en_cours', 'en_attente')"
            );
            $stmtUpDem->execute([':travaux' => $fiche['travaux_executes'], ':did' => (int)$fiche['demande_id']]);
        }

        $agentNom = trim(($_SESSION['user_prenom'] ?? '') . ' ' . ($_SESSION['user_nom'] ?? '')) ?: 'Un agent';
        notify_admins(
            'nouvelle_fiche',
            $id,
            "L'intervention {$fiche['numero']} a été terminée par {$agentNom} (Bureau : {$fiche['bureau']})."
        );
        log_action('cloture_fiche_agent', 'interventions', $id);
        flash('success', "L'intervention {$fiche['numero']} est marquée comme terminée et l'administrateur en a été informé.");
    }
    header('Location: /dcsi/agent/intervention_view.php?id=' . $id);
    exit;
}

// Intervenants
$stmt = $pdo->prepare(
    'SELECT CONCAT(u.prenom, \' \', u.nom) AS nom_complet
     FROM intervention_intervenants ii
     JOIN utilisateurs u ON u.id = ii.utilisateur_id
     WHERE ii.intervention_id = :iid
     ORDER BY u.nom'
);
$stmt->execute([':iid' => $id]);
$intervenants = $stmt->fetchAll(PDO::FETCH_COLUMN);

// Calcul de la durée
$duree = '';
if ($fiche['date_debut'] && $fiche['date_fin']) {
    $debut_str = $fiche['date_debut'] . ' ' . ($fiche['heure_debut'] ?? '00:00:00');
    $fin_str   = $fiche['date_fin']   . ' ' . ($fiche['heure_fin']   ?? '00:00:00');
    $d = new DateTime($debut_str);
    $f = new DateTime($fin_str);
    $diff = $d->diff($f);
    if ($diff->days > 0) {
        $duree = $diff->days . 'j ' . $diff->h . 'h ' . $diff->i . 'min';
    } else {
        $duree = $diff->h . 'h ' . $diff->i . 'min';
    }
}

$pageTitle = 'DCSI – Fiche ' . $fiche['numero'];
require __DIR__ . '/../includes/header.php';
?>

<div class="action-bar">
    <h1 class="page-title" style="margin-bottom:0;">
        Fiche <?= h($fiche['numero']) ?>
        <?php if ($fiche['date_fin']): ?>
            <span class="badge badge-done" style="font-size:.7rem; vertical-align:middle;">Terminée</span>
        <?php else: ?>
            <span class="badge badge-progress" style="font-size:.7rem; vertical-align:middle;">En cours</span>
        <?php endif; ?>
    </h1>
    <div class="action-bar-group">
        <?php if (empty($fiche['date_fin']) && empty($fiche['archivee'])): ?>
            <form method="POST" action="" style="display:inline;">
                <?= csrf_field() ?>
                <input type="hidden" name="action_terminer_intervention" value="1">
                <button type="submit" class="btn btn-success btn-sm"
                        onclick="return confirm('Confirmer que cette intervention est terminée ?')">
                    ✅ Marquer comme terminée
                </button>
            </form>
        <?php endif; ?>
        <a href="/dcsi/agent/intervention_edit.php?id=<?= $fiche['id'] ?>" class="btn btn-primary btn-sm">Modifier</a>
        <a href="/dcsi/agent/interventions.php" class="btn btn-outline btn-sm">← Retour à la liste</a>
    </div>
</div>

<div class="card">
    <div class="card-header"><h2>Détails de l'intervention</h2></div>
    <div class="card-body">
        <dl class="detail-grid">
            <dt>N° de fiche</dt>
            <dd><strong><?= h($fiche['numero']) ?></strong></dd>

            <dt>Date de la demande</dt>
            <dd><?= h($fiche['date_demande']) ?><?= $fiche['heure_demande'] ? ' à ' . h($fiche['heure_demande']) : '' ?></dd>

            <dt>Bureau</dt>
            <dd><?= h($fiche['bureau']) ?></dd>

            <dt>Site</dt>
            <dd><?= h($fiche['site_libelle']) ?></dd>

            <dt>Visa du service</dt>
            <dd><?= h($fiche['visa_service'] ?: '—') ?></dd>

            <dt>Réception Chef de Bureau</dt>
            <dd><?= h($fiche['reception_chef_bureau'] ?: '—') ?></dd>

            <dt>Date de début</dt>
            <dd><?= $fiche['date_debut'] ? h($fiche['date_debut']) . ($fiche['heure_debut'] ? ' à ' . h($fiche['heure_debut']) : '') : '—' ?></dd>

            <dt>Date de fin</dt>
            <dd><?= $fiche['date_fin'] ? h($fiche['date_fin']) . ($fiche['heure_fin'] ? ' à ' . h($fiche['heure_fin']) : '') : '—' ?></dd>

            <?php if ($duree): ?>
            <dt>Durée</dt>
            <dd><strong><?= h($duree) ?></strong></dd>
            <?php endif; ?>

            <dt>Type d'intervention</dt>
            <dd><?= h($fiche['type_libelle']) ?></dd>

            <dt>Agent désigné</dt>
            <dd><?= h($fiche['agent_designe_nom']) ?></dd>

            <dt>Travaux exécutés</dt>
            <dd style="white-space:pre-wrap;"><?= h($fiche['travaux_executes']) ?></dd>

            <dt>Intervenant(s)</dt>
            <dd><?= $intervenants ? h(implode(', ', $intervenants)) : '—' ?></dd>

            <dt>Usager (nom & prénom)</dt>
            <dd><?= h($fiche['usager_nom_prenom'] ?: '—') ?></dd>

            <dt>Usager (date & heure)</dt>
            <dd><?= $fiche['usager_date_heure'] ? h($fiche['usager_date_heure']) : '—' ?></dd>

            <dt>Observation</dt>
            <dd style="white-space:pre-wrap;"><?= h($fiche['observation'] ?: '—') ?></dd>

            <dt>Créée par</dt>
            <dd><?= h($fiche['createur_nom']) ?> le <?= h($fiche['date_creation']) ?></dd>

            <dt>Dernière modification</dt>
            <dd><?= h($fiche['date_modification']) ?></dd>
        </dl>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
