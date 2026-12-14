# Suivi du développement – Fonctionnalité « Demande d'intervention par l'usager »

Date de finalisation : 27 octobre 2026

---

## 1. Étape 1 : Base de données (Terminée)

### Tables et colonnes créées
1. **Table `directions`** :
   - `id` (INT UNSIGNED, PK, AUTO_INCREMENT)
   - `libelle` (VARCHAR(150), UNIQUE)
   - `actif` (TINYINT(1), DEFAULT 1)
   - `date_creation` (DATETIME)
   - 7 directions de test insérées :
     - Direction des Systèmes d'Information et de la Communication (DCSI)
     - Direction Générale (DG)
     - Direction des Ressources Humaines (DRH)
     - Direction des Affaires Financières et du Budget (DAFB)
     - Direction des Affaires Juridiques et du Contentieux (DAJC)
     - Direction de la Logistique et du Patrimoine (DLP)
     - Direction des Études et de la Planification (DEP)

2. **Table `demandes_intervention`** :
   - Demandeur : `demandeur_nom`, `demandeur_prenom`, `demandeur_email`, `demandeur_telephone`
   - Localisation : `direction_id` (FK directions), `bureau`, `site_id` (FK sites)
   - Contenu : `type_id` (FK types_intervention), `priorite` (basse, normale, haute, urgente), `objet`, `description` (texte uniquement)
   - Suivi & Cycle de vie : `statut` (nouvelle, affectee, en_cours, en_attente, resolue, cloturee, rejetee), `agent_assigne_id` (FK utilisateurs), dates (`date_demande`, `date_affectation`, `date_resolution`, `date_cloture`), `motif_rejet`, `commentaire_resolution`

3. **Table `interventions`** :
   - Colonne `demande_id` (INT UNSIGNED NULL) ajoutée avec contrainte FK vers `demandes_intervention(id)` (`ON DELETE SET NULL`) et index `idx_interventions_demande`.

4. **Table `notifications`** :
   - Type ENUM étendu : `'nouveau_message'`, `'reponse'`, `'nouvelle_fiche'`, `'nouvelle_demande'`, `'demande_affectee'`.

---

## 2. Étape 2 : Interfaces & Fonctionnalités (Terminée)

### 1. Portail Usager (`demande.php`)
- **Dépôt de demande** :
  - Formulaire accessible sans connexion requise.
  - Choix de la direction (liste dynamique), du bureau, de la catégorie et du niveau d'urgence.
  - Génération automatique du numéro unique `DEM-YYYY-XXXXX`.
  - Notification automatique envoyée à tous les administrateurs (`nouvelle_demande`).
  - Écran de confirmation avec affichage en grand du numéro de suivi.
- **Suivi en temps réel** :
  - Recherche par N° de demande.
  - Chronologie visuelle (stepper) du cycle de vie : `Déposée` → `Affectée` → `En cours` → `Résolue` → `Clôturée` (ou `Rejetée`).
  - Confirmation de résolution par le demandeur (**F9**) qui clôture la demande avec commentaire.
- **Accès rapide** :
  - Lien direct présent sur la page de connexion (`login.php`).

### 2. Espace Administrateur (`admin/demandes.php` & `admin/demande_view.php`)
- **Supervision & Filtrage** :
  - Nouvel onglet **« Demandes »** avec badge de notification sur les nouvelles demandes en attente.
  - Filtres complets : statut, direction, priorité, technicien, recherche textuelle.
  - Tableau de bord mis à jour avec alertes en temps réel sur les demandes à traiter.
- **Fiche de traitement** :
  - Affectation / réaffectation manuelle d'un technicien avec notification instantanée (`demande_affectee`).
  - Changement d'état et gestion des motifs de rejet ou résolutions.
  - Bouton de génération automatique de la fiche d'intervention liée.

### 3. Espace Agent (`agent/demandes.php`)
- **Visualisation des demandes assignées** :
  - Nouvel onglet **« Demandes »** avec compteur des demandes en cours.
  - Bloc d'alerte et tableau des demandes à traiter sur le tableau de bord agent (`agent/index.php`).
- **Création de la fiche d'intervention liée** :
  - Pré-remplissage automatique des données (bureau, date, heure, direction, type, nom de l'usager) lors du clic sur *« Remplir fiche »*.
  - Enregistrement de `demande_id` dans la table `interventions`.
  - Synchronisation automatique du statut de la demande en `en_cours` puis `resolue` dès renseignement de la date de fin.
  - Affichage de la demande usager liée dans la consultation de la fiche (`intervention_view.php`).

---

## 3. Validation & Tests
- Vérification syntaxique PHP de 100% des fichiers (`No syntax errors detected`).
- Test de bout en bout validé : Dépôt usager → Notification admin → Affectation technicien → Notification agent → Fiche d'intervention liée → Clôture usager.
