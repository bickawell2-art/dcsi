# 🚀 Application DCSI – Guide d'installation et de test

## Structure du projet

```
dcsi/
├── config/
│   └── database.php          # Connexion PDO MySQL
├── includes/
│   ├── init.php               # Session sécurisée, CSRF, rôles, journalisation
│   ├── header.php             # En-tête HTML + navigation par rôle
│   └── footer.php             # Pied de page
├── assets/css/
│   └── style.css              # Design system complet (dark mode)
├── agent/
│   ├── index.php              # Tableau de bord agent (avec demandes assignées)
│   ├── demandes.php           # Traitement des demandes d'intervention affectées
│   ├── intervention_new.php   # Création de fiche (liée ou spontanée)
│   ├── intervention_view.php  # Visualisation d'une fiche
│   ├── intervention_edit.php  # Modification d'une fiche
│   └── interventions.php      # Liste des interventions (filtres + pagination)
├── admin/
│   ├── index.php              # Tableau de bord administrateur (avec alertes demandes)
│   ├── demandes.php           # Supervision & filtrage de toutes les demandes
│   ├── demande_view.php       # Affectation de technicien & gestion du cycle de vie
│   ├── interventions.php      # Liste de toutes les interventions
│   ├── intervention_view.php  # Visualisation d'une fiche
│   └── utilisateurs.php       # Gestion des comptes (créer/activer/désactiver)
├── demande.php                # 🌐 Portail public usager (dépôt & suivi en direct)
├── index.php                  # Redirection selon le rôle
├── login.php                  # Page de connexion (+ lien portail usager)
├── logout.php                 # Déconnexion
└── setup.php                  # ⚠️ Script d'installation (à supprimer après)
```

---

## 🔧 Installation avec XAMPP

### Étape 1 – Démarrer XAMPP
1. Ouvrez le **Panneau de contrôle XAMPP**
2. Démarrez **Apache** et **MySQL**

### Étape 2 – Créer la base de données
Ouvrez votre navigateur et allez à :

```
http://localhost/dcsi/setup.php
```

Ce script va :
- Créer la base `dcsi` et toutes les tables
- Insérer les types d'intervention (Matériel, Logiciel, Réseau…)
- Insérer 5 sites de test
- Créer les comptes de test

### Étape 3 – Se connecter

Accédez à l'application :
```
http://localhost/dcsi/login.php

```

---

## 🔑 Comptes de test

| Rôle | Identifiant | Mot de passe |
|------|-------------|-------------|
| **Administrateur** | `admin` | `admin123` |
| **Agent 1** | `agent1` | `agent123` |
| **Agent 2** | `agent2` | `agent123` |

---

## 🧪 Scénario de test recommandé

### En tant qu'Agent :
1. Connectez-vous avec `agent1` / `agent123`
2. Vous arrivez sur le **Tableau de bord Agent**
3. Cliquez **« Nouvelle fiche »** → remplissez le formulaire d'intervention
4. Enregistrez → vous voyez le détail de la fiche avec le numéro auto-généré (ex: `INT-2026-00001`)
5. Allez dans **« Mes interventions »** → filtrez par site, type ou statut
6. Cliquez **« Modifier »** sur une fiche pour la compléter (dates de fin, etc.)

### En tant qu'Administrateur :
1. Déconnectez-vous, puis connectez-vous avec `admin` / `admin123`
2. Vous arrivez sur le **Tableau de bord Admin** avec les statistiques globales
3. **« Interventions »** → voyez toutes les fiches de tous les agents, avec filtres
4. **« Utilisateurs »** → créez de nouveaux comptes ou désactivez des agents

---

## 🔒 Sécurité implémentée

| Mesure | Détail |
|--------|--------|
| **Mots de passe** | Hachés avec `password_hash()` (bcrypt), vérifiés avec `password_verify()` |
| **Injections SQL** | Toutes les requêtes utilisent des **requêtes préparées PDO** |
| **CSRF** | Jeton aléatoire de 64 caractères hex dans chaque formulaire, vérifié côté serveur |
| **Rôles** | `require_role('agent')` / `require_role('admin')` sur chaque page protégée |
| **Sessions** | Régénération d'ID à la connexion, cookies `HttpOnly` + `SameSite=Strict` |
| **XSS** | Toute sortie passe par `h()` → `htmlspecialchars()` |
| **Journalisation** | Connexion, déconnexion, création/modification de fiche tracées dans `journal_actions` |

---

> [!WARNING]
> **Supprimez `setup.php`** après l'installation ! Ce fichier permet de réinitialiser la base de données.

> [!TIP]
> Pour WAMP, la procédure est identique : vérifiez simplement que le dossier `dcsi` est bien dans `C:\wamp64\www\` au lieu de `C:\xampp\htdocs\`.
