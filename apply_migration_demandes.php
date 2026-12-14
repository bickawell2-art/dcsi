<?php
/**
 * Script de migration pour la fonctionnalité « Demande d'intervention par l'usager ».
 * - Crée la table directions
 * - Crée la table demandes_intervention
 * - Ajoute la colonne demande_id à interventions
 * - Met à jour le type ENUM de notifications (nouvelle_demande, demande_affectee)
 * - Insère les directions de test si absentes
 * Ne supprime aucune donnée existante.
 */

require_once __DIR__ . '/config/database.php';

try {
    $pdo = getDB();
    echo "=== Migration Base de Données : Demandes d'Intervention ===\n\n";

    // 1. Table directions
    echo "1. Vérification/Création de la table 'directions'...\n";
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS directions (
            id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
            libelle       VARCHAR(150) NOT NULL,
            actif         TINYINT(1)   NOT NULL DEFAULT 1,
            date_creation DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_directions_libelle (libelle)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");
    echo "   [OK] Table 'directions' prête.\n\n";

    // 2. Table demandes_intervention
    echo "2. Vérification/Création de la table 'demandes_intervention'...\n";
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS demandes_intervention (
            id                     INT UNSIGNED NOT NULL AUTO_INCREMENT,
            numero                 VARCHAR(20)  NOT NULL,
            demandeur_nom          VARCHAR(100) NOT NULL,
            demandeur_prenom       VARCHAR(100) NULL,
            demandeur_email        VARCHAR(150) NULL,
            demandeur_telephone    VARCHAR(30)  NULL,
            direction_id           INT UNSIGNED NOT NULL,
            bureau                 VARCHAR(120) NOT NULL,
            site_id                INT UNSIGNED NULL,
            type_id                INT UNSIGNED NULL,
            priorite               ENUM('basse','normale','haute','urgente') NOT NULL DEFAULT 'normale',
            objet                  VARCHAR(200) NOT NULL,
            description            TEXT         NOT NULL,
            statut                 ENUM('nouvelle','affectee','en_cours','en_attente','resolue','cloturee','rejetee') NOT NULL DEFAULT 'nouvelle',
            agent_assigne_id       INT UNSIGNED NULL,
            date_demande           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            date_affectation       DATETIME     NULL,
            date_resolution        DATETIME     NULL,
            date_cloture           DATETIME     NULL,
            motif_rejet            TEXT         NULL,
            commentaire_resolution TEXT         NULL,
            date_creation          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            date_modification      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_demandes_numero (numero),
            KEY idx_demandes_statut      (statut),
            KEY idx_demandes_direction   (direction_id),
            KEY idx_demandes_agent       (agent_assigne_id),
            KEY idx_demandes_date        (date_demande),
            KEY idx_demandes_type        (type_id),
            KEY idx_demandes_site        (site_id),
            CONSTRAINT fk_demande_dir   FOREIGN KEY (direction_id)     REFERENCES directions (id),
            CONSTRAINT fk_demande_site  FOREIGN KEY (site_id)          REFERENCES sites (id) ON DELETE SET NULL,
            CONSTRAINT fk_demande_type  FOREIGN KEY (type_id)          REFERENCES types_intervention (id) ON DELETE SET NULL,
            CONSTRAINT fk_demande_agent FOREIGN KEY (agent_assigne_id) REFERENCES utilisateurs (id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");
    echo "   [OK] Table 'demandes_intervention' prête.\n\n";

    // 3. Colonne demande_id dans la table interventions
    echo "3. Vérification de la colonne 'demande_id' dans 'interventions'...\n";
    $columns = $pdo->query("SHOW COLUMNS FROM interventions LIKE 'demande_id'")->fetchAll();
    if (empty($columns)) {
        $pdo->exec("
            ALTER TABLE interventions
            ADD COLUMN demande_id INT UNSIGNED NULL AFTER id,
            ADD KEY idx_interventions_demande (demande_id),
            ADD CONSTRAINT fk_interv_demande FOREIGN KEY (demande_id) REFERENCES demandes_intervention (id) ON DELETE SET NULL;
        ");
        echo "   [OK] Colonne 'demande_id' ajoutée avec clé étrangère vers 'demandes_intervention'.\n\n";
    } else {
        echo "   [SKIP] Colonne 'demande_id' déjà présente dans 'interventions'.\n\n";
    }

    // 4. Nouveaux types de notification dans la table notifications
    echo "4. Mise à jour des types de la table 'notifications'...\n";
    $pdo->exec("
        ALTER TABLE notifications
        MODIFY COLUMN type ENUM('nouveau_message','reponse','nouvelle_fiche','nouvelle_demande','demande_affectee') NOT NULL;
    ");
    echo "   [OK] Types de notification mis à jour ('nouvelle_demande', 'demande_affectee' inclus).\n\n";

    // 5. Insertion des directions de test
    echo "5. Insertion des directions de test...\n";
    $directionsTest = [
        "Direction des Systèmes d'Information et de la Communication (DCSI)",
        "Direction Générale (DG)",
        "Direction des Ressources Humaines (DRH)",
        "Direction des Affaires Financières et du Budget (DAFB)",
        "Direction des Affaires Juridiques et du Contentieux (DAJC)",
        "Direction de la Logistique et du Patrimoine (DLP)",
        "Direction des Études et de la Planification (DEP)"
    ];

    $checkStmt = $pdo->prepare("SELECT COUNT(*) FROM directions WHERE libelle = :lib");
    $insertStmt = $pdo->prepare("INSERT INTO directions (libelle) VALUES (:lib)");

    $insertedCount = 0;
    foreach ($directionsTest as $dir) {
        $checkStmt->execute([':lib' => $dir]);
        if ($checkStmt->fetchColumn() == 0) {
            $insertStmt->execute([':lib' => $dir]);
            $insertedCount++;
        }
    }
    echo "   [OK] $insertedCount nouvelle(s) direction(s) insérée(s). Total: " . $pdo->query("SELECT COUNT(*) FROM directions")->fetchColumn() . ".\n\n";

    echo "=== Migration terminée avec succès ! ===\n";

} catch (PDOException $e) {
    echo "❌ Erreur SQL lors de la migration : " . $e->getMessage() . "\n";
    exit(1);
}
