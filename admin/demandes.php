<?php
/**
 * Gestion et consultation des demandes d'intervention (Espace Administrateur).
 * Permet de filtrer, affecter les techniciens et suivre le cycle de vie des demandes.
 */
require_once __DIR__ . '/../includes/init.php';
require_role('admin');

$pdo = getDB();

// ─── Filtres ───
$filtre_statut    = trim($_GET['statut'] ?? '');
$filtre_direction = (int)($_GET['direction_id'] ?? 0);
$filtre_priorite  = trim($_GET['priorite'] ?? '');
$filtre_agent     = (int)($_GET['agent_id'] ?? 0);
$filtre_recherche = trim($_GET['q'] ?? '');

$where = '1=1';
$params = [];

if ($filtre_statut !== '') {
    $where .= ' AND d.statut = :statut';
    $params[':statut'] = $filtre_statut;
}
if ($filtre_direction > 0) {
    $where .= ' AND d.direction_id = :dir_id';
    $params[':dir_id'] = $filtre_direction;
}
if ($filtre_priorite !== '') {
    $where .= ' AND d.priorite = :prio';
    $params[':prio'] = $filtre_priorite;
}
if ($filtre_agent > 0) {
    $where .= ' AND d.agent_assigne_id = :agent_id';
    $params[':agent_id'] = $filtre_agent;
} elseif ($filtre_agent === -1) {
    // Non assigné
    $where .= ' AND d.agent_assigne_id IS NULL';
}
if ($filtre_recherche !== '') {
    $where .= ' AND (d.numero LIKE :q OR d.demandeur_nom LIKE :q OR d.objet LIKE :q OR d.bureau LIKE :q)';
    $params[':q'] = "%$filtre_recherche%";
}

// ─── Statistiques des demandes ───
$stats = [
    'total'     => (int)$pdo->query('SELECT COUNT(*) FROM demandes_intervention')->fetchColumn(),
    'nouvelles' => (int)$pdo->query("SELECT COUNT(*) FROM demandes_intervention WHERE statut = 'nouvelle'")->fetchColumn(),
    'en_cours'  => (int)$pdo->query("SELECT COUNT(*) FROM demandes_intervention WHERE statut IN ('affectee', 'en_cours', 'en_attente')")->fetchColumn(),
    'resolues'  => (int)$pdo->query("SELECT COUNT(*) FROM demandes_intervention WHERE statut IN ('resolue', 'cloturee')")->fetchColumn(),
];

// ─── Pagination ───
$page    = max(1, (int)($_GET['page'] ?? 1));
$parPage = 20;
$offset  = ($page - 1) * $parPage;

$stmtCount = $pdo->prepare("SELECT COUNT(*) FROM demandes_intervention d WHERE $where");
$stmtCount->execute($params);
$total      = (int)$stmtCount->fetchColumn();
$totalPages = max(1, (int)ceil($total / $parPage));

$stmt = $pdo->prepare(
    "SELECT d.*, dir.libelle AS direction_libelle,
            t.libelle AS type_libelle,
            CONCAT(u.prenom, ' ', u.nom) AS agent_nom,
            i.id AS intervention_id, i.numero AS intervention_numero
     FROM demandes_intervention d
     JOIN directions dir ON dir.id = d.direction_id
     LEFT JOIN types_intervention t ON t.id = d.type_id
     LEFT JOIN utilisateurs u ON u.id = d.agent_assigne_id
     LEFT JOIN interventions i ON i.demande_id = d.id
     WHERE $where
     ORDER BY
        CASE d.statut
            WHEN 'nouvelle' THEN 1
            WHEN 'affectee' THEN 2
            WHEN 'en_cours' THEN 3
            WHEN 'en_attente' THEN 4
            WHEN 'resolue' THEN 5
            ELSE 6
        END,
        CASE d.priorite
            WHEN 'urgente' THEN 1
            WHEN 'haute' THEN 2
            WHEN 'normale' THEN 3
            ELSE 4
        END,
        d.date_demande DESC
     LIMIT $parPage OFFSET $offset"
);
$stmt->execute($params);
$demandes = $stmt->fetchAll();

// Listes pour filtres
$directions = $pdo->query('SELECT id, libelle FROM directions WHERE actif = 1 ORDER BY libelle')->fetchAll();
$agentsList = $pdo->query("SELECT id, CONCAT(prenom, ' ', nom) AS nom_complet FROM utilisateurs WHERE role = 'agent' AND actif = 1 ORDER BY nom")->fetchAll();

$pageTitle = 'DCSI – Gestion des demandes d\'intervention';
require __DIR__ . '/../includes/header.php';
?>

<div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 1rem; margin-bottom: 1.5rem;">
    <div>
        <h1 class="page-title" style="margin-bottom: .25rem;">
            Demandes d'intervention usagers
            <small>Supervision, affectation et suivi des demandes d'assistance</small>
        </h1>
    </div>
    <div>
        <a href="/dcsi/demande.php" target="_blank" class="btn btn-primary btn-sm">
            ➕ Déposer une demande (vue usager)
        </a>
    </div>
</div>

<div class="stats-grid">
    <div class="stat-card">
        <span class="stat-label">Total des demandes</span>
        <span class="stat-value"><?= $stats['total'] ?></span>
    </div>
    <div class="stat-card" style="border-left: 4px solid var(--bleu);">
        <span class="stat-label">Nouvelles (non traitées)</span>
        <span class="stat-value">
            <?= $stats['nouvelles'] ?>
        </span>
    </div>
    <div class="stat-card" style="border-left: 4px solid #7A4F00;">
        <span class="stat-label">En cours / Affectées</span>
        <span class="stat-value">
            <?= $stats['en_cours'] ?>
        </span>
    </div>
    <div class="stat-card" style="border-left: 4px solid var(--vert);">
        <span class="stat-label">Résolues & Clôturées</span>
        <span class="stat-value">
            <?= $stats['resolues'] ?>
        </span>
    </div>
</div>

<!-- Filtres de recherche -->
<div class="card" style="margin-bottom: 1.5rem;">
    <div class="card-body" style="padding: 1rem 1.25rem;">
        <form method="GET" action="/dcsi/admin/demandes.php" class="form-row" style="align-items: flex-end;">
            <div class="form-group" style="margin-bottom: 0;">
                <label for="q">Recherche</label>
                <input type="text" id="q" name="q" class="form-control" placeholder="N°, demandeur, objet..." value="<?= h($filtre_recherche) ?>">
            </div>

            <div class="form-group" style="margin-bottom: 0;">
                <label for="statut">Statut</label>
                <select id="statut" name="statut" class="form-control">
                    <option value="">-- Tous les statuts --</option>
                    <option value="nouvelle" <?= $filtre_statut === 'nouvelle' ? 'selected' : '' ?>>Nouvelle</option>
                    <option value="affectee" <?= $filtre_statut === 'affectee' ? 'selected' : '' ?>>Affectée</option>
                    <option value="en_cours" <?= $filtre_statut === 'en_cours' ? 'selected' : '' ?>>En cours</option>
                    <option value="en_attente" <?= $filtre_statut === 'en_attente' ? 'selected' : '' ?>>En attente</option>
                    <option value="resolue" <?= $filtre_statut === 'resolue' ? 'selected' : '' ?>>Résolue</option>
                    <option value="cloturee" <?= $filtre_statut === 'cloturee' ? 'selected' : '' ?>>Clôturée</option>
                    <option value="rejetee" <?= $filtre_statut === 'rejetee' ? 'selected' : '' ?>>Rejetée</option>
                </select>
            </div>

            <div class="form-group" style="margin-bottom: 0;">
                <label for="direction_id">Direction</label>
                <select id="direction_id" name="direction_id" class="form-control">
                    <option value="0">-- Toutes les directions --</option>
                    <?php foreach ($directions as $dir): ?>
                        <option value="<?= $dir['id'] ?>" <?= $filtre_direction === (int)$dir['id'] ? 'selected' : '' ?>>
                            <?= h($dir['libelle']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group" style="margin-bottom: 0;">
                <label for="priorite">Priorité</label>
                <select id="priorite" name="priorite" class="form-control">
                    <option value="">-- Toutes --</option>
                    <option value="urgente" <?= $filtre_priorite === 'urgente' ? 'selected' : '' ?>>🔴 Urgente</option>
                    <option value="haute" <?= $filtre_priorite === 'haute' ? 'selected' : '' ?>>🟠 Haute</option>
                    <option value="normale" <?= $filtre_priorite === 'normale' ? 'selected' : '' ?>>🔵 Normale</option>
                    <option value="basse" <?= $filtre_priorite === 'basse' ? 'selected' : '' ?>>🟢 Basse</option>
                </select>
            </div>

            <div class="form-group" style="margin-bottom: 0;">
                <label for="agent_id">Technicien</label>
                <select id="agent_id" name="agent_id" class="form-control">
                    <option value="0">-- Tous --</option>
                    <option value="-1" <?= $filtre_agent === -1 ? 'selected' : '' ?>>-- Non assigné --</option>
                    <?php foreach ($agentsList as $ag): ?>
                        <option value="<?= $ag['id'] ?>" <?= $filtre_agent === (int)$ag['id'] ? 'selected' : '' ?>>
                            <?= h($ag['nom_complet']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="filter-actions">
                <button type="submit" class="btn btn-primary">Filtrer</button>
                <?php if ($filtre_statut || $filtre_direction || $filtre_priorite || $filtre_agent || $filtre_recherche): ?>
                    <a href="/dcsi/admin/demandes.php" class="btn btn-outline" title="Réinitialiser">✕</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<!-- Tableau des demandes -->
<div class="card">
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
                    <th>Technicien assigné</th>
                    <th>Statut</th>
                    <th style="text-align: right;">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($demandes)): ?>
                    <tr>
                        <td colspan="9" style="text-align: center; padding: 2.5rem; color: var(--color-text-muted);">
                            Aucune demande d'intervention ne correspond aux critères sélectionnés.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($demandes as $d): ?>
                        <tr>
                            <td>
                                <a href="/dcsi/admin/demande_view.php?id=<?= $d['id'] ?>" style="font-weight: 700;">
                                    <?= h($d['numero']) ?>
                                </a>
                            </td>
                            <td style="white-space: nowrap; color: var(--color-text-muted); font-size: .83rem;">
                                <?= date('d/m/Y H:i', strtotime($d['date_demande'])) ?>
                            </td>
                            <td>
                                <strong><?= h(trim($d['demandeur_prenom'] . ' ' . $d['demandeur_nom'])) ?></strong>
                                <?php if ($d['demandeur_telephone']): ?>
                                    <div style="font-size: .78rem; color: var(--color-text-muted);"><?= h($d['demandeur_telephone']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div style="font-weight: 500;"><?= h($d['direction_libelle']) ?></div>
                                <div style="font-size: .8rem; color: var(--color-text-muted);">Bur. <?= h($d['bureau']) ?></div>
                            </td>
                            <td>
                                <?= format_priorite_demande($d['priorite']) ?>
                            </td>
                            <td style="max-width: 250px;">
                                <div style="font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                                    <?= h($d['objet']) ?>
                                </div>
                                <?php if ($d['type_libelle']): ?>
                                    <span style="font-size: .75rem; color: var(--color-text-muted);"><?= h($d['type_libelle']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($d['agent_nom']): ?>
                                    <span style="color: var(--color-primary-hover); font-weight: 500;">
                                        👨‍🔧 <?= h($d['agent_nom']) ?>
                                    </span>
                                <?php else: ?>
                                    <span style="color: #ff7675; font-size: .82rem; font-style: italic;">
                                        ⚠️ Non assigné
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= format_statut_demande($d['statut']) ?>
                            </td>
                            <td style="text-align: right; white-space: nowrap;">
                                <a href="/dcsi/admin/demande_view.php?id=<?= $d['id'] ?>" class="btn btn-outline btn-sm">
                                    Traiter →
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Pagination -->
<?php if ($totalPages > 1): ?>
    <div class="pagination">
        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
            <?php
            $query = $_GET;
            $query['page'] = $i;
            $url = '?' . http_build_query($query);
            ?>
            <a href="<?= h($url) ?>" class="<?= $i === $page ? 'active' : '' ?>">
                <?= $i ?>
            </a>
        <?php endfor; ?>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
