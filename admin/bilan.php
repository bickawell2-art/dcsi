<?php
/**
 * Bilan complet des interventions & Répertoire des pannes (côté administrateur).
 * Classe les pannes de la plus fréquente à la moins fréquente et permet
 * le téléchargement de la fiche complète au format PDF.
 */
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/bilan_queries.php';
require_role('admin');

$pdo = getDB();

$filters = bilan_parse_filters($_GET);
$data    = bilan_fetch_data($pdo, $filters);

$kpis          = $data['kpis'];
$pannesParType = $data['pannes_par_type'];
$pannesMotifs  = $data['pannes_motifs'];
$parSite       = $data['par_site'];
$parBureau     = $data['par_bureau'];
$parAgent      = $data['par_agent'];
$parMois       = $data['par_mois'];
$interventions = $data['interventions'];
$lists         = $data['lists'];

// Construire la query string des filtres actifs pour le lien de téléchargement PDF
$pdfQuery = http_build_query(array_filter([
    'periode'           => $filters['periode'],
    'date_debut'        => $filters['date_debut'],
    'date_fin'          => $filters['date_fin'],
    'site_id'           => $filters['site_id'] ?: null,
    'type_id'           => $filters['type_id'] ?: null,
    'agent_id'          => $filters['agent_id'] ?: null,
    'statut'            => $filters['statut'] !== '' ? $filters['statut'] : null,
    'inclure_archivees' => $filters['inclure_archivees'] ? 1 : null,
], static fn($v) => $v !== null && $v !== ''));

$pdfUrl = '/dcsi/admin/bilan_pdf.php' . ($pdfQuery !== '' ? '?' . $pdfQuery : '');

$pageTitle = 'DCSI – Bilan des interventions & Répertoire des pannes';
require __DIR__ . '/../includes/header.php';
?>

<div class="action-bar no-print">
    <h1 class="page-title" style="margin-bottom:0;">
        Bilan des interventions &amp; Pannes
        <small>Analyse complète et classement des pannes de la plus fréquente à la moins fréquente</small>
    </h1>
    <div class="action-bar-group">
        <a href="<?= h($pdfUrl) ?>" class="btn btn-primary btn-sm">
            📄 Télécharger en PDF
        </a>
        <button type="button" onclick="window.print()" class="btn btn-outline btn-sm">
            🖨 Imprimer
        </button>
        <a href="/dcsi/admin/interventions.php" class="btn btn-outline btn-sm">← Interventions</a>
    </div>
</div>

<!-- Filtres du bilan -->
<div class="card no-print" style="margin-bottom:1.25rem;">
    <div class="card-header">
        <h2>Paramètres du bilan</h2>
        <span style="font-size:13px; color:var(--texte-2);">Les filtres s'appliquent également au document PDF téléchargé</span>
    </div>
    <div class="card-body" style="padding:1rem 1.25rem;">
        <form method="GET" action="/dcsi/admin/bilan.php" class="filter-form" id="bilanFilterForm">
            <div class="form-group">
                <label for="periode">Période</label>
                <select id="periode" name="periode" class="form-control">
                    <option value="tout" <?= $filters['periode'] === 'tout' ? 'selected' : '' ?>>Tout l'historique</option>
                    <option value="mois_courant" <?= $filters['periode'] === 'mois_courant' ? 'selected' : '' ?>>Mois en cours</option>
                    <option value="mois_precedent" <?= $filters['periode'] === 'mois_precedent' ? 'selected' : '' ?>>Mois précédent</option>
                    <option value="trimestre" <?= $filters['periode'] === 'trimestre' ? 'selected' : '' ?>>Trimestre en cours</option>
                    <option value="annee_courante" <?= $filters['periode'] === 'annee_courante' ? 'selected' : '' ?>>Année en cours</option>
                    <option value="personnalise" <?= $filters['periode'] === 'personnalise' ? 'selected' : '' ?>>Personnalisée</option>
                </select>
            </div>

            <div class="form-group">
                <label for="date_debut">Du</label>
                <input type="date" id="date_debut" name="date_debut" class="form-control" value="<?= h($filters['date_debut']) ?>">
            </div>

            <div class="form-group">
                <label for="date_fin">Au</label>
                <input type="date" id="date_fin" name="date_fin" class="form-control" value="<?= h($filters['date_fin']) ?>">
            </div>

            <div class="form-group">
                <label for="site_id">Site</label>
                <select id="site_id" name="site_id" class="form-control">
                    <option value="0">Tous les sites</option>
                    <?php foreach ($lists['sites'] as $s): ?>
                        <option value="<?= (int)$s['id'] ?>" <?= $filters['site_id'] === (int)$s['id'] ? 'selected' : '' ?>>
                            <?= h($s['libelle']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="type_id">Type de panne</label>
                <select id="type_id" name="type_id" class="form-control">
                    <option value="0">Tous les types</option>
                    <?php foreach ($lists['types'] as $t): ?>
                        <option value="<?= (int)$t['id'] ?>" <?= $filters['type_id'] === (int)$t['id'] ? 'selected' : '' ?>>
                            <?= h($t['libelle']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="agent_id">Agent</label>
                <select id="agent_id" name="agent_id" class="form-control">
                    <option value="0">Tous les agents</option>
                    <?php foreach ($lists['agents'] as $a): ?>
                        <option value="<?= (int)$a['id'] ?>" <?= $filters['agent_id'] === (int)$a['id'] ? 'selected' : '' ?>>
                            <?= h($a['nom_complet']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="statut">Statut</label>
                <select id="statut" name="statut" class="form-control">
                    <option value="">Tous</option>
                    <option value="terminee" <?= $filters['statut'] === 'terminee' ? 'selected' : '' ?>>Terminées</option>
                    <option value="en_cours" <?= $filters['statut'] === 'en_cours' ? 'selected' : '' ?>>En cours</option>
                </select>
            </div>

            <div class="form-group" style="display:flex; align-items:center; min-height:44px;">
                <label class="form-check" style="margin-bottom:0; cursor:pointer;">
                    <input type="checkbox" name="inclure_archivees" value="1" <?= $filters['inclure_archivees'] ? 'checked' : '' ?>>
                    <span>Inclure archivées</span>
                </label>
            </div>

            <div class="filter-actions">
                <button type="submit" class="btn btn-primary btn-sm">Actualiser</button>
                <a href="/dcsi/admin/bilan.php" class="btn btn-outline btn-sm">Réinitialiser</a>
            </div>
        </form>
    </div>
</div>

<!-- Bandeau du périmètre retenu -->
<div class="alert alert-info" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:.75rem;">
    <div>
        <strong>Périmètre du bilan :</strong>
        <?= h(implode(' • ', $data['resume_filtres'])) ?>
    </div>
    <a href="<?= h($pdfUrl) ?>" class="btn btn-primary btn-sm no-print">⬇ Télécharger cette fiche PDF</a>
</div>

<!-- KPIs généraux -->
<div class="stats-grid">
    <div class="stat-card">
        <span class="stat-label">Total des interventions</span>
        <span class="stat-value"><?= $kpis['total'] ?></span>
        <small><?= $kpis['lies_demande'] ?> issue(s) de demandes • <?= $kpis['internes'] ?> directe(s)</small>
    </div>
    <div class="stat-card" style="border-left: 4px solid var(--vert);">
        <span class="stat-label">Interventions terminées</span>
        <span class="stat-value"><?= $kpis['terminees'] ?></span>
        <small>Taux de résolution : <strong><?= number_format($kpis['taux_resolution'], 1, ',', ' ') ?> %</strong></small>
    </div>
    <div class="stat-card" style="border-left: 4px solid var(--bleu);">
        <span class="stat-label">Interventions en cours</span>
        <span class="stat-value"><?= $kpis['en_cours'] ?></span>
        <small><?= $kpis['total'] > 0 ? number_format(100 - $kpis['taux_resolution'], 1, ',', ' ') . ' % du total' : 'Aucune fiche' ?></small>
    </div>
    <div class="stat-card" style="border-left: 4px solid var(--jaune);">
        <span class="stat-label">Durée moyenne</span>
        <span class="stat-value" style="font-size:1.65rem; padding:.25rem 0;"><?= h($kpis['duree_moyenne_str']) ?></span>
        <small>
            <?php if ($kpis['nb_avec_duree'] > 0): ?>
                Min : <?= h($kpis['duree_min_str']) ?> • Max : <?= h($kpis['duree_max_str']) ?> (<?= $kpis['nb_avec_duree'] ?> fiche<?= $kpis['nb_avec_duree'] > 1 ? 's' : '' ?>)
            <?php else: ?>
                Calculée sur les fiches datées (début &amp; fin)
            <?php endif; ?>
        </small>
    </div>
</div>

<?php if ($kpis['panne_plus_frequente'] && $kpis['panne_moins_frequente']): ?>
<div class="bilan-highlights">
    <div class="bilan-highlight-card bilan-highlight-top">
        <span class="bilan-highlight-tag">Panne la plus fréquente (#1)</span>
        <div class="bilan-highlight-title"><?= h($kpis['panne_plus_frequente']['libelle']) ?></div>
        <div class="bilan-highlight-meta">
            <strong><?= (int)$kpis['panne_plus_frequente']['total'] ?></strong> intervention(s)
            (<?= number_format($kpis['panne_plus_frequente']['pourcentage'], 1, ',', ' ') ?> %)
            • Durée moy. : <?= h($kpis['panne_plus_frequente']['duree_moyenne_str']) ?>
        </div>
    </div>
    <div class="bilan-highlight-card bilan-highlight-low">
        <span class="bilan-highlight-tag">Panne la moins fréquente (#<?= (int)$kpis['panne_moins_frequente']['rang'] ?>)</span>
        <div class="bilan-highlight-title"><?= h($kpis['panne_moins_frequente']['libelle']) ?></div>
        <div class="bilan-highlight-meta">
            <strong><?= (int)$kpis['panne_moins_frequente']['total'] ?></strong> intervention(s)
            (<?= number_format($kpis['panne_moins_frequente']['pourcentage'], 1, ',', ' ') ?> %)
            • Durée moy. : <?= h($kpis['panne_moins_frequente']['duree_moyenne_str']) ?>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- 1. Classement des pannes par catégorie (du plus fréquent au moins fréquent) -->
<div class="card">
    <div class="card-header">
        <div>
            <h2>1. Répertoire des pannes par catégorie (de la plus fréquente à la moins fréquente)</h2>
            <small>Classement complet de toutes les catégories d'incidents selon le volume d'interventions</small>
        </div>
        <span class="badge badge-done"><?= count($pannesParType) ?> catégorie<?= count($pannesParType) > 1 ? 's' : '' ?></span>
    </div>
    <div class="card-body" style="padding:0;">
        <?php if (empty($pannesParType)): ?>
            <div class="empty-state">
                <div class="icon">📊</div>
                <p>Aucune catégorie de panne enregistrée.</p>
            </div>
        <?php else: ?>
            <div class="table-container" style="margin-bottom:0; border:none;">
                <table>
                    <thead>
                        <tr>
                            <th>Rang</th>
                            <th>Type de panne</th>
                            <th style="text-align:right;">Interventions</th>
                            <th style="min-width:190px;">Part &amp; Fréquence</th>
                            <th style="text-align:right;">Terminées</th>
                            <th style="text-align:right;">En cours</th>
                            <th>Durée moy.</th>
                            <th>Fréquence</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php
                    $freqBadgeClasses = [
                        'Très fréquente' => 'badge-rejetee',
                        'Fréquente'      => 'badge-affectee',
                        'Modérée'        => 'badge-nouvelle',
                        'Rare'           => 'badge-done',
                    ];
                    foreach ($pannesParType as $pt):
                        $freqBadgeClass = $freqBadgeClasses[$pt['niveau_frequence']] ?? 'badge-archived';
                    ?>
                        <tr>
                            <td><strong>#<?= (int)$pt['rang'] ?></strong></td>
                            <td>
                                <strong><?= h($pt['libelle']) ?></strong>
                                <?php if ((int)$pt['actif'] === 0): ?>
                                    <span class="badge badge-archived" style="margin-left:.35rem;">Inactif</span>
                                <?php endif; ?>
                            </td>
                            <td style="text-align:right; font-weight:700;"><?= (int)$pt['total'] ?></td>
                            <td>
                                <div class="freq-bar-wrap">
                                    <div class="freq-bar-track">
                                        <div class="freq-bar-fill" style="width: <?= (float)$pt['ratio_max'] ?>%;"></div>
                                    </div>
                                    <span class="freq-bar-pct"><?= number_format($pt['pourcentage'], 1, ',', ' ') ?> %</span>
                                </div>
                            </td>
                            <td style="text-align:right; color:var(--vert); font-weight:600;"><?= (int)$pt['terminees'] ?></td>
                            <td style="text-align:right; color:var(--bleu); font-weight:600;"><?= (int)$pt['en_cours'] ?></td>
                            <td><?= h($pt['duree_moyenne_str']) ?></td>
                            <td><span class="badge <?= $freqBadgeClass ?>"><?= h($pt['niveau_frequence']) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- 2. Répertoire détaillé des pannes / motifs constatés -->
<div class="card">
    <div class="card-header">
        <div>
            <h2>2. Répertoire détaillé des pannes signalées (du plus fréquent au moins fréquent)</h2>
            <small>Regroupement des pannes concrètes et travaux exécutés par ordre décroissant d'occurrences</small>
        </div>
        <span class="badge badge-nouvelle"><?= count($pannesMotifs) ?> panne<?= count($pannesMotifs) > 1 ? 's' : '' ?> distincte<?= count($pannesMotifs) > 1 ? 's' : '' ?></span>
    </div>
    <div class="card-body" style="padding:0;">
        <?php if (empty($pannesMotifs)): ?>
            <div class="empty-state">
                <div class="icon">🔍</div>
                <p>Aucune panne enregistrée sur la période sélectionnée.</p>
            </div>
        <?php else: ?>
            <div class="table-container" style="margin-bottom:0; border:none;">
                <table>
                    <thead>
                        <tr>
                            <th>Rang</th>
                            <th>Panne / Motif constaté</th>
                            <th>Catégorie</th>
                            <th style="text-align:right;">Occurrences</th>
                            <th style="text-align:right;">Part</th>
                            <th style="text-align:right;">Terminées / En cours</th>
                            <th>Bureaux concernés</th>
                            <th>Dernière occurrence</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($pannesMotifs as $pm): ?>
                        <tr>
                            <td><strong>#<?= (int)$pm['rang'] ?></strong></td>
                            <td><strong><?= h($pm['motif']) ?></strong></td>
                            <td><span class="badge badge-archived"><?= h($pm['type_principal']) ?></span></td>
                            <td style="text-align:right; font-weight:700;"><?= (int)$pm['total'] ?></td>
                            <td style="text-align:right;"><?= number_format($pm['pourcentage'], 1, ',', ' ') ?> %</td>
                            <td style="text-align:right;">
                                <span style="color:var(--vert); font-weight:600;"><?= (int)$pm['terminees'] ?></span>
                                /
                                <span style="color:var(--bleu); font-weight:600;"><?= (int)$pm['en_cours'] ?></span>
                            </td>
                            <td style="font-size:14px; color:var(--texte-2);"><?= h($pm['bureaux_str']) ?></td>
                            <td style="white-space:nowrap;"><?= date('d/m/Y', strtotime($pm['derniere_date'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- 3. Répartitions par Site et par Agent -->
<div class="bilan-two-cols">
    <div class="card">
        <div class="card-header">
            <h2>3. Bilan par site</h2>
            <small>Du plus sollicité au moins sollicité</small>
        </div>
        <div class="card-body" style="padding:0;">
            <?php if (empty($parSite)): ?>
                <div class="empty-state"><p>Aucune intervention sur les sites.</p></div>
            <?php else: ?>
                <div class="table-container" style="margin-bottom:0; border:none;">
                    <table>
                        <thead>
                            <tr>
                                <th>Site</th>
                                <th style="text-align:right;">Total</th>
                                <th style="text-align:right;">Part</th>
                                <th style="text-align:right;">Term. / En cours</th>
                                <th>Durée moy.</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($parSite as $ps): ?>
                            <tr>
                                <td><strong><?= h($ps['libelle']) ?></strong></td>
                                <td style="text-align:right; font-weight:700;"><?= (int)$ps['total'] ?></td>
                                <td style="text-align:right;"><?= number_format($ps['pourcentage'], 1, ',', ' ') ?> %</td>
                                <td style="text-align:right;">
                                    <span style="color:var(--vert); font-weight:600;"><?= (int)$ps['terminees'] ?></span> /
                                    <span style="color:var(--bleu); font-weight:600;"><?= (int)$ps['en_cours'] ?></span>
                                </td>
                                <td><?= h($ps['duree_moyenne_str']) ?></td>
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
            <h2>4. Bilan par technicien / agent</h2>
            <small>Charge et taux de résolution</small>
        </div>
        <div class="card-body" style="padding:0;">
            <?php if (empty($parAgent)): ?>
                <div class="empty-state"><p>Aucune donnée agent sur ce périmètre.</p></div>
            <?php else: ?>
                <div class="table-container" style="margin-bottom:0; border:none;">
                    <table>
                        <thead>
                            <tr>
                                <th>Agent</th>
                                <th style="text-align:right;">Total</th>
                                <th style="text-align:right;">Terminées</th>
                                <th style="text-align:right;">En cours</th>
                                <th style="text-align:right;">Résolution</th>
                                <th>Durée moy.</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($parAgent as $pa): ?>
                            <tr>
                                <td><strong><?= h($pa['nom']) ?></strong></td>
                                <td style="text-align:right; font-weight:700;"><?= (int)$pa['total'] ?></td>
                                <td style="text-align:right; color:var(--vert); font-weight:600;"><?= (int)$pa['terminees'] ?></td>
                                <td style="text-align:right; color:var(--bleu); font-weight:600;"><?= (int)$pa['en_cours'] ?></td>
                                <td style="text-align:right;"><?= number_format($pa['taux_resolution'], 1, ',', ' ') ?> %</td>
                                <td><?= h($pa['duree_moyenne_str']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- 5. Bureaux & Évolution mensuelle -->
<div class="bilan-two-cols">
    <div class="card">
        <div class="card-header">
            <h2>5. Bureaux les plus impactés</h2>
            <small>Classement par volume d'interventions</small>
        </div>
        <div class="card-body" style="padding:0;">
            <?php if (empty($parBureau)): ?>
                <div class="empty-state"><p>Aucun bureau recensé.</p></div>
            <?php else: ?>
                <div class="table-container" style="margin-bottom:0; border:none;">
                    <table>
                        <thead>
                            <tr>
                                <th>Bureau</th>
                                <th>Site</th>
                                <th style="text-align:right;">Total</th>
                                <th style="text-align:right;">Part</th>
                                <th style="text-align:right;">Term. / En cours</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($parBureau as $pb): ?>
                            <tr>
                                <td><strong><?= h($pb['bureau']) ?></strong></td>
                                <td><?= h($pb['site_libelle']) ?></td>
                                <td style="text-align:right; font-weight:700;"><?= (int)$pb['total'] ?></td>
                                <td style="text-align:right;"><?= number_format($pb['pourcentage'], 1, ',', ' ') ?> %</td>
                                <td style="text-align:right;">
                                    <span style="color:var(--vert); font-weight:600;"><?= (int)$pb['terminees'] ?></span> /
                                    <span style="color:var(--bleu); font-weight:600;"><?= (int)$pb['en_cours'] ?></span>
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
            <h2>6. Évolution mensuelle</h2>
            <small>Volume d'interventions par mois</small>
        </div>
        <div class="card-body" style="padding:0;">
            <?php if (empty($parMois)): ?>
                <div class="empty-state"><p>Aucune donnée mensuelle disponible.</p></div>
            <?php else: ?>
                <div class="table-container" style="margin-bottom:0; border:none;">
                    <table>
                        <thead>
                            <tr>
                                <th>Mois</th>
                                <th style="text-align:right;">Total</th>
                                <th style="text-align:right;">Terminées</th>
                                <th style="text-align:right;">En cours</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($parMois as $pm): ?>
                            <tr>
                                <td><strong><?= h($pm['mois_libelle']) ?></strong></td>
                                <td style="text-align:right; font-weight:700;"><?= (int)$pm['total'] ?></td>
                                <td style="text-align:right; color:var(--vert); font-weight:600;"><?= (int)$pm['terminees'] ?></td>
                                <td style="text-align:right; color:var(--bleu); font-weight:600;"><?= (int)$pm['en_cours'] ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- 7. Relevé détaillé de toutes les interventions du bilan -->
<div class="card">
    <div class="card-header">
        <div>
            <h2>7. Relevé détaillé des interventions</h2>
            <small><?= count($interventions) ?> fiche<?= count($interventions) > 1 ? 's' : '' ?> incluse<?= count($interventions) > 1 ? 's' : '' ?> dans le bilan</small>
        </div>
        <a href="<?= h($pdfUrl) ?>" class="btn btn-outline btn-sm no-print">📄 Exporter en PDF</a>
    </div>
    <div class="card-body" style="padding:0;">
        <?php if (empty($interventions)): ?>
            <div class="empty-state">
                <div class="icon">📋</div>
                <p>Aucune intervention ne correspond aux critères sélectionnés.</p>
            </div>
        <?php else: ?>
            <div class="table-container" style="margin-bottom:0; border:none;">
                <table>
                    <thead>
                        <tr>
                            <th>N° Fiche</th>
                            <th>Date</th>
                            <th>Type de panne</th>
                            <th>Motif / Travaux</th>
                            <th>Bureau &amp; Site</th>
                            <th>Agent</th>
                            <th>Statut</th>
                            <th>Durée</th>
                            <th class="no-print"></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($interventions as $row): ?>
                        <tr>
                            <td><strong><?= h($row['numero']) ?></strong></td>
                            <td style="white-space:nowrap;"><?= date('d/m/Y', strtotime($row['date_demande'])) ?></td>
                            <td><span class="badge badge-archived"><?= h($row['type_libelle']) ?></span></td>
                            <td style="max-width:260px;"><?= h($row['motif_court']) ?></td>
                            <td>
                                <strong><?= h($row['bureau']) ?></strong>
                                <div style="font-size:13px; color:var(--texte-2);"><?= h($row['site_libelle']) ?></div>
                            </td>
                            <td><?= h($row['agent_nom']) ?></td>
                            <td>
                                <?php if (!empty($row['archivee'])): ?>
                                    <span class="badge badge-archived">Archivée</span>
                                <?php elseif (!empty($row['date_fin'])): ?>
                                    <span class="badge badge-done">Terminée</span>
                                <?php else: ?>
                                    <span class="badge badge-progress">En cours</span>
                                <?php endif; ?>
                            </td>
                            <td style="white-space:nowrap;"><?= h($row['duree_str']) ?></td>
                            <td class="no-print">
                                <a href="/dcsi/admin/intervention_view.php?id=<?= (int)$row['id'] ?>" class="btn btn-outline btn-sm">Voir</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
(function () {
    const periodeSelect = document.getElementById('periode');
    const dateDebut = document.getElementById('date_debut');
    const dateFin = document.getElementById('date_fin');
    if (!periodeSelect || !dateDebut || !dateFin) return;

    function pad(n) { return String(n).padStart(2, '0'); }
    function fmt(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }

    periodeSelect.addEventListener('change', function () {
        const now = new Date();
        const val = periodeSelect.value;
        if (val === 'tout') {
            dateDebut.value = '';
            dateFin.value = '';
        } else if (val === 'mois_courant') {
            dateDebut.value = fmt(new Date(now.getFullYear(), now.getMonth(), 1));
            dateFin.value = fmt(now);
        } else if (val === 'mois_precedent') {
            const first = new Date(now.getFullYear(), now.getMonth() - 1, 1);
            const last = new Date(now.getFullYear(), now.getMonth(), 0);
            dateDebut.value = fmt(first);
            dateFin.value = fmt(last);
        } else if (val === 'trimestre') {
            const qMonth = Math.floor(now.getMonth() / 3) * 3;
            dateDebut.value = fmt(new Date(now.getFullYear(), qMonth, 1));
            dateFin.value = fmt(now);
        } else if (val === 'annee_courante') {
            dateDebut.value = now.getFullYear() + '-01-01';
            dateFin.value = fmt(now);
        }
    });

    [dateDebut, dateFin].forEach(function (inp) {
        inp.addEventListener('change', function () {
            if (dateDebut.value || dateFin.value) {
                periodeSelect.value = 'personnalise';
            }
        });
    });
})();
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
