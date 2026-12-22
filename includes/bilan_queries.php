<?php
/**
 * Fonctions partagées pour le Bilan complet des interventions
 * et le Répertoire des pannes (utilisées par admin/bilan.php et admin/bilan_pdf.php).
 */

/**
 * Normalise et valide les filtres provenant de $_GET.
 */
function bilan_parse_filters(array $source): array
{
    $periode = trim((string)($source['periode'] ?? 'tout'));
    $periodesValides = ['tout', 'mois_courant', 'mois_precedent', 'trimestre', 'annee_courante', 'personnalise'];
    if (!in_array($periode, $periodesValides, true)) {
        $periode = 'tout';
    }

    $rawDebut = trim((string)($source['date_debut'] ?? ''));
    $rawFin   = trim((string)($source['date_fin'] ?? ''));

    $dateDebut = bilan_validate_date($rawDebut);
    $dateFin   = bilan_validate_date($rawFin);

    $today = new DateTimeImmutable('today');

    if ($periode === 'mois_courant') {
        $dateDebut = $today->modify('first day of this month')->format('Y-m-d');
        $dateFin   = $today->format('Y-m-d');
    } elseif ($periode === 'mois_precedent') {
        $prev      = $today->modify('first day of last month');
        $dateDebut = $prev->format('Y-m-d');
        $dateFin   = $prev->modify('last day of this month')->format('Y-m-d');
    } elseif ($periode === 'trimestre') {
        $month     = (int)$today->format('n');
        $qStartM   = (int)(floor(($month - 1) / 3) * 3 + 1);
        $dateDebut = $today->setDate((int)$today->format('Y'), $qStartM, 1)->format('Y-m-d');
        $dateFin   = $today->format('Y-m-d');
    } elseif ($periode === 'annee_courante') {
        $dateDebut = $today->format('Y') . '-01-01';
        $dateFin   = $today->format('Y-m-d');
    } elseif ($periode === 'tout') {
        if ($dateDebut !== '' || $dateFin !== '') {
            $periode = 'personnalise';
        }
    }

    // Réordonner si date_debut > date_fin
    if ($dateDebut !== '' && $dateFin !== '' && $dateDebut > $dateFin) {
        $tmp       = $dateDebut;
        $dateDebut = $dateFin;
        $dateFin   = $tmp;
    }

    $statut = trim((string)($source['statut'] ?? ''));
    if (!in_array($statut, ['', 'en_cours', 'terminee'], true)) {
        $statut = '';
    }

    return [
        'periode'           => $periode,
        'date_debut'        => $dateDebut,
        'date_fin'          => $dateFin,
        'site_id'           => max(0, (int)($source['site_id'] ?? 0)),
        'type_id'           => max(0, (int)($source['type_id'] ?? 0)),
        'agent_id'          => max(0, (int)($source['agent_id'] ?? 0)),
        'statut'            => $statut,
        'inclure_archivees' => !empty($source['inclure_archivees']) ? 1 : 0,
    ];
}

/**
 * Valide une date au format YYYY-MM-DD, sinon retourne ''.
 */
function bilan_validate_date(string $date): string
{
    if ($date === '') {
        return '';
    }
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', $date);
    if ($dt && $dt->format('Y-m-d') === $date) {
        return $date;
    }
    return '';
}

/**
 * Construit la clause WHERE et les paramètres PDO (paramètres uniques).
 */
function bilan_build_where(array $filters, string $alias = 'i'): array
{
    $clauses = [];
    $params  = [];

    if (empty($filters['inclure_archivees'])) {
        $clauses[] = "$alias.archivee = 0";
    }
    if ($filters['date_debut'] !== '') {
        $clauses[] = "$alias.date_demande >= :date_debut";
        $params[':date_debut'] = $filters['date_debut'];
    }
    if ($filters['date_fin'] !== '') {
        $clauses[] = "$alias.date_demande <= :date_fin";
        $params[':date_fin'] = $filters['date_fin'];
    }
    if ($filters['site_id'] > 0) {
        $clauses[] = "$alias.site_id = :site_id";
        $params[':site_id'] = $filters['site_id'];
    }
    if ($filters['type_id'] > 0) {
        $clauses[] = "$alias.type_id = :type_id";
        $params[':type_id'] = $filters['type_id'];
    }
    if ($filters['agent_id'] > 0) {
        $clauses[] = "$alias.agent_designe_id = :agent_id";
        $params[':agent_id'] = $filters['agent_id'];
    }
    if ($filters['statut'] === 'en_cours') {
        $clauses[] = "$alias.date_fin IS NULL";
    } elseif ($filters['statut'] === 'terminee') {
        $clauses[] = "$alias.date_fin IS NOT NULL";
    }

    $where = $clauses ? implode(' AND ', $clauses) : '1=1';
    return [$where, $params];
}

/**
 * Calcule la durée d'une intervention en minutes (ou null si indisponible/invalide).
 */
function bilan_compute_duration_minutes(array $row): ?int
{
    if (empty($row['date_debut']) || empty($row['date_fin'])) {
        return null;
    }

    try {
        $debutStr = $row['date_debut'] . ' ' . (!empty($row['heure_debut']) ? $row['heure_debut'] : '00:00:00');
        $finStr   = $row['date_fin'] . ' ' . (!empty($row['heure_fin']) ? $row['heure_fin'] : '00:00:00');
        $d = new DateTimeImmutable($debutStr);
        $f = new DateTimeImmutable($finStr);
    } catch (Exception $e) {
        return null;
    }

    if ($f < $d) {
        return null;
    }

    $seconds = $f->getTimestamp() - $d->getTimestamp();
    return (int)round($seconds / 60);
}

/**
 * Formate une durée en minutes en texte lisible.
 */
function bilan_format_duree_minutes(?float $minutes): string
{
    if ($minutes === null) {
        return '—';
    }
    $totalMin = (int)round($minutes);
    if ($totalMin < 0) {
        return '—';
    }
    $jours  = intdiv($totalMin, 1440);
    $reste  = $totalMin % 1440;
    $heures = intdiv($reste, 60);
    $mins   = $reste % 60;

    if ($jours > 0) {
        return $jours . 'j ' . $heures . 'h ' . $mins . 'min';
    }
    if ($heures > 0) {
        return $heures . 'h ' . str_pad((string)$mins, 2, '0', STR_PAD_LEFT) . 'min';
    }
    return $mins . ' min';
}

/**
 * Extrait un intitulé court de panne à partir de la demande liée ou des travaux exécutés.
 */
function bilan_extract_motif(array $row): string
{
    $candidat = '';
    if (!empty($row['demande_objet'])) {
        $candidat = trim((string)$row['demande_objet']);
    }
    if ($candidat === '' && !empty($row['travaux_executes'])) {
        $lines = preg_split('/\r\n|\r|\n/', trim((string)$row['travaux_executes']));
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line !== '') {
                $candidat = $line;
                break;
            }
        }
    }
    if ($candidat === '') {
        $candidat = (string)($row['type_libelle'] ?? 'Non précisé');
    }

    $candidat = preg_replace('/\s+/u', ' ', $candidat);
    if (function_exists('mb_strlen') && mb_strlen($candidat, 'UTF-8') > 90) {
        $candidat = rtrim(mb_substr($candidat, 0, 87, 'UTF-8')) . '...';
    } elseif (!function_exists('mb_strlen') && strlen($candidat) > 90) {
        $candidat = rtrim(substr($candidat, 0, 87)) . '...';
    }

    return $candidat;
}

/**
 * Normalise une chaîne pour le regroupement insensible à la casse/espaces.
 */
function bilan_normalize_key(string $text): string
{
    $text = trim(preg_replace('/\s+/u', ' ', $text));
    if (function_exists('mb_strtolower')) {
        return mb_strtolower($text, 'UTF-8');
    }
    return strtolower($text);
}

/**
 * Retourne le libellé de mois en français pour YYYY-MM.
 */
function bilan_format_month_fr(string $ym): string
{
    static $moisFr = [
        '01' => 'Janvier', '02' => 'Février', '03' => 'Mars', '04' => 'Avril',
        '05' => 'Mai', '06' => 'Juin', '07' => 'Juillet', '08' => 'Août',
        '09' => 'Septembre', '10' => 'Octobre', '11' => 'Novembre', '12' => 'Décembre',
    ];
    $parts = explode('-', $ym);
    if (count($parts) === 2 && isset($moisFr[$parts[1]])) {
        return $moisFr[$parts[1]] . ' ' . $parts[0];
    }
    return $ym;
}

/**
 * Charge l'ensemble des données du bilan complet et du répertoire des pannes.
 */
function bilan_fetch_data(PDO $pdo, array $filters): array
{
    // Listes de référence pour filtres et affichage complet des catégories
    $sites  = $pdo->query('SELECT id, libelle, actif FROM sites ORDER BY libelle')->fetchAll();
    $types  = $pdo->query('SELECT id, libelle, actif FROM types_intervention ORDER BY libelle')->fetchAll();
    $agents = $pdo->query(
        "SELECT id, CONCAT(prenom, ' ', nom) AS nom_complet, actif
         FROM utilisateurs
         WHERE role = 'agent'
         ORDER BY nom, prenom"
    )->fetchAll();

    $sitesById = [];
    foreach ($sites as $s) {
        $sitesById[(int)$s['id']] = $s['libelle'];
    }
    $typesById = [];
    foreach ($types as $t) {
        $typesById[(int)$t['id']] = $t;
    }
    $agentsById = [];
    foreach ($agents as $a) {
        $agentsById[(int)$a['id']] = $a['nom_complet'];
    }

    // Requête principale des interventions filtrées
    [$where, $params] = bilan_build_where($filters, 'i');
    $sql = "SELECT i.id, i.demande_id, i.numero, i.date_demande, i.heure_demande,
                   i.bureau, i.site_id, i.date_debut, i.heure_debut, i.date_fin, i.heure_fin,
                   i.type_id, i.agent_designe_id, i.travaux_executes, i.usager_nom_prenom,
                   i.observation, i.archivee, i.date_creation,
                   s.libelle AS site_libelle,
                   t.libelle AS type_libelle,
                   CONCAT(a.prenom, ' ', a.nom) AS agent_nom,
                   d.numero AS demande_numero,
                   d.objet AS demande_objet,
                   d.priorite AS demande_priorite,
                   dir.libelle AS direction_libelle
            FROM interventions i
            LEFT JOIN sites s ON s.id = i.site_id
            JOIN types_intervention t ON t.id = i.type_id
            JOIN utilisateurs a ON a.id = i.agent_designe_id
            LEFT JOIN demandes_intervention d ON d.id = i.demande_id
            LEFT JOIN directions dir ON dir.id = d.direction_id
            WHERE $where
            ORDER BY i.date_demande DESC, i.id DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    // Charger les co-intervenants en une requête si des interventions existent
    $coIntervenants = [];
    if (!empty($rows)) {
        $ids = array_column($rows, 'id');
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmtIi = $pdo->prepare(
            "SELECT ii.intervention_id, CONCAT(u.prenom, ' ', u.nom) AS nom_complet
             FROM intervention_intervenants ii
             JOIN utilisateurs u ON u.id = ii.utilisateur_id
             WHERE ii.intervention_id IN ($placeholders)
             ORDER BY u.nom, u.prenom"
        );
        $stmtIi->execute($ids);
        foreach ($stmtIi->fetchAll() as $iiRow) {
            $coIntervenants[(int)$iiRow['intervention_id']][] = $iiRow['nom_complet'];
        }
    }

    // Initialisation des compteurs d'agrégation
    $total        = count($rows);
    $terminees    = 0;
    $enCours      = 0;
    $archivees    = 0;
    $liesDemande  = 0;
    $dureesAll    = [];

    // Initialiser tous les types actifs (ou celui filtré) pour voir aussi les pannes à 0 occurrence
    $typeAgg = [];
    foreach ($types as $t) {
        $tid = (int)$t['id'];
        if ($filters['type_id'] > 0 && $tid !== $filters['type_id']) {
            continue;
        }
        if ((int)$t['actif'] !== 1 && $filters['type_id'] !== $tid) {
            // Un type inactif n'est conservé que s'il a des interventions ou est sélectionné
            continue;
        }
        $typeAgg[$tid] = [
            'type_id'    => $tid,
            'libelle'    => $t['libelle'],
            'actif'      => (int)$t['actif'],
            'total'      => 0,
            'terminees'  => 0,
            'en_cours'   => 0,
            'durees'     => [],
        ];
    }

    $motifsAgg = [];
    $sitesAgg  = [];
    $bureauxAgg = [];
    $agentsAgg = [];
    $moisAgg   = [];

    $interventions = [];

    foreach ($rows as $row) {
        $isTerminee = !empty($row['date_fin']);
        $isArchivee = !empty($row['archivee']);
        $dureeMin   = bilan_compute_duration_minutes($row);
        $motif      = bilan_extract_motif($row);
        $motifKey   = bilan_normalize_key($motif);
        $tid        = (int)$row['type_id'];
        $sid        = (int)$row['site_id'];
        $aid        = (int)$row['agent_designe_id'];
        $ym         = substr((string)$row['date_demande'], 0, 7);

        if ($isTerminee) {
            $terminees++;
        } else {
            $enCours++;
        }
        if ($isArchivee) {
            $archivees++;
        }
        if (!empty($row['demande_id'])) {
            $liesDemande++;
        }
        if ($dureeMin !== null) {
            $dureesAll[] = $dureeMin;
        }

        // 1. Agrégation par type de panne
        if (!isset($typeAgg[$tid])) {
            $typeAgg[$tid] = [
                'type_id'   => $tid,
                'libelle'   => $row['type_libelle'],
                'actif'     => 1,
                'total'     => 0,
                'terminees' => 0,
                'en_cours'  => 0,
                'durees'    => [],
            ];
        }
        $typeAgg[$tid]['total']++;
        if ($isTerminee) {
            $typeAgg[$tid]['terminees']++;
        } else {
            $typeAgg[$tid]['en_cours']++;
        }
        if ($dureeMin !== null) {
            $typeAgg[$tid]['durees'][] = $dureeMin;
        }

        // 2. Agrégation par motif de panne précis
        if (!isset($motifsAgg[$motifKey])) {
            $motifsAgg[$motifKey] = [
                'motif'         => $motif,
                'types_counts'  => [],
                'bureaux'       => [],
                'total'         => 0,
                'terminees'     => 0,
                'en_cours'      => 0,
                'derniere_date' => $row['date_demande'],
            ];
        }
        $motifsAgg[$motifKey]['total']++;
        if ($isTerminee) {
            $motifsAgg[$motifKey]['terminees']++;
        } else {
            $motifsAgg[$motifKey]['en_cours']++;
        }
        $tLib = $row['type_libelle'];
        $motifsAgg[$motifKey]['types_counts'][$tLib] = ($motifsAgg[$motifKey]['types_counts'][$tLib] ?? 0) + 1;
        $bLabel = trim((string)$row['bureau']);
        if ($bLabel !== '') {
            $motifsAgg[$motifKey]['bureaux'][$bLabel] = ($motifsAgg[$motifKey]['bureaux'][$bLabel] ?? 0) + 1;
        }
        if ($row['date_demande'] > $motifsAgg[$motifKey]['derniere_date']) {
            $motifsAgg[$motifKey]['derniere_date'] = $row['date_demande'];
        }

        // 3. Agrégation par site
        if (!isset($sitesAgg[$sid])) {
            $sitesAgg[$sid] = [
                'site_id'   => $sid,
                'libelle'   => $row['site_libelle'],
                'total'     => 0,
                'terminees' => 0,
                'en_cours'  => 0,
                'durees'    => [],
            ];
        }
        $sitesAgg[$sid]['total']++;
        $isTerminee ? $sitesAgg[$sid]['terminees']++ : $sitesAgg[$sid]['en_cours']++;
        if ($dureeMin !== null) {
            $sitesAgg[$sid]['durees'][] = $dureeMin;
        }

        // 4. Agrégation par bureau
        $bureauKey = bilan_normalize_key($bLabel . '|' . $row['site_libelle']);
        if (!isset($bureauxAgg[$bureauKey])) {
            $bureauxAgg[$bureauKey] = [
                'bureau'       => $bLabel ?: 'Non précisé',
                'site_libelle' => $row['site_libelle'],
                'total'        => 0,
                'terminees'    => 0,
                'en_cours'     => 0,
            ];
        }
        $bureauxAgg[$bureauKey]['total']++;
        $isTerminee ? $bureauxAgg[$bureauKey]['terminees']++ : $bureauxAgg[$bureauKey]['en_cours']++;

        // 5. Agrégation par agent
        if (!isset($agentsAgg[$aid])) {
            $agentsAgg[$aid] = [
                'agent_id'  => $aid,
                'nom'       => $row['agent_nom'],
                'total'     => 0,
                'terminees' => 0,
                'en_cours'  => 0,
                'durees'    => [],
            ];
        }
        $agentsAgg[$aid]['total']++;
        $isTerminee ? $agentsAgg[$aid]['terminees']++ : $agentsAgg[$aid]['en_cours']++;
        if ($dureeMin !== null) {
            $agentsAgg[$aid]['durees'][] = $dureeMin;
        }

        // 6. Évolution mensuelle
        if ($ym !== '') {
            if (!isset($moisAgg[$ym])) {
                $moisAgg[$ym] = [
                    'mois'         => $ym,
                    'mois_libelle' => bilan_format_month_fr($ym),
                    'total'        => 0,
                    'terminees'    => 0,
                    'en_cours'     => 0,
                ];
            }
            $moisAgg[$ym]['total']++;
            $isTerminee ? $moisAgg[$ym]['terminees']++ : $moisAgg[$ym]['en_cours']++;
        }

        $coList = $coIntervenants[(int)$row['id']] ?? [];
        $row['duree_min']        = $dureeMin;
        $row['duree_str']        = bilan_format_duree_minutes($dureeMin !== null ? (float)$dureeMin : null);
        $row['motif_court']      = $motif;
        $row['statut_label']     = $isArchivee ? 'Archivée' : ($isTerminee ? 'Terminée' : 'En cours');
        $row['intervenants_str'] = $coList ? implode(', ', $coList) : '—';
        $interventions[]         = $row;
    }

    // Finaliser Pannes par Type (du plus fréquent au moins fréquent)
    $pannesParType = array_values($typeAgg);
    usort($pannesParType, static function (array $a, array $b): int {
        if ($a['total'] !== $b['total']) {
            return $b['total'] <=> $a['total'];
        }
        if ($a['terminees'] !== $b['terminees']) {
            return $b['terminees'] <=> $a['terminees'];
        }
        return strcasecmp($a['libelle'], $b['libelle']);
    });

    $maxTypeCount = !empty($pannesParType) ? max(1, (int)$pannesParType[0]['total']) : 1;
    $nbTypesAvecOccurrences = 0;
    foreach ($pannesParType as $idx => &$pt) {
        $pt['rang'] = $idx + 1;
        $pt['pourcentage'] = $total > 0 ? round(($pt['total'] / $total) * 100, 1) : 0.0;
        $pt['ratio_max'] = $pt['total'] > 0 ? round(($pt['total'] / $maxTypeCount) * 100, 1) : 0.0;
        $avgMin = !empty($pt['durees']) ? (array_sum($pt['durees']) / count($pt['durees'])) : null;
        $pt['duree_moyenne_min'] = $avgMin;
        $pt['duree_moyenne_str'] = bilan_format_duree_minutes($avgMin);

        if ($pt['total'] === 0) {
            $pt['niveau_frequence'] = 'Aucune';
        } elseif ($pt['pourcentage'] >= 30) {
            $pt['niveau_frequence'] = 'Très fréquente';
        } elseif ($pt['pourcentage'] >= 15) {
            $pt['niveau_frequence'] = 'Fréquente';
        } elseif ($pt['pourcentage'] >= 5) {
            $pt['niveau_frequence'] = 'Modérée';
        } else {
            $pt['niveau_frequence'] = 'Rare';
        }
        if ($pt['total'] > 0) {
            $nbTypesAvecOccurrences++;
        }
        unset($pt['durees']);
    }
    unset($pt);

    // Finaliser Répertoire des motifs de pannes (du plus fréquent au moins fréquent)
    $pannesMotifs = array_values($motifsAgg);
    usort($pannesMotifs, static function (array $a, array $b): int {
        if ($a['total'] !== $b['total']) {
            return $b['total'] <=> $a['total'];
        }
        if ($a['derniere_date'] !== $b['derniere_date']) {
            return strcmp($b['derniere_date'], $a['derniere_date']);
        }
        return strcasecmp($a['motif'], $b['motif']);
    });
    foreach ($pannesMotifs as $idx => &$pm) {
        $pm['rang'] = $idx + 1;
        $pm['pourcentage'] = $total > 0 ? round(($pm['total'] / $total) * 100, 1) : 0.0;
        arsort($pm['types_counts']);
        $pm['type_principal'] = (string)array_key_first($pm['types_counts']);
        arsort($pm['bureaux']);
        $topBureaux = array_slice(array_keys($pm['bureaux']), 0, 3);
        $pm['bureaux_str'] = $topBureaux ? implode(', ', $topBureaux) : '—';
        unset($pm['types_counts'], $pm['bureaux']);
    }
    unset($pm);

    // Finaliser Sites
    $parSite = array_values($sitesAgg);
    usort($parSite, static function (array $a, array $b): int {
        return ($b['total'] <=> $a['total']) ?: strcasecmp($a['libelle'], $b['libelle']);
    });
    foreach ($parSite as &$ps) {
        $ps['pourcentage'] = $total > 0 ? round(($ps['total'] / $total) * 100, 1) : 0.0;
        $avg = !empty($ps['durees']) ? (array_sum($ps['durees']) / count($ps['durees'])) : null;
        $ps['duree_moyenne_str'] = bilan_format_duree_minutes($avg);
        unset($ps['durees']);
    }
    unset($ps);

    // Finaliser Bureaux
    $parBureau = array_values($bureauxAgg);
    usort($parBureau, static function (array $a, array $b): int {
        return ($b['total'] <=> $a['total']) ?: strcasecmp($a['bureau'], $b['bureau']);
    });
    foreach ($parBureau as &$pb) {
        $pb['pourcentage'] = $total > 0 ? round(($pb['total'] / $total) * 100, 1) : 0.0;
    }
    unset($pb);

    // Finaliser Agents
    $parAgent = array_values($agentsAgg);
    usort($parAgent, static function (array $a, array $b): int {
        return ($b['total'] <=> $a['total']) ?: strcasecmp($a['nom'], $b['nom']);
    });
    foreach ($parAgent as &$pa) {
        $pa['pourcentage']     = $total > 0 ? round(($pa['total'] / $total) * 100, 1) : 0.0;
        $pa['taux_resolution'] = $pa['total'] > 0 ? round(($pa['terminees'] / $pa['total']) * 100, 1) : 0.0;
        $avg = !empty($pa['durees']) ? (array_sum($pa['durees']) / count($pa['durees'])) : null;
        $pa['duree_moyenne_str'] = bilan_format_duree_minutes($avg);
        unset($pa['durees']);
    }
    unset($pa);

    // Finaliser Évolution mensuelle (tri chronologique)
    ksort($moisAgg);
    $parMois = array_values($moisAgg);

    // KPIs globaux
    $dureeMoy = !empty($dureesAll) ? (array_sum($dureesAll) / count($dureesAll)) : null;
    $dureeMin = !empty($dureesAll) ? (float)min($dureesAll) : null;
    $dureeMax = !empty($dureesAll) ? (float)max($dureesAll) : null;

    $pannePlus = null;
    $panneMoins = null;
    if (!empty($pannesParType) && $total > 0) {
        $pannePlus = $pannesParType[0];
        $avecOcc = array_values(array_filter($pannesParType, static fn($p) => $p['total'] > 0));
        if (count($avecOcc) >= 2) {
            $panneMoins = $avecOcc[count($avecOcc) - 1];
        } else {
            $panneMoins = $pannesParType[count($pannesParType) - 1];
        }
    }

    // Libellés des filtres actifs pour l'en-tête du bilan et du PDF
    $resumeFiltres = [];
    if ($filters['date_debut'] !== '' && $filters['date_fin'] !== '') {
        $resumeFiltres[] = 'Période : du ' . date('d/m/Y', strtotime($filters['date_debut']))
                         . ' au ' . date('d/m/Y', strtotime($filters['date_fin']));
    } elseif ($filters['date_debut'] !== '') {
        $resumeFiltres[] = 'Période : à partir du ' . date('d/m/Y', strtotime($filters['date_debut']));
    } elseif ($filters['date_fin'] !== '') {
        $resumeFiltres[] = 'Période : jusqu\'au ' . date('d/m/Y', strtotime($filters['date_fin']));
    } else {
        $resumeFiltres[] = 'Période : Tout l\'historique';
    }
    $resumeFiltres[] = 'Site : ' . ($filters['site_id'] > 0 ? ($sitesById[$filters['site_id']] ?? 'Inconnu') : 'Tous les sites');
    $resumeFiltres[] = 'Type : ' . ($filters['type_id'] > 0 ? ($typesById[$filters['type_id']]['libelle'] ?? 'Inconnu') : 'Tous les types');
    $resumeFiltres[] = 'Agent : ' . ($filters['agent_id'] > 0 ? ($agentsById[$filters['agent_id']] ?? 'Inconnu') : 'Tous les agents');
    $statutLabels = ['' => 'Tous les statuts', 'en_cours' => 'En cours uniquement', 'terminee' => 'Terminées uniquement'];
    $resumeFiltres[] = 'Statut : ' . ($statutLabels[$filters['statut']] ?? 'Tous');
    if (!empty($filters['inclure_archivees'])) {
        $resumeFiltres[] = 'Fiches archivées incluses';
    }

    return [
        'filters'         => $filters,
        'resume_filtres'  => $resumeFiltres,
        'kpis'            => [
            'total'                  => $total,
            'terminees'              => $terminees,
            'en_cours'               => $enCours,
            'archivees'              => $archivees,
            'taux_resolution'        => $total > 0 ? round(($terminees / $total) * 100, 1) : 0.0,
            'lies_demande'           => $liesDemande,
            'internes'               => $total - $liesDemande,
            'duree_moyenne_min'      => $dureeMoy,
            'duree_moyenne_str'      => bilan_format_duree_minutes($dureeMoy),
            'duree_min_str'          => bilan_format_duree_minutes($dureeMin),
            'duree_max_str'          => bilan_format_duree_minutes($dureeMax),
            'nb_avec_duree'          => count($dureesAll),
            'nb_types_occurrences'   => $nbTypesAvecOccurrences,
            'panne_plus_frequente'   => $pannePlus,
            'panne_moins_frequente'  => $panneMoins,
        ],
        'pannes_par_type' => $pannesParType,
        'pannes_motifs'   => $pannesMotifs,
        'par_site'        => $parSite,
        'par_bureau'      => $parBureau,
        'par_agent'       => $parAgent,
        'par_mois'        => $parMois,
        'interventions'   => $interventions,
        'lists'           => [
            'sites'  => $sites,
            'types'  => $types,
            'agents' => $agents,
        ],
    ];
}
