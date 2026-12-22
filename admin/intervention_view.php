<?php
/**
 * Visualisation d'une fiche d'intervention (côté administrateur).
 * L'administrateur peut voir toutes les fiches.
 */
require_once __DIR__ . '/../includes/init.php';
require_role('admin');

$pdo = getDB();
$id = (int)($_GET['id'] ?? 0);

if ($id < 1) {
    flash('danger', 'Fiche introuvable.');
    header('Location: /dcsi/admin/interventions.php');
    exit;
}

$stmt = $pdo->prepare(
    'SELECT i.*,
            s.libelle AS site_libelle,
            t.libelle AS type_libelle,
            CONCAT(a.prenom, \' \', a.nom) AS agent_designe_nom,
            CONCAT(c.prenom, \' \', c.nom) AS createur_nom,
            d.numero AS demande_numero, d.objet AS demande_objet
     FROM interventions i
     LEFT JOIN sites s ON s.id = i.site_id
     JOIN types_intervention t ON t.id = i.type_id
     JOIN utilisateurs a ON a.id = i.agent_designe_id
     JOIN utilisateurs c ON c.id = i.cree_par
     LEFT JOIN demandes_intervention d ON d.id = i.demande_id
     WHERE i.id = :id'
);
$stmt->execute([':id' => $id]);
$fiche = $stmt->fetch();

if (!$fiche) {
    flash('danger', 'Fiche introuvable.');
    header('Location: /dcsi/admin/interventions.php');
    exit;
}

// Marquer comme lue la notification associée dès consultation par l'administrateur
mark_notifications_read(current_user_id(), 'nouvelle_fiche', $id);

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

// Calcul durée
$duree = '';
if ($fiche['date_debut'] && $fiche['date_fin']) {
    $d = new DateTime($fiche['date_debut'] . ' ' . ($fiche['heure_debut'] ?? '00:00:00'));
    $f = new DateTime($fiche['date_fin']   . ' ' . ($fiche['heure_fin']   ?? '00:00:00'));
    $diff = $d->diff($f);
    $duree = ($diff->days > 0 ? $diff->days . 'j ' : '') . $diff->h . 'h ' . $diff->i . 'min';
}

$pageTitle = 'DCSI – Fiche ' . $fiche['numero'];
require __DIR__ . '/../includes/header.php';
?>

<div class="action-bar">
    <h1 class="page-title" style="margin-bottom:0;">
        Fiche <?= h($fiche['numero']) ?>
        <?php if ($fiche['archivee']): ?>
            <span class="badge badge-archived" style="font-size:.7rem; vertical-align:middle;">Archivée</span>
        <?php elseif ($fiche['date_fin']): ?>
            <span class="badge badge-done" style="font-size:.7rem; vertical-align:middle;">Terminée</span>
        <?php else: ?>
            <span class="badge badge-progress" style="font-size:.7rem; vertical-align:middle;">En cours</span>
        <?php endif; ?>
    </h1>
    <a href="/dcsi/admin/interventions.php" class="btn btn-outline btn-sm">← Retour à la liste</a>
</div>

<div class="card">
    <div class="card-header"><h2>Détails de l'intervention</h2></div>
    <div class="card-body">
        <dl class="detail-grid">
            <dt>N° de fiche</dt>
            <dd><strong><?= h($fiche['numero']) ?></strong></dd>

            <?php if ($fiche['demande_id']): ?>
                <dt>Demande usager liée</dt>
                <dd>
                    <a href="/dcsi/admin/demande_view.php?id=<?= $fiche['demande_id'] ?>" style="font-weight:700;">
                        🔗 <?= h($fiche['demande_numero']) ?>
                    </a>
                    <span style="color:var(--color-text-muted); font-size:.85rem;">(<?= h($fiche['demande_objet']) ?>)</span>
                </dd>
            <?php endif; ?>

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
