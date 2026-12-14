-- =====================================================================
-- DCSI : gestion des interventions du service informatique
-- Script de création de la base MySQL (MySQL 8.0.16 ou plus récent)
-- À exécuter dans phpMyAdmin (onglet SQL) ou en ligne de commande.
-- =====================================================================

CREATE DATABASE IF NOT EXISTS dcsi
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE dcsi;

-- ---------------------------------------------------------------------
-- 1. Comptes (agents et administrateurs)
-- ---------------------------------------------------------------------
CREATE TABLE utilisateurs (
  id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nom                VARCHAR(100) NOT NULL,
  prenom             VARCHAR(100) NOT NULL,
  identifiant        VARCHAR(60)  NOT NULL,
  mot_de_passe_hash  VARCHAR(255) NOT NULL,            -- jamais en clair : password_hash() de PHP
  role               ENUM('agent','admin') NOT NULL DEFAULT 'agent',
  actif              TINYINT(1)   NOT NULL DEFAULT 1,
  date_creation      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_utilisateurs_identifiant (identifiant),
  KEY idx_utilisateurs_role (role)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 2. Listes de choix gérées par l'administrateur
-- ---------------------------------------------------------------------
CREATE TABLE sites (
  id       INT UNSIGNED NOT NULL AUTO_INCREMENT,
  libelle  VARCHAR(120) NOT NULL,
  actif    TINYINT(1)   NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_sites_libelle (libelle)
) ENGINE=InnoDB;

CREATE TABLE directions (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  libelle       VARCHAR(150) NOT NULL,
  actif         TINYINT(1)   NOT NULL DEFAULT 1,
  date_creation DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_directions_libelle (libelle)
) ENGINE=InnoDB;

CREATE TABLE types_intervention (
  id       INT UNSIGNED NOT NULL AUTO_INCREMENT,
  libelle  VARCHAR(120) NOT NULL,
  actif    TINYINT(1)   NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_types_libelle (libelle)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 2 bis. Demandes d'intervention émises par les usagers
-- ---------------------------------------------------------------------
CREATE TABLE demandes_intervention (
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
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 3. Fiche d'intervention (une colonne par champ de la fiche papier)
-- ---------------------------------------------------------------------
CREATE TABLE interventions (
  id                      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  demande_id              INT UNSIGNED NULL,            -- Lien vers la demande d'origine si applicable
  numero                  VARCHAR(20)  NOT NULL,        -- N° de la fiche, généré par l'application
  date_demande            DATE         NOT NULL,        -- Date
  heure_demande           TIME         NULL,            -- Heure
  bureau                  VARCHAR(120) NOT NULL,        -- Bureau
  site_id                 INT UNSIGNED NOT NULL,        -- Site
  visa_service            VARCHAR(120) NULL,            -- Visa du service
  reception_chef_bureau   VARCHAR(120) NULL,            -- Réception Chef de Bureau
  date_debut              DATE         NULL,            -- Date de début
  heure_debut             TIME         NULL,            -- Heure de début
  date_fin                DATE         NULL,            -- Date de fin
  heure_fin               TIME         NULL,            -- Heure de fin
  type_id                 INT UNSIGNED NOT NULL,        -- Type d'intervention
  agent_designe_id        INT UNSIGNED NOT NULL,        -- Agent désigné pour l'exécution de la tâche
  travaux_executes        TEXT         NOT NULL,        -- Travaux exécutés
  usager_nom_prenom       VARCHAR(160) NULL,            -- Nom & prénom de l'usager
  usager_date_heure       DATETIME     NULL,            -- Date & heure (usager)
  observation             TEXT         NULL,            -- Observation
  cree_par                INT UNSIGNED NOT NULL,
  archivee                TINYINT(1)   NOT NULL DEFAULT 0,  -- pas de suppression définitive
  date_creation           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  date_modification       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_interventions_numero (numero),
  KEY idx_interventions_demande (demande_id),
  KEY idx_interventions_date    (date_demande),
  KEY idx_interventions_agent   (agent_designe_id),
  KEY idx_interventions_site    (site_id),
  KEY idx_interventions_type    (type_id),
  CONSTRAINT fk_interv_demande FOREIGN KEY (demande_id)       REFERENCES demandes_intervention (id) ON DELETE SET NULL,
  CONSTRAINT fk_interv_site    FOREIGN KEY (site_id)          REFERENCES sites (id),
  CONSTRAINT fk_interv_type    FOREIGN KEY (type_id)          REFERENCES types_intervention (id),
  CONSTRAINT fk_interv_agent   FOREIGN KEY (agent_designe_id) REFERENCES utilisateurs (id),
  CONSTRAINT fk_interv_cree    FOREIGN KEY (cree_par)         REFERENCES utilisateurs (id),
  CONSTRAINT chk_interv_dates CHECK (date_fin IS NULL OR date_debut IS NULL OR date_fin >= date_debut)
) ENGINE=InnoDB;

-- Plusieurs intervenants possibles par fiche
CREATE TABLE intervention_intervenants (
  intervention_id  INT UNSIGNED NOT NULL,
  utilisateur_id   INT UNSIGNED NOT NULL,
  PRIMARY KEY (intervention_id, utilisateur_id),
  CONSTRAINT fk_ii_interv FOREIGN KEY (intervention_id) REFERENCES interventions (id) ON DELETE CASCADE,
  CONSTRAINT fk_ii_user   FOREIGN KEY (utilisateur_id)  REFERENCES utilisateurs (id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 4. Messagerie agent / administrateur (texte uniquement, sans pièce jointe)
-- ---------------------------------------------------------------------
CREATE TABLE messages (
  id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
  expediteur_id      INT UNSIGNED NOT NULL,
  destinataire_id    INT UNSIGNED NOT NULL,
  message_parent_id  INT UNSIGNED NULL,                 -- vide = message initial, sinon réponse
  intervention_id    INT UNSIGNED NULL,                 -- fiche concernée (facultatif)
  objet              VARCHAR(200) NOT NULL,
  contenu            TEXT         NOT NULL,
  statut             ENUM('non_lu','lu','traite') NOT NULL DEFAULT 'non_lu',
  date_envoi         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_messages_dest   (destinataire_id, statut),
  KEY idx_messages_parent (message_parent_id),
  CONSTRAINT fk_msg_exp    FOREIGN KEY (expediteur_id)     REFERENCES utilisateurs (id),
  CONSTRAINT fk_msg_dest   FOREIGN KEY (destinataire_id)   REFERENCES utilisateurs (id),
  CONSTRAINT fk_msg_parent FOREIGN KEY (message_parent_id) REFERENCES messages (id) ON DELETE SET NULL,
  CONSTRAINT fk_msg_interv FOREIGN KEY (intervention_id)   REFERENCES interventions (id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 5. Notifications affichées dans l'application
-- ---------------------------------------------------------------------
CREATE TABLE notifications (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  utilisateur_id  INT UNSIGNED NOT NULL,
  type            ENUM('nouveau_message','reponse','nouvelle_fiche','nouvelle_demande','demande_affectee') NOT NULL,
  reference_id    INT UNSIGNED NULL,                    -- id du message, de la fiche ou de la demande
  texte           VARCHAR(255) NOT NULL,
  lue             TINYINT(1)   NOT NULL DEFAULT 0,
  date_creation   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_notif_user (utilisateur_id, lue),
  CONSTRAINT fk_notif_user FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 6. Journal des actions (traçabilité)
-- ---------------------------------------------------------------------
CREATE TABLE journal_actions (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  utilisateur_id    INT UNSIGNED NULL,
  action            VARCHAR(60)  NOT NULL,              -- ex. connexion, creation_fiche, envoi_message
  table_concernee   VARCHAR(60)  NULL,
  enregistrement_id INT UNSIGNED NULL,
  date_action       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_journal_user (utilisateur_id),
  KEY idx_journal_date (date_action),
  CONSTRAINT fk_journal_user FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs (id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 7. Données de départ (à adapter)
-- ---------------------------------------------------------------------
INSERT INTO types_intervention (libelle) VALUES
  ('Matériel'), ('Logiciel'), ('Réseau'), ('Imprimante'), ('Messagerie');

-- Directions de test :
INSERT INTO directions (libelle) VALUES
  ('Direction des Systèmes d\'Information et de la Communication (DCSI)'),
  ('Direction Générale (DG)'),
  ('Direction des Ressources Humaines (DRH)'),
  ('Direction des Affaires Financières et du Budget (DAFB)'),
  ('Direction des Affaires Juridiques et du Contentieux (DAJC)'),
  ('Direction de la Logistique et du Patrimoine (DLP)'),
  ('Direction des Études et de la Planification (DEP)');

-- Les sites sont à saisir selon votre structure :
-- INSERT INTO sites (libelle) VALUES ('Site A'), ('Site B');

-- Premier compte administrateur : le mot de passe doit être haché par PHP.
-- Générez le hash avec :  php -r "echo password_hash('VotreMotDePasse', PASSWORD_DEFAULT);"
-- puis remplacez HASH_A_REMPLACER ci-dessous :
-- INSERT INTO utilisateurs (nom, prenom, identifiant, mot_de_passe_hash, role)
-- VALUES ('Admin', 'DCSI', 'admin', 'HASH_A_REMPLACER', 'admin');

-- ---------------------------------------------------------------------
-- 8. Comptes MySQL à droits limités (sécurité)
-- Remplacez les mots de passe, puis décommentez.
-- ---------------------------------------------------------------------
-- Compte utilisé par l'application PHP (jamais root) :
-- CREATE USER 'dcsi_app'@'localhost' IDENTIFIED BY 'CHANGER_CE_MOT_DE_PASSE';
-- GRANT SELECT, INSERT, UPDATE, DELETE ON dcsi.* TO 'dcsi_app'@'localhost';

-- Compte utilisé par l'extension Python (lecture + écriture des notifications seulement) :
-- CREATE USER 'dcsi_python'@'localhost' IDENTIFIED BY 'CHANGER_CE_MOT_DE_PASSE';
-- GRANT SELECT ON dcsi.* TO 'dcsi_python'@'localhost';
-- GRANT INSERT ON dcsi.notifications TO 'dcsi_python'@'localhost';

-- FLUSH PRIVILEGES;
