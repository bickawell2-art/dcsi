<?php
/**
 * Tableau de bord Agent.
 */
require_once __DIR__ . '/../includes/init.php';
require_role('agent');

$pdo = getDB();
$uid = current_user_id();

// Statistiques rapides (interventions assignées à l'agent ou créées par lui)
$stats = [];
$uidParams = [':uid1' => $uid, ':uid2' => $uid];

$stmt = $pdo->prepare('SELECT COUNT(*) FROM interventions WHERE (agent_designe_id = :uid1 OR cree_par = :uid2) AND archivee = 0');
$stmt->execute($uidParams);
$stats['total'] = $stmt->fetchColumn();

$stmt = $pdo->prepare('SELECT COUNT(*) FROM interventions WHERE (agent_designe_id = :uid1 OR cree_par = :uid2) AND archivee = 0 AND date_fin IS NULL');
$stmt->execute($uidParams);
$stats['en_cours'] = $stmt->fetchColumn();

$stmt = $pdo->prepare('SELECT COUNT(*) FROM interventions WHERE (agent_designe_id = :uid1 OR cree_par = :uid2) AND archivee = 0 AND date_fin IS NOT NULL');
$stmt->execute($uidParams);
$stats['terminees'] = $stmt->fetchColumn();

$stmt = $pdo->prepare(
    'SELECT COUNT(*) FROM interventions WHERE (agent_designe_id = :uid1 OR cree_par = :uid2) AND archivee = 0
     AND EXTRACT(MONTH FROM date_demande) = EXTRACT(MONTH FROM CURRENT_DATE) AND EXTRACT(YEAR FROM date_demande) = EXTRACT(YEAR FROM CURRENT_DATE)'
);
$stmt->execute($uidParams);
$stats['ce_mois'] = $stmt->fetchColumn();

// Interventions en cours affectées à cet agent
$stmtEnCours = $pdo->prepare(
    'SELECT i.id, i.numero, i.date_demande, i.bureau, s.libelle AS site, t.libelle AS type_interv,
            CONCAT(c.prenom, \' \', c.nom) AS createur_nom
     FROM interventions i
     LEFT JOIN sites s ON s.id = i.site_id
     JOIN types_intervention t ON t.id = i.type_id
     JOIN utilisateurs c ON c.id = i.cree_par
     WHERE (i.agent_designe_id = :uid1 OR i.cree_par = :uid2) AND i.archivee = 0 AND i.date_fin IS NULL
     ORDER BY i.date_creation DESC
     LIMIT 5'
);
$stmtEnCours->execute($uidParams);
$interventionsEnCours = $stmtEnCours->fetchAll();

// 5 dernières interventions
$stmt = $pdo->prepare(
    'SELECT i.id, i.numero, i.date_demande, i.bureau, s.libelle AS site, t.libelle AS type_interv,
            i.date_fin
     FROM interventions i
     LEFT JOIN sites s ON s.id = i.site_id
     JOIN types_intervention t ON t.id = i.type_id
     WHERE (i.agent_designe_id = :uid1 OR i.cree_par = :uid2) AND i.archivee = 0
     ORDER BY i.date_creation DESC
     LIMIT 5'
);
$stmt->execute($uidParams);
$recentes = $stmt->fetchAll();

$pageTitle = 'DCSI – Tableau de bord Agent';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="page-title">
    Bonjour, <?= h($_SESSION['user_prenom']) ?> 👋
    <small>Bienvenue dans votre espace agent</small>
</h1>

<div class="stats-grid">
    <div class="stat-card" style="border-left: 4px solid var(--vert);">
        <span class="stat-label">Interventions en cours</span>
        <span class="stat-value">
            <?= $stats['en_cours'] ?>
        </span>
    </div>
    <div class="stat-card">
        <span class="stat-label">Interventions totales</span>
        <span class="stat-value"><?= $stats['total'] ?></span>
    </div>
    <div class="stat-card">
        <span class="stat-label">Terminées</span>
        <span class="stat-value"><?= $stats['terminees'] ?></span>
    </div>
    <div class="stat-card">
        <span class="stat-label">Ce mois-ci</span>
        <span class="stat-value"><?= $stats['ce_mois'] ?></span>
    </div>
</div>

<?php if (!empty($interventionsEnCours)): ?>
    <div class="card" style="margin-bottom: 1.5rem;">
        <div class="card-header">
            <h2>⚡ Interventions en cours à traiter</h2>
            <a href="/dcsi/agent/interventions.php?statut=en_cours" class="btn btn-outline btn-sm">Voir toutes (<?= $stats['en_cours'] ?>) →</a>
        </div>
        <div class="card-body" style="padding:0">
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>N° Fiche</th>
                            <th>Date</th>
                            <th>Bureau</th>
                            <th>Site</th>
                            <th>Type</th>
                            <th>Créée par</th>
                            <th style="text-align:right;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($interventionsEnCours as $row): ?>
                            <tr>
                                <td><strong><?= h($row['numero']) ?></strong></td>
                                <td><?= h($row['date_demande']) ?></td>
                                <td><?= h($row['bureau']) ?></td>
                                <td><?= h($row['site']) ?></td>
                                <td><?= h($row['type_interv']) ?></td>
                                <td><?= h($row['createur_nom']) ?></td>
                                <td style="text-align:right; white-space:nowrap;">
                                    <a href="/dcsi/agent/intervention_view.php?id=<?= $row['id'] ?>" class="btn btn-outline btn-sm">Voir</a>
                                    <a href="/dcsi/agent/intervention_edit.php?id=<?= $row['id'] ?>" class="btn btn-primary btn-sm">Compléter</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <h2>Dernières interventions</h2>
        <a href="/dcsi/agent/intervention_new.php" class="btn btn-primary btn-sm">+ Nouvelle fiche</a>
    </div>
    <div class="card-body" style="padding:0">
        <?php if (empty($recentes)): ?>
            <div class="empty-state">
                <div class="icon">📋</div>
                <p>Aucune intervention pour le moment.<br>
                   <a href="/dcsi/agent/intervention_new.php">Créer votre première fiche</a></p>
            </div>
        <?php else: ?>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>N°</th>
                            <th>Date</th>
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
                            <td><?= h($row['bureau']) ?></td>
                            <td><?= h($row['site']) ?></td>
                            <td><?= h($row['type_interv']) ?></td>
                            <td>
                                <?php if ($row['date_fin']): ?>
                                    <span class="badge badge-done">Terminée</span>
                                <?php else: ?>
                                    <span class="badge badge-progress">En cours</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <a href="/dcsi/agent/intervention_view.php?id=<?= $row['id'] ?>" class="btn btn-outline btn-sm">Voir</a>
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
