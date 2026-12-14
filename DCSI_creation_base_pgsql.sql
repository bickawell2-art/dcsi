-- =====================================================================
-- DCSI : gestion des interventions du service informatique
-- Script de création de la base PostgreSQL (PostgreSQL 13+)
-- À exécuter dans pgAdmin, psql ou le panneau SQL de votre hébergeur.
-- =====================================================================

-- ---------------------------------------------------------------------
-- 1. Comptes (agents et administrateurs)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS utilisateurs (
  id                 SERIAL PRIMARY KEY,
  nom                VARCHAR(100) NOT NULL,
  prenom             VARCHAR(100) NOT NULL,
  identifiant        VARCHAR(60)  NOT NULL UNIQUE,
  mot_de_passe_hash  VARCHAR(255) NOT NULL,
  role               VARCHAR(10)  NOT NULL DEFAULT 'agent' CHECK (role IN ('agent','admin')),
  actif              SMALLINT     NOT NULL DEFAULT 1,
  date_creation      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_utilisateurs_role ON utilisateurs (role);

-- ---------------------------------------------------------------------
-- 2. Listes de choix gérées par l'administrateur
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS sites (
  id       SERIAL PRIMARY KEY,
  libelle  VARCHAR(120) NOT NULL UNIQUE,
  actif    SMALLINT     NOT NULL DEFAULT 1
);

CREATE TABLE IF NOT EXISTS directions (
  id            SERIAL PRIMARY KEY,
  libelle       VARCHAR(150) NOT NULL UNIQUE,
  actif         SMALLINT     NOT NULL DEFAULT 1,
  date_creation TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS types_intervention (
  id       SERIAL PRIMARY KEY,
  libelle  VARCHAR(120) NOT NULL UNIQUE,
  actif    SMALLINT     NOT NULL DEFAULT 1
);

-- ---------------------------------------------------------------------
-- 2 bis. Demandes d'intervention émises par les usagers
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS demandes_intervention (
  id                     SERIAL PRIMARY KEY,
  numero                 VARCHAR(20)  NOT NULL UNIQUE,
  demandeur_nom          VARCHAR(100) NOT NULL,
  demandeur_prenom       VARCHAR(100) NULL,
  demandeur_email        VARCHAR(150) NULL,
  demandeur_telephone    VARCHAR(30)  NULL,
  direction_id           INTEGER      NOT NULL REFERENCES directions (id),
  bureau                 VARCHAR(120) NOT NULL,
  site_id                INTEGER      NULL REFERENCES sites (id) ON DELETE SET NULL,
  type_id                INTEGER      NULL REFERENCES types_intervention (id) ON DELETE SET NULL,
  priorite               VARCHAR(10)  NOT NULL DEFAULT 'normale' CHECK (priorite IN ('basse','normale','haute','urgente')),
  objet                  VARCHAR(200) NOT NULL,
  description            TEXT         NOT NULL,
  statut                 VARCHAR(15)  NOT NULL DEFAULT 'nouvelle' CHECK (statut IN ('nouvelle','affectee','en_cours','en_attente','resolue','cloturee','rejetee')),
  agent_assigne_id       INTEGER      NULL REFERENCES utilisateurs (id) ON DELETE SET NULL,
  date_demande           TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  date_affectation       TIMESTAMP    NULL,
  date_resolution        TIMESTAMP    NULL,
  date_cloture           TIMESTAMP    NULL,
  motif_rejet            TEXT         NULL,
  commentaire_resolution TEXT         NULL,
  date_creation          TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  date_modification      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_demandes_statut    ON demandes_intervention (statut);
CREATE INDEX IF NOT EXISTS idx_demandes_direction ON demandes_intervention (direction_id);
CREATE INDEX IF NOT EXISTS idx_demandes_agent     ON demandes_intervention (agent_assigne_id);
CREATE INDEX IF NOT EXISTS idx_demandes_date      ON demandes_intervention (date_demande);
CREATE INDEX IF NOT EXISTS idx_demandes_type      ON demandes_intervention (type_id);
CREATE INDEX IF NOT EXISTS idx_demandes_site      ON demandes_intervention (site_id);

-- ---------------------------------------------------------------------
-- 3. Fiche d'intervention (une colonne par champ de la fiche papier)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS interventions (
  id                      SERIAL PRIMARY KEY,
  demande_id              INTEGER      NULL REFERENCES demandes_intervention (id) ON DELETE SET NULL,
  numero                  VARCHAR(20)  NOT NULL UNIQUE,
  date_demande            DATE         NOT NULL,
  heure_demande           TIME         NULL,
  bureau                  VARCHAR(120) NOT NULL,
  site_id                 INTEGER      NOT NULL REFERENCES sites (id),
  visa_service            VARCHAR(120) NULL,
  reception_chef_bureau   VARCHAR(120) NULL,
  date_debut              DATE         NULL,
  heure_debut             TIME         NULL,
  date_fin                DATE         NULL,
  heure_fin               TIME         NULL,
  type_id                 INTEGER      NOT NULL REFERENCES types_intervention (id),
  agent_designe_id        INTEGER      NOT NULL REFERENCES utilisateurs (id),
  travaux_executes        TEXT         NOT NULL,
  usager_nom_prenom       VARCHAR(160) NULL,
  usager_date_heure       TIMESTAMP    NULL,
  observation             TEXT         NULL,
  cree_par                INTEGER      NOT NULL REFERENCES utilisateurs (id),
  archivee                SMALLINT     NOT NULL DEFAULT 0,
  date_creation           TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  date_modification       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_interv_dates CHECK (date_fin IS NULL OR date_debut IS NULL OR date_fin >= date_debut)
);
CREATE INDEX IF NOT EXISTS idx_interventions_demande ON interventions (demande_id);
CREATE INDEX IF NOT EXISTS idx_interventions_date    ON interventions (date_demande);
CREATE INDEX IF NOT EXISTS idx_interventions_agent   ON interventions (agent_designe_id);
CREATE INDEX IF NOT EXISTS idx_interventions_site    ON interventions (site_id);
CREATE INDEX IF NOT EXISTS idx_interventions_type    ON interventions (type_id);

-- Plusieurs intervenants possibles par fiche
CREATE TABLE IF NOT EXISTS intervention_intervenants (
  intervention_id  INTEGER NOT NULL REFERENCES interventions (id) ON DELETE CASCADE,
  utilisateur_id   INTEGER NOT NULL REFERENCES utilisateurs (id),
  PRIMARY KEY (intervention_id, utilisateur_id)
);

-- ---------------------------------------------------------------------
-- 4. Messagerie agent / administrateur
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS messages (
  id                 SERIAL PRIMARY KEY,
  expediteur_id      INTEGER      NOT NULL REFERENCES utilisateurs (id),
  destinataire_id    INTEGER      NOT NULL REFERENCES utilisateurs (id),
  message_parent_id  INTEGER      NULL REFERENCES messages (id) ON DELETE SET NULL,
  intervention_id    INTEGER      NULL REFERENCES interventions (id) ON DELETE SET NULL,
  objet              VARCHAR(200) NOT NULL,
  contenu            TEXT         NOT NULL,
  statut             VARCHAR(10)  NOT NULL DEFAULT 'non_lu' CHECK (statut IN ('non_lu','lu','traite')),
  date_envoi         TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_messages_dest   ON messages (destinataire_id, statut);
CREATE INDEX IF NOT EXISTS idx_messages_parent ON messages (message_parent_id);

-- ---------------------------------------------------------------------
-- 5. Notifications affichées dans l'application
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS notifications (
  id              SERIAL PRIMARY KEY,
  utilisateur_id  INTEGER      NOT NULL REFERENCES utilisateurs (id) ON DELETE CASCADE,
  type            VARCHAR(20)  NOT NULL CHECK (type IN ('nouveau_message','reponse','nouvelle_fiche','nouvelle_demande','demande_affectee')),
  reference_id    INTEGER      NULL,
  texte           VARCHAR(255) NOT NULL,
  lue             SMALLINT     NOT NULL DEFAULT 0,
  date_creation   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_notif_user ON notifications (utilisateur_id, lue);

-- ---------------------------------------------------------------------
-- 6. Journal des actions (traçabilité)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS journal_actions (
  id                SERIAL PRIMARY KEY,
  utilisateur_id    INTEGER     NULL REFERENCES utilisateurs (id) ON DELETE SET NULL,
  action            VARCHAR(60) NOT NULL,
  table_concernee   VARCHAR(60) NULL,
  enregistrement_id INTEGER     NULL,
  date_action       TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_journal_user ON journal_actions (utilisateur_id);
CREATE INDEX IF NOT EXISTS idx_journal_date ON journal_actions (date_action);

-- ---------------------------------------------------------------------
-- 7. Données de départ
-- ---------------------------------------------------------------------
INSERT INTO types_intervention (libelle) VALUES
  ('Matériel'), ('Logiciel'), ('Réseau'), ('Imprimante'), ('Messagerie')
ON CONFLICT (libelle) DO NOTHING;

INSERT INTO directions (libelle) VALUES
  ('Direction des Systèmes d''Information et de la Communication (DCSI)'),
  ('Direction Générale (DG)'),
  ('Direction des Ressources Humaines (DRH)'),
  ('Direction des Affaires Financières et du Budget (DAFB)'),
  ('Direction des Affaires Juridiques et du Contentieux (DAJC)'),
  ('Direction de la Logistique et du Patrimoine (DLP)'),
  ('Direction des Études et de la Planification (DEP)')
ON CONFLICT (libelle) DO NOTHING;
