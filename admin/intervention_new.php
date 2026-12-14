<?php
/**
 * Création et affectation d'une fiche d'intervention à un agent (Administrateur).
 * Permet de transformer une demande usager en intervention affectée à un agent,
 * ou de créer directement une intervention pour un agent.
 */
require_once __DIR__ . '/../includes/init.php';
require_role('admin');

$pdo = getDB();

// Listes de choix
$sites = $pdo->query('SELECT id, libelle FROM sites WHERE actif = 1 ORDER BY libelle')->fetchAll();
$types = $pdo->query('SELECT id, libelle FROM types_intervention WHERE actif = 1 ORDER BY libelle')->fetchAll();
$agents = $pdo->query(
    "SELECT u.id, CONCAT(u.prenom, ' ', u.nom) AS nom_complet,
            (SELECT COUNT(*) FROM interventions i
             WHERE i.agent_designe_id = u.id AND i.archivee = 0 AND i.date_fin IS NULL) AS nb_en_cours
     FROM utilisateurs u
     WHERE u.actif = 1 AND u.role = 'agent'
     ORDER BY u.nom, u.prenom"
)->fetchAll();
$demandesDispos = $pdo->query(
    "SELECT d.id, d.numero, d.objet, d.bureau
     FROM demandes_intervention d
     WHERE d.statut NOT IN ('cloturee', 'rejetee')
       AND NOT EXISTS (SELECT 1 FROM interventions i WHERE i.demande_id = d.id)
     ORDER BY d.date_demande DESC"
)->fetchAll();

$demande_id = (int)($_POST['demande_id'] ?? ($_GET['demande_id'] ?? 0));
$demandeLiee = null;
if ($demande_id > 0) {
    $stmtDem = $pdo->prepare(
        "SELECT d.*, dir.libelle AS direction_libelle
         FROM demandes_intervention d
         JOIN directions dir ON dir.id = d.direction_id
         WHERE d.id = :id"
    );
    $stmtDem->execute([':id' => $demande_id]);
    $demandeLiee = $stmtDem->fetch();
}

$errors = [];
$old = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $old = $_POST;
    $demande_id            = (int)($_POST['demande_id'] ?? 0) ?: null;
    $date_demande          = trim($_POST['date_demande'] ?? '');
    $heure_demande         = trim($_POST['heure_demande'] ?? '') ?: null;
    $bureau                = trim($_POST['bureau'] ?? '');
    $site_id               = (int)($_POST['site_id'] ?? 0);
    $visa_service          = trim($_POST['visa_service'] ?? '') ?: null;
    $reception_chef_bureau = trim($_POST['reception_chef_bureau'] ?? '') ?: null;
    $date_debut            = trim($_POST['date_debut'] ?? '') ?: null;
    $heure_debut           = trim($_POST['heure_debut'] ?? '') ?: null;
    $date_fin              = trim($_POST['date_fin'] ?? '') ?: null;
    $heure_fin             = trim($_POST['heure_fin'] ?? '') ?: null;
    $type_id               = (int)($_POST['type_id'] ?? 0);
    $agent_designe_id      = (int)($_POST['agent_designe_id'] ?? 0);
    $travaux_executes      = trim($_POST['travaux_executes'] ?? '');
    $intervenants_ids      = $_POST['intervenants'] ?? [];
    $usager_nom_prenom     = trim($_POST['usager_nom_prenom'] ?? '') ?: null;
    $usager_date_heure     = trim($_POST['usager_date_heure'] ?? '') ?: null;
    $observation           = trim($_POST['observation'] ?? '') ?: null;

    // Validations
    if ($date_demande === '')     $errors[] = 'La date de la demande est obligatoire.';
    if ($bureau === '')           $errors[] = 'Le bureau est obligatoire.';
    if ($site_id < 1)             $errors[] = 'Veuillez sélectionner un site.';
    if ($type_id < 1)             $errors[] = 'Veuillez sélectionner un type d\'intervention.';
    if ($agent_designe_id < 1) {
        $errors[] = 'Veuillez désigner un agent.';
    } else {
        $stmtCheckAgent = $pdo->prepare("SELECT id FROM utilisateurs WHERE id = :id AND role = 'agent' AND actif = 1");
        $stmtCheckAgent->execute([':id' => $agent_designe_id]);
        if (!$stmtCheckAgent->fetchColumn()) {
            $errors[] = 'L\'agent sélectionné est inactif ou invalide.';
        }
    }
    if ($travaux_executes === '') $errors[] = 'La description / travaux à exécuter est obligatoire.';

    if ($date_debut && $date_fin && $date_fin < $date_debut) {
        $errors[] = 'La date de fin ne peut pas être antérieure à la date de début.';
    }

    // Vérifier qu'une fiche n'existe pas déjà pour cette demande
    if ($demande_id) {
        $stmtExists = $pdo->prepare('SELECT id FROM interventions WHERE demande_id = :did');
        $stmtExists->execute([':did' => $demande_id]);
        if ($stmtExists->fetchColumn()) {
            $errors[] = 'Une fiche d\'intervention est déjà associée à cette demande.';
        }
    }

    if (empty($errors)) {
        // Générer le numéro unique INT-AAAA-XXXXX
        $annee = date('Y');
        $stmt = $pdo->prepare(
            "SELECT MAX(CAST(SUBSTRING_INDEX(numero, '-', -1) AS UNSIGNED)) AS max_num
             FROM interventions WHERE numero LIKE :prefix"
        );
        $stmt->execute([':prefix' => "INT-$annee-%"]);
        $max = $stmt->fetchColumn();
        $numero = 'INT-' . $annee . '-' . str_pad(($max ?: 0) + 1, 5, '0', STR_PAD_LEFT);

        $stmt = $pdo->prepare(
            'INSERT INTO interventions
             (demande_id, numero, date_demande, heure_demande, bureau, site_id, visa_service,
              reception_chef_bureau, date_debut, heure_debut, date_fin, heure_fin,
              type_id, agent_designe_id, travaux_executes, usager_nom_prenom,
              usager_date_heure, observation, cree_par)
             VALUES
             (:demande_id, :numero, :date_demande, :heure_demande, :bureau, :site_id, :visa_service,
              :reception_chef, :date_debut, :heure_debut, :date_fin, :heure_fin,
              :type_id, :agent_designe_id, :travaux, :usager_nom,
              :usager_dh, :observation, :cree_par)'
        );
        $stmt->execute([
            ':demande_id'       => $demande_id,
            ':numero'           => $numero,
            ':date_demande'     => $date_demande,
            ':heure_demande'    => $heure_demande,
            ':bureau'           => $bureau,
            ':site_id'          => $site_id,
            ':visa_service'     => $visa_service,
            ':reception_chef'   => $reception_chef_bureau,
            ':date_debut'       => $date_debut,
            ':heure_debut'      => $heure_debut,
            ':date_fin'         => $date_fin,
            ':heure_fin'        => $heure_fin,
            ':type_id'          => $type_id,
            ':agent_designe_id' => $agent_designe_id,
            ':travaux'          => $travaux_executes,
            ':usager_nom'       => $usager_nom_prenom,
            ':usager_dh'        => $usager_date_heure,
            ':observation'      => $observation,
            ':cree_par'         => current_user_id(),
        ]);

        $intervention_id = (int)$pdo->lastInsertId();

        // Enregistrer les intervenants
        if (!empty($intervenants_ids)) {
            $stmtI = $pdo->prepare(
                'INSERT INTO intervention_intervenants (intervention_id, utilisateur_id) VALUES (:iid, :uid)'
            );
            foreach ($intervenants_ids as $iid) {
                $iid = (int)$iid;
                if ($iid > 0) {
                    $stmtI->execute([':iid' => $intervention_id, ':uid' => $iid]);
                }
            }
        }

        // Mettre à jour la demande liée (conservée côté admin uniquement)
        if ($demande_id) {
            $nouveauStatutDem = $date_fin ? 'resolue' : 'affectee';
            $stmtUpDem = $pdo->prepare(
                'UPDATE demandes_intervention
                 SET statut = :st,
                     agent_assigne_id = :aid,
                     date_affectation = COALESCE(date_affectation, NOW()),
                     date_resolution = CASE WHEN :is_fin1 = 1 THEN COALESCE(date_resolution, NOW()) ELSE date_resolution END,
                     commentaire_resolution = CASE WHEN :is_fin2 = 1 AND commentaire_resolution IS NULL THEN :travaux ELSE commentaire_resolution END
                 WHERE id = :id'
            );
            $stmtUpDem->execute([
                ':st'      => $nouveauStatutDem,
                ':aid'     => $agent_designe_id,
                ':is_fin1' => $date_fin ? 1 : 0,
                ':is_fin2' => $date_fin ? 1 : 0,
                ':travaux' => $travaux_executes,
                ':id'      => $demande_id,
            ]);
            log_action('affectation_demande', 'demandes_intervention', $demande_id);
        }

        // Notifier l'agent désigné de sa nouvelle intervention
        create_notification(
            $agent_designe_id,
            'nouvelle_fiche',
            $intervention_id,
            "L'intervention $numero vous a été affectée (Bureau : $bureau)."
        );

        log_action('creation_fiche', 'interventions', $intervention_id);

        flash('success', "Intervention $numero créée et affectée à l'agent.");
        header('Location: /dcsi/admin/intervention_view.php?id=' . $intervention_id);
        exit;
    }
} else {
    // Pré-remplissage à partir de la demande liée
    if ($demandeLiee) {
        $old['demande_id']        = $demandeLiee['id'];
        $old['date_demande']      = date('Y-m-d', strtotime($demandeLiee['date_demande']));
        $old['heure_demande']     = date('H:i', strtotime($demandeLiee['date_demande']));
        $old['bureau']            = $demandeLiee['bureau'];
        if ($demandeLiee['site_id']) $old['site_id'] = $demandeLiee['site_id'];
        if ($demandeLiee['type_id']) $old['type_id'] = $demandeLiee['type_id'];
        if ($demandeLiee['agent_assigne_id']) $old['agent_designe_id'] = $demandeLiee['agent_assigne_id'];
        $old['usager_nom_prenom'] = trim($demandeLiee['demandeur_prenom'] . ' ' . $demandeLiee['demandeur_nom']);
        $old['travaux_executes']  = $demandeLiee['objet'] . "\n" . $demandeLiee['description'];
        $old['observation']       = "Suite à la demande usager N° " . $demandeLiee['numero'] . " (" . $demandeLiee['direction_libelle'] . ")";
    }
}

$pageTitle = 'DCSI – Affecter une intervention';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="page-title">
    Créer et affecter une intervention
    <small>Créez une fiche d'intervention et désignez l'agent chargé de la traiter</small>
</h1>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger">
        <strong>Erreurs :</strong>
        <ul style="margin:.3rem 0 0 1.2rem">
            <?php foreach ($errors as $e): ?>
                <li><?= h($e) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <h2>Fiche d'intervention</h2>
        <?php if ($demandeLiee): ?>
            <span class="badge badge-nouvelle">
                🔗 Issue de la demande <?= h($demandeLiee['numero']) ?>
            </span>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <form method="POST" action="">
            <?= csrf_field() ?>

            <!-- Demande d'origine -->
            <div class="form-group" style="margin-bottom: 1.25rem;">
                <label for="demande_id">Demande d'intervention d'origine (facultatif)</label>
                <select id="demande_id" name="demande_id" class="form-control">
                    <option value="">-- Aucune demande liée (intervention directe) --</option>
                    <?php foreach ($demandesDispos as $dd): ?>
                        <option value="<?= $dd['id'] ?>" <?= (int)($old['demande_id'] ?? $demande_id) === (int)$dd['id'] ? 'selected' : '' ?>>
                            <?= h($dd['numero']) ?> – <?= h($dd['objet']) ?> (Bureau: <?= h($dd['bureau']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Ligne 1 : Date, Heure, Bureau, Site -->
            <div class="form-row">
                <div class="form-group">
                    <label for="date_demande">Date <span class="required">*</span></label>
                    <input type="date" id="date_demande" name="date_demande" class="form-control"
                           value="<?= h($old['date_demande'] ?? date('Y-m-d')) ?>" required>
                </div>
                <div class="form-group">
                    <label for="heure_demande">Heure</label>
                    <input type="time" id="heure_demande" name="heure_demande" class="form-control"
                           value="<?= h($old['heure_demande'] ?? date('H:i')) ?>">
                </div>
                <div class="form-group">
                    <label for="bureau">Bureau <span class="required">*</span></label>
                    <input type="text" id="bureau" name="bureau" class="form-control"
                           value="<?= h($old['bureau'] ?? '') ?>" required>
                </div>
                <div class="form-group">
                    <label for="site_id">Site <span class="required">*</span></label>
                    <select id="site_id" name="site_id" class="form-control" required>
                        <option value="">— Sélectionner —</option>
                        <?php foreach ($sites as $s): ?>
                            <option value="<?= $s['id'] ?>" <?= (($old['site_id'] ?? '') == $s['id']) ? 'selected' : '' ?>>
                                <?= h($s['libelle']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <!-- Ligne 2 : Visa, Réception Chef -->
            <div class="form-row">
                <div class="form-group">
                    <label for="visa_service">Visa du service</label>
                    <input type="text" id="visa_service" name="visa_service" class="form-control"
                           value="<?= h($old['visa_service'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label for="reception_chef_bureau">Réception Chef de Bureau</label>
                    <input type="text" id="reception_chef_bureau" name="reception_chef_bureau" class="form-control"
                           value="<?= h($old['reception_chef_bureau'] ?? '') ?>">
                </div>
            </div>

            <!-- Ligne 3 : Dates et heures de début/fin -->
            <div class="form-row">
                <div class="form-group">
                    <label for="date_debut">Date de début</label>
                    <input type="date" id="date_debut" name="date_debut" class="form-control"
                           value="<?= h($old['date_debut'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label for="heure_debut">Heure de début</label>
                    <input type="time" id="heure_debut" name="heure_debut" class="form-control"
                           value="<?= h($old['heure_debut'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label for="date_fin">Date de fin</label>
                    <input type="date" id="date_fin" name="date_fin" class="form-control"
                           value="<?= h($old['date_fin'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label for="heure_fin">Heure de fin</label>
                    <input type="time" id="heure_fin" name="heure_fin" class="form-control"
                           value="<?= h($old['heure_fin'] ?? '') ?>">
                </div>
            </div>

            <!-- Ligne 4 : Type, Agent désigné -->
            <div class="form-row">
                <div class="form-group">
                    <label for="type_id">Type d'intervention <span class="required">*</span></label>
                    <select id="type_id" name="type_id" class="form-control" required>
                        <option value="">— Sélectionner —</option>
                        <?php foreach ($types as $t): ?>
                            <option value="<?= $t['id'] ?>" <?= (($old['type_id'] ?? '') == $t['id']) ? 'selected' : '' ?>>
                                <?= h($t['libelle']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="agent_designe_id">Agent désigné <span class="required">*</span></label>
                    <select id="agent_designe_id" name="agent_designe_id" class="form-control" required>
                        <option value="">— Sélectionner —</option>
                        <?php foreach ($agents as $a): ?>
                            <option value="<?= $a['id'] ?>" <?= (($old['agent_designe_id'] ?? '') == $a['id']) ? 'selected' : '' ?>>
                                <?= h($a['nom_complet']) ?> (<?= (int)$a['nb_en_cours'] ?> en cours)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <!-- Travaux à exécuter / exécutés -->
            <div class="form-group">
                <label for="travaux_executes">Description du besoin / Travaux à exécuter <span class="required">*</span></label>
                <textarea id="travaux_executes" name="travaux_executes" class="form-control" rows="4" required><?= h($old['travaux_executes'] ?? '') ?></textarea>
            </div>

            <!-- Intervenants (choix multiples) -->
            <div class="form-group">
                <label>Nom & Prénom de ou des intervenant(s)</label>
                <div class="checkbox-group">
                    <?php foreach ($agents as $a): ?>
                        <label class="form-check">
                            <input type="checkbox" name="intervenants[]" value="<?= $a['id'] ?>"
                                <?= in_array($a['id'], $old['intervenants'] ?? []) ? 'checked' : '' ?>>
                            <?= h($a['nom_complet']) ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Usager -->
            <div class="form-row">
                <div class="form-group">
                    <label for="usager_nom_prenom">Nom & Prénom de l'usager</label>
                    <input type="text" id="usager_nom_prenom" name="usager_nom_prenom" class="form-control"
                           value="<?= h($old['usager_nom_prenom'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label for="usager_date_heure">Date & heure (usager)</label>
                    <input type="datetime-local" id="usager_date_heure" name="usager_date_heure" class="form-control"
                           value="<?= h($old['usager_date_heure'] ?? '') ?>">
                </div>
            </div>

            <!-- Observation -->
            <div class="form-group">
                <label for="observation">Observation</label>
                <textarea id="observation" name="observation" class="form-control" rows="3"><?= h($old['observation'] ?? '') ?></textarea>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-success">Créer et affecter l'intervention</button>
                <a href="<?= $demande_id ? '/dcsi/admin/demande_view.php?id=' . (int)$demande_id : '/dcsi/admin/interventions.php' ?>" class="btn btn-outline">Annuler</a>
            </div>
        </form>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
