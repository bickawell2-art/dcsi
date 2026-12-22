<?php
/**
 * Liste de toutes les interventions (côté administrateur) avec filtres et pagination.
 */
require_once __DIR__ . '/../includes/init.php';
require_role('admin');

$pdo = getDB();

// ─── Filtres ───
$filtre_agent  = (int)($_GET['agent_id'] ?? 0);
$filtre_type   = (int)($_GET['type_id'] ?? 0);
$filtre_site   = (int)($_GET['site_id'] ?? 0);
$filtre_statut = $_GET['statut'] ?? '';
$filtre_date   = trim($_GET['date'] ?? '');

$where  = 'i.archivee = 0';
$params = [];

if ($filtre_agent > 0) {
    $where .= ' AND i.agent_designe_id = :agent_id';
    $params[':agent_id'] = $filtre_agent;
}
if ($filtre_type > 0) {
    $where .= ' AND i.type_id = :type_id';
    $params[':type_id'] = $filtre_type;
}
if ($filtre_site > 0) {
    $where .= ' AND i.site_id = :site_id';
    $params[':site_id'] = $filtre_site;
}
if ($filtre_statut === 'en_cours') {
    $where .= ' AND i.date_fin IS NULL';
} elseif ($filtre_statut === 'terminee') {
    $where .= ' AND i.date_fin IS NOT NULL';
}
if ($filtre_date !== '') {
    $where .= ' AND i.date_demande = :date';
    $params[':date'] = $filtre_date;
}

// ─── Pagination ───
$page     = max(1, (int)($_GET['page'] ?? 1));
$parPage  = 20;
$offset   = ($page - 1) * $parPage;

$stmtC = $pdo->prepare("SELECT COUNT(*) FROM interventions i WHERE $where");
$stmtC->execute($params);
$total      = (int)$stmtC->fetchColumn();
$totalPages = max(1, (int)ceil($total / $parPage));

$stmt = $pdo->prepare(
    "SELECT i.id, i.numero, i.date_demande, i.bureau,
            s.libelle AS site, t.libelle AS type_interv,
            CONCAT(a.prenom, ' ', a.nom) AS agent_nom,
            i.date_fin
     FROM interventions i
     LEFT JOIN sites s ON s.id = i.site_id
     JOIN types_intervention t ON t.id = i.type_id
     JOIN utilisateurs a ON a.id = i.agent_designe_id
     WHERE $where
     ORDER BY i.date_modification DESC, i.date_creation DESC
     LIMIT $parPage OFFSET $offset"
);
$stmt->execute($params);
$interventions = $stmt->fetchAll();

// Listes pour filtres
$sites  = $pdo->query('SELECT id, libelle FROM sites WHERE actif = 1 ORDER BY libelle')->fetchAll();
$types  = $pdo->query('SELECT id, libelle FROM types_intervention WHERE actif = 1 ORDER BY libelle')->fetchAll();
$agentsList = $pdo->query("SELECT id, CONCAT(prenom, ' ', nom) AS nom_complet FROM utilisateurs WHERE role = 'agent' AND actif = 1 ORDER BY nom")->fetchAll();

$pageTitle = 'DCSI – Toutes les interventions';
require __DIR__ . '/../includes/header.php';
?>

<div class="action-bar">
    <h1 class="page-title" style="margin-bottom:0;">
        Toutes les interventions
        <small><?= $total ?> fiche<?= $total > 1 ? 's' : '' ?></small>
    </h1>
    <div class="action-bar-group">
        <a href="/dcsi/admin/bilan.php" class="btn btn-outline btn-sm">📊 Bilan &amp; Pannes (PDF)</a>
        <a href="/dcsi/admin/intervention_new.php" class="btn btn-primary btn-sm">+ Nouvelle intervention</a>
    </div>
</div>

<!-- Filtres -->
<div class="card" style="margin-bottom:1rem;">
    <div class="card-body" style="padding:.75rem 1rem;">
        <form method="GET" action="" class="filter-form">
            <div class="form-group">
                <label style="font-size:.75rem;">Agent</label>
                <select name="agent_id" class="form-control" style="padding:.4rem .6rem; font-size:.82rem;">
                    <option value="">Tous</option>
                    <?php foreach ($agentsList as $a): ?>
                        <option value="<?= $a['id'] ?>" <?= $filtre_agent == $a['id'] ? 'selected' : '' ?>><?= h($a['nom_complet']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label style="font-size:.75rem;">Site</label>
                <select name="site_id" class="form-control" style="padding:.4rem .6rem; font-size:.82rem;">
                    <option value="">Tous</option>
                    <?php foreach ($sites as $s): ?>
                        <option value="<?= $s['id'] ?>" <?= $filtre_site == $s['id'] ? 'selected' : '' ?>><?= h($s['libelle']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label style="font-size:.75rem;">Type</label>
                <select name="type_id" class="form-control" style="padding:.4rem .6rem; font-size:.82rem;">
                    <option value="">Tous</option>
                    <?php foreach ($types as $t): ?>
                        <option value="<?= $t['id'] ?>" <?= $filtre_type == $t['id'] ? 'selected' : '' ?>><?= h($t['libelle']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label style="font-size:.75rem;">Statut</label>
                <select name="statut" class="form-control" style="padding:.4rem .6rem; font-size:.82rem;">
                    <option value="">Tous</option>
                    <option value="en_cours" <?= $filtre_statut === 'en_cours' ? 'selected' : '' ?>>En cours</option>
                    <option value="terminee" <?= $filtre_statut === 'terminee' ? 'selected' : '' ?>>Terminée</option>
                </select>
            </div>
            <div class="form-group">
                <label style="font-size:.75rem;">Date</label>
                <input type="date" name="date" class="form-control" style="padding:.4rem .6rem; font-size:.82rem;"
                       value="<?= h($filtre_date) ?>">
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary btn-sm">Filtrer</button>
                <a href="/dcsi/admin/interventions.php" class="btn btn-outline btn-sm">Réinitialiser</a>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-body" style="padding:0;">
        <?php if (empty($interventions)): ?>
            <div class="empty-state">
                <div class="icon">🔍</div>
                <p>Aucune intervention trouvée.</p>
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
                    <?php foreach ($interventions as $row): ?>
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

            <?php if ($totalPages > 1): ?>
            <div class="pagination">
                <?php if ($page > 1): ?>
                    <a href="?page=<?= $page - 1 ?>&<?= http_build_query(array_filter(['agent_id'=>$filtre_agent,'type_id'=>$filtre_type,'site_id'=>$filtre_site,'statut'=>$filtre_statut,'date'=>$filtre_date])) ?>">←</a>
                <?php endif; ?>
                <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                    <?php if ($p === $page): ?>
                        <span class="active"><?= $p ?></span>
                    <?php else: ?>
                        <a href="?page=<?= $p ?>&<?= http_build_query(array_filter(['agent_id'=>$filtre_agent,'type_id'=>$filtre_type,'site_id'=>$filtre_site,'statut'=>$filtre_statut,'date'=>$filtre_date])) ?>"><?= $p ?></a>
                    <?php endif; ?>
                <?php endfor; ?>
                <?php if ($page < $totalPages): ?>
                    <a href="?page=<?= $page + 1 ?>&<?= http_build_query(array_filter(['agent_id'=>$filtre_agent,'type_id'=>$filtre_type,'site_id'=>$filtre_site,'statut'=>$filtre_statut,'date'=>$filtre_date])) ?>">→</a>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
