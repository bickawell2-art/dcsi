<?php
/**
 * Modification d'une fiche d'intervention (agent).
 * L'agent ne peut modifier que ses propres fiches non archivées.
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

// Vérifier que la fiche appartient à l'agent ou lui est affectée
$stmt = $pdo->prepare('SELECT * FROM interventions WHERE id = :id AND (agent_designe_id = :uid1 OR cree_par = :uid2) AND archivee = 0');
$stmt->execute([':id' => $id, ':uid1' => current_user_id(), ':uid2' => current_user_id()]);
$fiche = $stmt->fetch();

if (!$fiche) {
    flash('danger', 'Fiche introuvable ou accès non autorisé.');
    header('Location: /dcsi/agent/index.php');
    exit;
}

// Charger les listes
$sites = $pdo->query('SELECT id, libelle FROM sites WHERE actif = 1 ORDER BY libelle')->fetchAll();
$types = $pdo->query('SELECT id, libelle FROM types_intervention WHERE actif = 1 ORDER BY libelle')->fetchAll();
$agents = $pdo->query("SELECT id, CONCAT(prenom, ' ', nom) AS nom_complet FROM utilisateurs WHERE actif = 1 AND role = 'agent' ORDER BY nom")->fetchAll();

// Intervenants actuels
$stmtI = $pdo->prepare('SELECT utilisateur_id FROM intervention_intervenants WHERE intervention_id = :iid');
$stmtI->execute([':iid' => $id]);
$intervenants_actuels = $stmtI->fetchAll(PDO::FETCH_COLUMN);

$errors = [];
$old = $fiche; // pré-remplir avec les données existantes

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $old = $_POST;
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
    $terminee_cochee       = isset($_POST['intervention_terminee']);
    if ($terminee_cochee && $date_fin === null) {
        $date_fin = date('Y-m-d');
        if ($heure_fin === null) {
            $heure_fin = date('H:i');
        }
    }
    $type_id               = (int)($_POST['type_id'] ?? 0);
    $agent_designe_id      = (int)($_POST['agent_designe_id'] ?? 0);
    $travaux_executes      = trim($_POST['travaux_executes'] ?? '');
    $intervenants_ids      = $_POST['intervenants'] ?? [];
    $usager_nom_prenom     = trim($_POST['usager_nom_prenom'] ?? '') ?: null;
    $usager_date_heure     = trim($_POST['usager_date_heure'] ?? '') ?: null;
    $observation           = trim($_POST['observation'] ?? '') ?: null;

    if ($date_demande === '') $errors[] = 'La date de la demande est obligatoire.';
    if ($bureau === '')       $errors[] = 'Le bureau est obligatoire.';
    if ($site_id < 1)        $errors[] = 'Veuillez sélectionner un site.';
    if ($type_id < 1)        $errors[] = 'Veuillez sélectionner un type d\'intervention.';
    if ($agent_designe_id < 1) $errors[] = 'Veuillez désigner un agent.';
    if ($travaux_executes === '') $errors[] = 'Les travaux exécutés sont obligatoires.';
    if ($date_debut && $date_fin && $date_fin < $date_debut) {
        $errors[] = 'La date de fin ne peut pas être antérieure à la date de début.';
    }

    if (empty($errors)) {
        $stmt = $pdo->prepare(
            'UPDATE interventions SET
                date_demande = :date_demande, heure_demande = :heure_demande,
                bureau = :bureau, site_id = :site_id, visa_service = :visa_service,
                reception_chef_bureau = :reception_chef, date_debut = :date_debut,
                heure_debut = :heure_debut, date_fin = :date_fin, heure_fin = :heure_fin,
                type_id = :type_id, agent_designe_id = :agent_designe_id,
                travaux_executes = :travaux, usager_nom_prenom = :usager_nom,
                usager_date_heure = :usager_dh, observation = :observation
             WHERE id = :id AND (agent_designe_id = :uid1 OR cree_par = :uid2)'
        );
        $stmt->execute([
            ':date_demande'  => $date_demande,
            ':heure_demande' => $heure_demande,
            ':bureau'        => $bureau,
            ':site_id'       => $site_id,
            ':visa_service'  => $visa_service,
            ':reception_chef'=> $reception_chef_bureau,
            ':date_debut'    => $date_debut,
            ':heure_debut'   => $heure_debut,
            ':date_fin'      => $date_fin,
            ':heure_fin'     => $heure_fin,
            ':type_id'       => $type_id,
            ':agent_designe_id' => $agent_designe_id,
            ':travaux'       => $travaux_executes,
            ':usager_nom'    => $usager_nom_prenom,
            ':usager_dh'     => $usager_date_heure,
            ':observation'   => $observation,
            ':id'            => $id,
            ':uid1'          => current_user_id(),
            ':uid2'          => current_user_id(),
        ]);

        // Mettre à jour les intervenants
        $pdo->prepare('DELETE FROM intervention_intervenants WHERE intervention_id = :iid')
            ->execute([':iid' => $id]);

        if (!empty($intervenants_ids)) {
            $stmtI = $pdo->prepare(
                'INSERT INTO intervention_intervenants (intervention_id, utilisateur_id) VALUES (:iid, :uid)'
            );
            foreach ($intervenants_ids as $iid) {
                $iid = (int)$iid;
                if ($iid > 0) {
                    $stmtI->execute([':iid' => $id, ':uid' => $iid]);
                }
            }
        }

        log_action('modification_fiche', 'interventions', $id);

        // Notifier les administrateurs dès que l'intervention est terminée
        if (empty($fiche['date_fin']) && !empty($date_fin)) {
            $agentNom = trim(($_SESSION['user_prenom'] ?? '') . ' ' . ($_SESSION['user_nom'] ?? '')) ?: 'Un agent';
            notify_admins(
                'nouvelle_fiche',
                $id,
                "L'intervention {$fiche['numero']} a été terminée par {$agentNom} (Bureau : $bureau)."
            );
        }

        // Synchroniser le statut de la demande liée si applicable
        if (!empty($fiche['demande_id'])) {
            $demId = (int)$fiche['demande_id'];
            if ($date_fin) {
                $stmtUpDem = $pdo->prepare(
                    "UPDATE demandes_intervention
                     SET statut = 'resolue',
                         date_resolution = COALESCE(date_resolution, NOW()),
                         commentaire_resolution = COALESCE(commentaire_resolution, :travaux)
                     WHERE id = :did AND statut IN ('affectee', 'en_cours', 'en_attente')"
                );
                $stmtUpDem->execute([':travaux' => $travaux_executes, ':did' => $demId]);
            } elseif ($date_debut) {
                $stmtUpDem = $pdo->prepare(
                    "UPDATE demandes_intervention
                     SET statut = 'en_cours'
                     WHERE id = :did AND statut = 'affectee'"
                );
                $stmtUpDem->execute([':did' => $demId]);
            }
        }

        flash('success', 'Fiche mise à jour avec succès.');
        header('Location: /dcsi/agent/intervention_view.php?id=' . $id);
        exit;
    }
}

$pageTitle = 'DCSI – Modifier la fiche ' . $fiche['numero'];
require __DIR__ . '/../includes/header.php';
?>

<h1 class="page-title">
    Modifier la fiche <?= h($fiche['numero']) ?>
    <small>Mettez à jour les informations de l'intervention</small>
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
    <div class="card-header"><h2>Fiche d'intervention</h2></div>
    <div class="card-body">
        <form method="POST" action="?id=<?= $id ?>">
            <?= csrf_field() ?>

            <div class="form-row">
                <div class="form-group">
                    <label for="date_demande">Date <span class="required">*</span></label>
                    <input type="date" id="date_demande" name="date_demande" class="form-control"
                           value="<?= h($old['date_demande'] ?? '') ?>" required>
                </div>
                <div class="form-group">
                    <label for="heure_demande">Heure</label>
                    <input type="time" id="heure_demande" name="heure_demande" class="form-control"
                           value="<?= h($old['heure_demande'] ?? '') ?>">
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

            <div class="form-group" style="background:#E3F3EA; border:1px solid #A8D8BF; border-radius:6px; padding:.75rem 1rem;">
                <label class="form-check" style="margin-bottom:0;">
                    <input type="checkbox" name="intervention_terminee" value="1"
                        <?= !empty($old['intervention_terminee']) || !empty($old['date_fin']) ? 'checked' : '' ?>>
                    <span>Intervention terminée (renseigne automatiquement la date/heure de fin si vide et informe l'administrateur)</span>
                </label>
            </div>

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
                                <?= h($a['nom_complet']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label for="travaux_executes">Travaux exécutés <span class="required">*</span></label>
                <textarea id="travaux_executes" name="travaux_executes" class="form-control" rows="4" required><?= h($old['travaux_executes'] ?? '') ?></textarea>
            </div>

            <div class="form-group">
                <label>Nom & Prénom de ou des intervenant(s)</label>
                <div class="checkbox-group">
                    <?php
                    $sel = $_SERVER['REQUEST_METHOD'] === 'POST' ? ($old['intervenants'] ?? []) : $intervenants_actuels;
                    foreach ($agents as $a): ?>
                        <label class="form-check">
                            <input type="checkbox" name="intervenants[]" value="<?= $a['id'] ?>"
                                <?= in_array($a['id'], $sel) ? 'checked' : '' ?>>
                            <?= h($a['nom_complet']) ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="usager_nom_prenom">Nom & Prénom de l'usager</label>
                    <input type="text" id="usager_nom_prenom" name="usager_nom_prenom" class="form-control"
                           value="<?= h($old['usager_nom_prenom'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label for="usager_date_heure">Date & heure (usager)</label>
                    <input type="datetime-local" id="usager_date_heure" name="usager_date_heure" class="form-control"
                           value="<?= h(str_replace(' ', 'T', $old['usager_date_heure'] ?? '')) ?>">
                </div>
            </div>

            <div class="form-group">
                <label for="observation">Observation</label>
                <textarea id="observation" name="observation" class="form-control" rows="3"><?= h($old['observation'] ?? '') ?></textarea>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-success">Enregistrer les modifications</button>
                <a href="/dcsi/agent/intervention_view.php?id=<?= $id ?>" class="btn btn-outline">Annuler</a>
            </div>
        </form>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
