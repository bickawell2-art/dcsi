<?php
/**
 * Tableau de bord Administrateur.
 */
require_once __DIR__ . '/../includes/init.php';
require_role('admin');

$pdo = getDB();

// Marquer les notifications d'interventions terminées comme lues si demandé
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_lire_notifs_fiches'])) {
    csrf_verify();
    mark_notifications_read(current_user_id(), 'nouvelle_fiche');
    header('Location: /dcsi/admin/index.php');
    exit;
}

// Notifications non lues d'interventions terminées par les agents
$stmtNotifs = $pdo->prepare(
    "SELECT n.id, n.reference_id, n.texte, n.date_creation, i.numero, i.date_fin
     FROM notifications n
     LEFT JOIN interventions i ON i.id = n.reference_id
     WHERE n.utilisateur_id = :uid AND n.type = 'nouvelle_fiche' AND n.lue = 0
     ORDER BY n.date_creation DESC
     LIMIT 10"
);
$stmtNotifs->execute([':uid' => current_user_id()]);
$notifsFiches = $stmtNotifs->fetchAll();

// Statistiques globales
$stats = [];

$stats['total'] = $pdo->query('SELECT COUNT(*) FROM interventions WHERE archivee = 0')->fetchColumn();
$stats['en_cours'] = $pdo->query('SELECT COUNT(*) FROM interventions WHERE archivee = 0 AND date_fin IS NULL')->fetchColumn();
$stats['terminees'] = $pdo->query('SELECT COUNT(*) FROM interventions WHERE archivee = 0 AND date_fin IS NOT NULL')->fetchColumn();
$stats['agents'] = $pdo->query("SELECT COUNT(*) FROM utilisateurs WHERE role = 'agent' AND actif = 1")->fetchColumn();
$stats['nouvelles_demandes'] = $pdo->query("SELECT COUNT(*) FROM demandes_intervention WHERE statut = 'nouvelle'")->fetchColumn();

// 5 dernières demandes usagers
$recentesDemandes = $pdo->query(
    "SELECT d.id, d.numero, d.date_demande, d.demandeur_nom, d.demandeur_prenom, d.bureau,
            dir.libelle AS direction_libelle, d.priorite, d.objet, d.statut,
            CONCAT(u.prenom, ' ', u.nom) AS agent_nom
     FROM demandes_intervention d
     JOIN directions dir ON dir.id = d.direction_id
     LEFT JOIN utilisateurs u ON u.id = d.agent_assigne_id
     ORDER BY d.date_demande DESC
     LIMIT 5"
)->fetchAll();

// 10 dernières interventions (les plus récemment mises à jour / terminées en premier)
$recentes = $pdo->query(
    "SELECT i.id, i.numero, i.date_demande, i.bureau,
            s.libelle AS site, t.libelle AS type_interv,
            CONCAT(a.prenom, ' ', a.nom) AS agent_nom,
            i.date_fin, i.heure_fin
     FROM interventions i
     JOIN sites s ON s.id = i.site_id
     JOIN types_intervention t ON t.id = i.type_id
     JOIN utilisateurs a ON a.id = i.agent_designe_id
     WHERE i.archivee = 0
     ORDER BY i.date_modification DESC, i.date_creation DESC
     LIMIT 10"
)->fetchAll();

$pageTitle = 'DCSI – Tableau de bord Administrateur';
require __DIR__ . '/../includes/header.php';
?>

<div class="action-bar">
    <h1 class="page-title" style="margin-bottom:0;">
        Tableau de bord
        <small>Vue d'ensemble de l'activité du service</small>
    </h1>
    <div class="action-bar-group">
        <a href="/dcsi/admin/bilan.php" class="btn btn-outline btn-sm">📊 Bilan &amp; Pannes (PDF)</a>
        <a href="/dcsi/admin/intervention_new.php" class="btn btn-primary btn-sm">+ Nouvelle intervention</a>
    </div>
</div>

<div class="stats-grid">
    <div class="stat-card" style="border-left: 4px solid var(--bleu);">
        <span class="stat-label">Demandes usagers non traitées</span>
        <span class="stat-value">
            <?= $stats['nouvelles_demandes'] ?>
        </span>
    </div>
    <div class="stat-card">
        <span class="stat-label">Interventions totales</span>
        <span class="stat-value"><?= $stats['total'] ?></span>
    </div>
    <div class="stat-card">
        <span class="stat-label">En cours</span>
        <span class="stat-value"><?= $stats['en_cours'] ?></span>
    </div>
    <div class="stat-card">
        <span class="stat-label">Agents actifs</span>
        <span class="stat-value"><?= $stats['agents'] ?></span>
    </div>
</div>

<?php if (!empty($notifsFiches)): ?>
    <div class="card" style="margin-bottom: 1.5rem; border-left: 4px solid var(--vert);">
        <div class="card-header">
            <h2>✅ Interventions récemment terminées (<?= count($notifsFiches) ?>)</h2>
            <form method="POST" action="" style="display:inline;">
                <?= csrf_field() ?>
                <input type="hidden" name="action_lire_notifs_fiches" value="1">
                <button type="submit" class="btn btn-outline btn-sm">Marquer comme lues</button>
            </form>
        </div>
        <div class="card-body" style="padding: .75rem 1.25rem;">
            <div style="display:flex; flex-direction:column; gap:.65rem;">
                <?php foreach ($notifsFiches as $nf): ?>
                    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:.5rem; padding-bottom:.5rem; border-bottom:1px solid var(--bordure);">
                        <div>
                            <span class="badge badge-done" style="margin-right:.4rem;">Terminée</span>
                            <span><?= h($nf['texte']) ?></span>
                            <small style="margin-left:.4rem;">(<?= date('d/m/Y H:i', strtotime($nf['date_creation'])) ?>)</small>
                        </div>
                        <?php if ($nf['reference_id']): ?>
                            <a href="/dcsi/admin/intervention_view.php?id=<?= (int)$nf['reference_id'] ?>" class="btn btn-primary btn-sm">Voir la fiche →</a>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php if ($stats['nouvelles_demandes'] > 0): ?>
    <div class="alert alert-info" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:.5rem;">
        <span>🔔 <strong><?= $stats['nouvelles_demandes'] ?> nouvelle(s) demande(s) d'intervention</strong> en attente d'affectation d'un technicien.</span>
        <a href="/dcsi/admin/demandes.php?statut=nouvelle" class="btn btn-primary btn-sm">Affecter maintenant →</a>
    </div>
<?php endif; ?>

<!-- Dernières demandes usagers -->
<div class="card" style="margin-bottom: 1.5rem;">
    <div class="card-header">
        <h2>Dernières demandes d'intervention reçues</h2>
        <a href="/dcsi/admin/demandes.php" class="btn btn-outline btn-sm">Toutes les demandes →</a>
    </div>
    <div class="card-body" style="padding:0">
        <?php if (empty($recentesDemandes)): ?>
            <div class="empty-state">
                <div class="icon">📬</div>
                <p>Aucune demande d'intervention reçue pour le moment.</p>
            </div>
        <?php else: ?>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>N° Demande</th>
                            <th>Date</th>
                            <th>Demandeur</th>
                            <th>Direction & Bureau</th>
                            <th>Priorité</th>
                            <th>Objet</th>
                            <th>Statut</th>
                            <th style="text-align:right;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentesDemandes as $d): ?>
                            <tr>
                                <td><a href="/dcsi/admin/demande_view.php?id=<?= $d['id'] ?>" style="font-weight:700;"><?= h($d['numero']) ?></a></td>
                                <td style="font-size:.82rem; color:var(--color-text-muted);"><?= date('d/m/Y H:i', strtotime($d['date_demande'])) ?></td>
                                <td><?= h(trim($d['demandeur_prenom'] . ' ' . $d['demandeur_nom'])) ?></td>
                                <td><?= h($d['direction_libelle']) ?> (<?= h($d['bureau']) ?>)</td>
                                <td><?= format_priorite_demande($d['priorite']) ?></td>
                                <td style="max-width:200px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;"><?= h($d['objet']) ?></td>
                                <td><?= format_statut_demande($d['statut']) ?></td>
                                <td style="text-align:right;">
                                    <a href="/dcsi/admin/demande_view.php?id=<?= $d['id'] ?>" class="btn btn-outline btn-sm">Gérer →</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h2>Dernières interventions</h2>
        <a href="/dcsi/admin/interventions.php" class="btn btn-outline btn-sm">Voir tout →</a>
    </div>
    <div class="card-body" style="padding:0">
        <?php if (empty($recentes)): ?>
            <div class="empty-state">
                <div class="icon">📋</div>
                <p>Aucune intervention enregistrée.</p>
            </div>
        <?php else: ?>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>N°</th>
                            <th>Date</th>
                            <th>Agent</th>
                            <th>Bureau</th>
                            <th>Site</th>
                            <th>Type</th>
                            <th>Statut</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($recentes as $row): ?>
                        <tr>
                            <td><strong><?= h($row['numero']) ?></strong></td>
                            <td><?= h($row['date_demande']) ?></td>
                            <td><?= h($row['agent_nom']) ?></td>
                            <td><?= h($row['bureau']) ?></td>
                            <td><?= h($row['site']) ?></td>
                            <td><?= h($row['type_interv']) ?></td>
                            <td>
                                <?php if ($row['date_fin']): ?>
                                    <span class="badge badge-done">Terminée</span>
                                    <div style="font-size:12px; color:var(--texte-2); margin-top:.2rem;">le <?= date('d/m/Y', strtotime($row['date_fin'])) ?></div>
                                <?php else: ?>
                                    <span class="badge badge-progress">En cours</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <a href="/dcsi/admin/intervention_view.php?id=<?= $row['id'] ?>" class="btn btn-outline btn-sm">Voir</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
