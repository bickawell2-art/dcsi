<?php
/**
 * Export PDF de la fiche de bilan complet des interventions
 * et du répertoire des pannes (de la plus fréquente à la moins fréquente).
 */
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/bilan_queries.php';
require_once __DIR__ . '/../includes/PdfReport.php';
require_role('admin');

$pdo     = getDB();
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

log_action('export_bilan_pdf', 'interventions', null);

$auteur = trim(($_SESSION['user_prenom'] ?? '') . ' ' . ($_SESSION['user_nom'] ?? '')) ?: 'Administrateur';
$genereLe = date('d/m/Y à H:i');

$pdf = new PdfReport(
    'DCSI - Bilan complet des interventions',
    $auteur,
    "© " . date('Y') . " Ministère de la Communication et des Médias (DCSI) | Générée le $genereLe"
);

// 1. En-tête institutionnel
$metaLines = [
    "Édité le : $genereLe   |   Par : $auteur",
    'Périmètre : ' . implode('  •  ', array_slice($data['resume_filtres'], 0, 3)),
];
$suiteFiltres = array_slice($data['resume_filtres'], 3);
if (!empty($suiteFiltres)) {
    $metaLines[] = 'Filtres complémentaires : ' . implode('  •  ', $suiteFiltres);
}

$pdf->drawReportHeader(
    'FICHE DE BILAN COMPLET DES INTERVENTIONS',
    'Ministère de la Communication et des Médias (DCSI) - Répertoire des pannes',
    $metaLines
);

// 2. Indicateurs clés
$pdf->drawSectionTitle('Synthèse générale', 'Indicateurs globaux calculés sur le périmètre sélectionné');
$pdf->drawKpiCards([
    [
        'label'  => 'TOTAL INTERVENTIONS',
        'value'  => (string)$kpis['total'],
        'sub'    => $kpis['lies_demande'] . ' demande(s) • ' . $kpis['internes'] . ' interne(s)',
        'accent' => [11, 107, 69],
    ],
    [
        'label'  => 'TERMINÉES',
        'value'  => (string)$kpis['terminees'],
        'sub'    => 'Taux résolution : ' . number_format($kpis['taux_resolution'], 1, ',', ' ') . ' %',
        'accent' => [8, 77, 50],
    ],
    [
        'label'  => 'EN COURS',
        'value'  => (string)$kpis['en_cours'],
        'sub'    => $kpis['total'] > 0
            ? number_format(100 - $kpis['taux_resolution'], 1, ',', ' ') . ' % en attente'
            : 'Aucune fiche',
        'accent' => [31, 78, 140],
    ],
    [
        'label'  => 'DURÉE MOYENNE',
        'value'  => $kpis['duree_moyenne_str'],
        'sub'    => $kpis['nb_avec_duree'] > 0
            ? 'Min ' . $kpis['duree_min_str'] . ' / Max ' . $kpis['duree_max_str']
            : 'Selon fiches datées',
        'accent' => [242, 194, 0],
    ],
]);

if ($kpis['panne_plus_frequente'] && $kpis['panne_moins_frequente']) {
    $top = $kpis['panne_plus_frequente'];
    $low = $kpis['panne_moins_frequente'];
    $pdf->drawHighlightBox(
        'PANNE LA PLUS FRÉQUENTE (#1)',
        $top['libelle'] . ' : ' . $top['total'] . ' interv. (' . number_format($top['pourcentage'], 1, ',', ' ') . ' %)',
        'PANNE LA MOINS FRÉQUENTE',
        $low['libelle'] . ' : ' . $low['total'] . ' interv. (' . number_format($low['pourcentage'], 1, ',', ' ') . ' %)'
    );
}

// 3. Répertoire des pannes par catégorie (de la plus fréquente à la moins fréquente)
$pdf->drawSectionTitle(
    '1. Répertoire des pannes par catégorie (de la plus fréquente à la moins fréquente)',
    'Classement de toutes les catégories par volume décroissant d\'interventions'
);

$rowsTypes = [];
foreach ($pannesParType as $pt) {
    $rowsTypes[] = [
        'rang'       => '#' . $pt['rang'],
        'libelle'    => $pt['libelle'] . ((int)$pt['actif'] === 0 ? ' (Inactif)' : ''),
        'total'      => (string)$pt['total'],
        'part'       => number_format($pt['pourcentage'], 1, ',', ' ') . ' %',
        'ratio_max'  => $pt['ratio_max'],
        'terminees'  => (string)$pt['terminees'],
        'en_cours'   => (string)$pt['en_cours'],
        'duree_moy'  => $pt['duree_moyenne_str'],
        'niveau'     => $pt['niveau_frequence'],
    ];
}

$pdf->drawTable([
    ['key' => 'rang',      'label' => 'Rang',       'width' => 34,    'align' => 'C', 'bold' => true],
    ['key' => 'libelle',   'label' => 'Catégorie',  'width' => 135,   'align' => 'L', 'bold' => true],
    ['key' => 'total',     'label' => 'Nb',         'width' => 42,    'align' => 'R', 'bold' => true],
    ['key' => 'part',      'label' => 'Part',       'width' => 118,   'align' => 'L', 'bar_key' => 'ratio_max'],
    ['key' => 'terminees', 'label' => 'Term.',      'width' => 44,    'align' => 'R'],
    ['key' => 'en_cours',  'label' => 'En cours',   'width' => 48,    'align' => 'R'],
    ['key' => 'duree_moy', 'label' => 'Durée moy.', 'width' => 54,    'align' => 'L'],
    ['key' => 'niveau',    'label' => 'Fréquence',  'width' => 52.28, 'align' => 'L'],
], $rowsTypes, ['empty_message' => 'Aucune catégorie de panne enregistrée.']);

// 4. Répertoire détaillé des pannes / motifs constatés
$pdf->drawSectionTitle(
    '2. Répertoire détaillé des pannes signalées (du plus fréquent au moins fréquent)',
    'Regroupement par objet / nature des travaux par ordre décroissant d\'occurrences'
);

$rowsMotifs = [];
foreach ($pannesMotifs as $pm) {
    $rowsMotifs[] = [
        'rang'      => '#' . $pm['rang'],
        'motif'     => $pm['motif'],
        'categorie' => $pm['type_principal'],
        'total'     => (string)$pm['total'],
        'part'      => number_format($pm['pourcentage'], 1, ',', ' ') . ' %',
        'etat'      => $pm['terminees'] . ' / ' . $pm['en_cours'],
        'bureaux'   => $pm['bureaux_str'],
        'derniere'  => date('d/m/Y', strtotime($pm['derniere_date'])),
    ];
}

$pdf->drawTable([
    ['key' => 'rang',      'label' => 'Rang',            'width' => 32,    'align' => 'C', 'bold' => true],
    ['key' => 'motif',     'label' => 'Panne / Motif',   'width' => 165,   'align' => 'L', 'bold' => true],
    ['key' => 'categorie', 'label' => 'Catégorie',       'width' => 72,    'align' => 'L'],
    ['key' => 'total',     'label' => 'Nb',              'width' => 36,    'align' => 'R', 'bold' => true],
    ['key' => 'part',      'label' => 'Part',            'width' => 42,    'align' => 'R'],
    ['key' => 'etat',      'label' => 'T / EC',          'width' => 44,    'align' => 'C'],
    ['key' => 'bureaux',   'label' => 'Bureaux',         'width' => 82,    'align' => 'L'],
    ['key' => 'derniere',  'label' => 'Dernière',        'width' => 54.28, 'align' => 'C'],
], $rowsMotifs, ['empty_message' => 'Aucune panne signalée sur le périmètre sélectionné.']);

// 5. Bilan par Site
$pdf->drawSectionTitle('3. Bilan par site', 'Répartition des interventions par site (du plus sollicité au moins sollicité)');
$rowsSite = [];
foreach ($parSite as $ps) {
    $rowsSite[] = [
        'libelle'   => $ps['libelle'],
        'total'     => (string)$ps['total'],
        'part'      => number_format($ps['pourcentage'], 1, ',', ' ') . ' %',
        'terminees' => (string)$ps['terminees'],
        'en_cours'  => (string)$ps['en_cours'],
        'duree_moy' => $ps['duree_moyenne_str'],
    ];
}
$pdf->drawTable([
    ['key' => 'libelle',   'label' => 'Site',          'width' => 195,   'align' => 'L', 'bold' => true],
    ['key' => 'total',     'label' => 'Total',         'width' => 65,    'align' => 'R', 'bold' => true],
    ['key' => 'part',      'label' => 'Part',          'width' => 65,    'align' => 'R'],
    ['key' => 'terminees', 'label' => 'Terminées',     'width' => 65,    'align' => 'R'],
    ['key' => 'en_cours',  'label' => 'En cours',      'width' => 65,    'align' => 'R'],
    ['key' => 'duree_moy', 'label' => 'Durée moyenne', 'width' => 72.28, 'align' => 'L'],
], $rowsSite);

// 6. Bilan par Agent
$pdf->drawSectionTitle('4. Bilan par technicien / agent', 'Charge d\'activité et taux de résolution par agent');
$rowsAgent = [];
foreach ($parAgent as $pa) {
    $rowsAgent[] = [
        'nom'        => $pa['nom'],
        'total'      => (string)$pa['total'],
        'terminees'  => (string)$pa['terminees'],
        'en_cours'   => (string)$pa['en_cours'],
        'resolution' => number_format($pa['taux_resolution'], 1, ',', ' ') . ' %',
        'duree_moy'  => $pa['duree_moyenne_str'],
    ];
}
$pdf->drawTable([
    ['key' => 'nom',        'label' => 'Agent / Technicien', 'width' => 175,   'align' => 'L', 'bold' => true],
    ['key' => 'total',      'label' => 'Total',              'width' => 55,    'align' => 'R', 'bold' => true],
    ['key' => 'terminees',  'label' => 'Terminées',          'width' => 65,    'align' => 'R'],
    ['key' => 'en_cours',   'label' => 'En cours',           'width' => 60,    'align' => 'R'],
    ['key' => 'resolution', 'label' => 'Résolution',         'width' => 75,    'align' => 'R'],
    ['key' => 'duree_moy',  'label' => 'Durée moyenne',      'width' => 97.28, 'align' => 'L'],
], $rowsAgent);

// 7. Bureaux les plus impactés
$pdf->drawSectionTitle('5. Bureaux les plus impactés', 'Classement des bureaux par volume d\'interventions');
$rowsBureau = [];
foreach ($parBureau as $pb) {
    $rowsBureau[] = [
        'bureau' => $pb['bureau'],
        'site'   => $pb['site_libelle'],
        'total'  => (string)$pb['total'],
        'part'   => number_format($pb['pourcentage'], 1, ',', ' ') . ' %',
        'etat'   => $pb['terminees'] . ' / ' . $pb['en_cours'],
    ];
}
$pdf->drawTable([
    ['key' => 'bureau', 'label' => 'Bureau',          'width' => 190,   'align' => 'L', 'bold' => true],
    ['key' => 'site',   'label' => 'Site',            'width' => 135,   'align' => 'L'],
    ['key' => 'total',  'label' => 'Total',           'width' => 55,    'align' => 'R', 'bold' => true],
    ['key' => 'part',   'label' => 'Part',            'width' => 55,    'align' => 'R'],
    ['key' => 'etat',   'label' => 'Term. / En cours','width' => 92.28, 'align' => 'C'],
], $rowsBureau);

// 8. Évolution mensuelle
if (!empty($parMois)) {
    $pdf->drawSectionTitle('6. Évolution mensuelle', 'Nombre d\'interventions par mois sur la période');
    $rowsMois = [];
    foreach ($parMois as $pm) {
        $rowsMois[] = [
            'mois'      => $pm['mois_libelle'],
            'total'     => (string)$pm['total'],
            'terminees' => (string)$pm['terminees'],
            'en_cours'  => (string)$pm['en_cours'],
        ];
    }
    $pdf->drawTable([
        ['key' => 'mois',      'label' => 'Mois',      'width' => 227.28, 'align' => 'L', 'bold' => true],
        ['key' => 'total',     'label' => 'Total',     'width' => 100,    'align' => 'R', 'bold' => true],
        ['key' => 'terminees', 'label' => 'Terminées', 'width' => 100,    'align' => 'R'],
        ['key' => 'en_cours',  'label' => 'En cours',  'width' => 100,    'align' => 'R'],
    ], $rowsMois);
}

// 9. Relevé détaillé des interventions
$pdf->drawSectionTitle(
    '7. Relevé détaillé des fiches d\'intervention',
    count($interventions) . ' fiche(s) incluse(s) dans le présent bilan'
);
$rowsInterv = [];
foreach ($interventions as $row) {
    $rowsInterv[] = [
        'numero' => $row['numero'],
        'date'   => date('d/m/Y', strtotime($row['date_demande'])),
        'type'   => $row['type_libelle'],
        'motif'  => $row['motif_court'],
        'lieu'   => $row['bureau'] . ' (' . $row['site_libelle'] . ')',
        'agent'  => $row['agent_nom'],
        'statut' => $row['statut_label'],
        'duree'  => $row['duree_str'],
    ];
}
$pdf->drawTable([
    ['key' => 'numero', 'label' => 'N° Fiche',       'width' => 68,    'align' => 'L', 'bold' => true],
    ['key' => 'date',   'label' => 'Date',           'width' => 50,    'align' => 'C'],
    ['key' => 'type',   'label' => 'Type',           'width' => 60,    'align' => 'L'],
    ['key' => 'motif',  'label' => 'Motif / Travaux','width' => 116,   'align' => 'L'],
    ['key' => 'lieu',   'label' => 'Bureau / Site',  'width' => 80,    'align' => 'L'],
    ['key' => 'agent',  'label' => 'Agent',          'width' => 64,    'align' => 'L'],
    ['key' => 'statut', 'label' => 'Statut',         'width' => 47,    'align' => 'C'],
    ['key' => 'duree',  'label' => 'Durée',          'width' => 42.28, 'align' => 'L'],
], $rowsInterv, ['font_size' => 7.6, 'header_size' => 7.4]);

$filename = 'DCSI_Bilan_Interventions_' . date('Ymd_His') . '.pdf';
$pdf->download($filename);
