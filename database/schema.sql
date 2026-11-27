CREATE DATABASE IF NOT EXISTS olano
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE olano;

CREATE TABLE IF NOT EXISTS utilisateurs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  prenom VARCHAR(80) NOT NULL,
  nom VARCHAR(100) NOT NULL,
  email VARCHAR(190) NOT NULL,
  mot_de_passe VARCHAR(255) NOT NULL,
  profil ENUM('locataire', 'proprietaire', 'agent', 'administrateur') NOT NULL DEFAULT 'locataire',
  telephone VARCHAR(30) NULL,
  statut ENUM('actif', 'suspendu') NOT NULL DEFAULT 'actif',
  verification_statut ENUM('non_concerne', 'a_verifier', 'en_attente', 'verifie', 'a_corriger') NOT NULL DEFAULT 'non_concerne',
  verification_document VARCHAR(255) NULL,
  verification_note VARCHAR(500) NULL,
  verification_date DATETIME NULL,
  date_creation TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  date_modification TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_utilisateurs_email (email),
  KEY idx_utilisateurs_profil (profil),
  KEY idx_utilisateurs_statut (statut),
  KEY idx_utilisateurs_verification (verification_statut, profil)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS logements (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  proprietaire_id BIGINT UNSIGNED NOT NULL,
  type VARCHAR(40) NOT NULL,
  titre VARCHAR(120) NOT NULL,
  description TEXT NOT NULL,
  ville VARCHAR(100) NOT NULL,
  quartier VARCHAR(120) NOT NULL,
  adresse VARCHAR(255) NOT NULL,
  duree ENUM('Courte durée', 'Long séjour') NOT NULL,
  chambres TINYINT UNSIGNED NOT NULL DEFAULT 1,
  salles_bain TINYINT UNSIGNED NOT NULL DEFAULT 1,
  voyageurs TINYINT UNSIGNED NOT NULL DEFAULT 1,
  equipe JSON NOT NULL,
  meuble TINYINT(1) NOT NULL DEFAULT 0,
  prix DECIMAL(12,2) NOT NULL,
  unite_prix ENUM('heure', '3_heures', 'journee', 'nuit', 'semaine', 'mois') NOT NULL,
  statut ENUM('en_attente', 'publie', 'suspendu', 'archive') NOT NULL DEFAULT 'en_attente',
  date_creation TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  date_modification TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_logements_proprietaire (proprietaire_id),
  KEY idx_logements_statut (statut),
  KEY idx_logements_ville_type (ville, type),
  CONSTRAINT fk_logements_proprietaire FOREIGN KEY (proprietaire_id) REFERENCES utilisateurs(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS photos_logements (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  logement_id BIGINT UNSIGNED NOT NULL,
  chemin VARCHAR(255) NOT NULL,
  ordre TINYINT UNSIGNED NOT NULL DEFAULT 0,
  date_creation TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_photos_logement (logement_id),
  CONSTRAINT fk_photos_logement FOREIGN KEY (logement_id) REFERENCES logements(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS reservations (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  logement_id BIGINT UNSIGNED NOT NULL,
  locataire_id BIGINT UNSIGNED NOT NULL,
  date_debut DATETIME NOT NULL,
  date_fin DATETIME NOT NULL,
  voyageurs TINYINT UNSIGNED NOT NULL DEFAULT 1,
  message VARCHAR(1000) NULL,
  montant_estime DECIMAL(12,2) NOT NULL,
  unite_prix ENUM('heure', '3_heures', 'journee', 'nuit', 'semaine', 'mois') NOT NULL DEFAULT 'nuit',
  statut ENUM('demandee', 'acceptee', 'refusee', 'annulee', 'terminee') NOT NULL DEFAULT 'demandee',
  date_creation TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  date_modification TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_reservations_logement_dates (logement_id, date_debut, date_fin, statut),
  KEY idx_reservations_locataire (locataire_id, date_creation),
  CONSTRAINT fk_reservations_logement FOREIGN KEY (logement_id) REFERENCES logements(id) ON DELETE RESTRICT,
  CONSTRAINT fk_reservations_locataire FOREIGN KEY (locataire_id) REFERENCES utilisateurs(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS messages_contact (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  utilisateur_id BIGINT UNSIGNED NULL,
  nom VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL,
  sujet VARCHAR(160) NOT NULL,
  categorie ENUM('contact', 'signalement') NOT NULL DEFAULT 'contact',
  logement_id BIGINT UNSIGNED NULL,
  message TEXT NOT NULL,
  statut ENUM('nouveau', 'traite') NOT NULL DEFAULT 'nouveau',
  date_creation TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  date_traitement DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_messages_contact_statut_date (statut, date_creation),
  KEY idx_messages_contact_email (email),
  KEY idx_messages_contact_logement (logement_id),
  CONSTRAINT fk_messages_contact_utilisateur FOREIGN KEY (utilisateur_id)
    REFERENCES utilisateurs(id) ON DELETE SET NULL,
  CONSTRAINT fk_messages_contact_logement FOREIGN KEY (logement_id)
    REFERENCES logements(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE IF NOT EXISTS retraits (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  montant DECIMAL(12,2) NOT NULL,
  telephone_destination VARCHAR(30) NOT NULL,
  operateur VARCHAR(40) NOT NULL,
  statut ENUM('demandee', 'en_cours', 'payee', 'refusee') NOT NULL DEFAULT 'demandee',
  reference_paiement VARCHAR(120) NULL,
  note_admin VARCHAR(500) NULL,
  date_creation TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  date_traitement DATETIME NULL,
  date_modification TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_retraits_utilisateur_statut (utilisateur_id, statut, date_creation),
  KEY idx_retraits_statut_date (statut, date_creation),
  CONSTRAINT fk_retraits_utilisateur FOREIGN KEY (utilisateur_id)
    REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS journal_activite_admin (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  administrateur_id BIGINT UNSIGNED NULL,
  action VARCHAR(80) NOT NULL,
  entite_type VARCHAR(40) NOT NULL,
  entite_id BIGINT UNSIGNED NULL,
  details JSON NULL,
  date_creation TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_journal_admin_date (date_creation),
  KEY idx_journal_admin_entite (entite_type, entite_id),
  CONSTRAINT fk_journal_admin_user FOREIGN KEY (administrateur_id) REFERENCES utilisateurs(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS categories_logements (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  nom VARCHAR(60) NOT NULL,
  actif TINYINT(1) NOT NULL DEFAULT 1,
  date_creation TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_categories_logements_nom (nom),
  KEY idx_categories_logements_actif (actif, nom)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO categories_logements (nom) VALUES
  ('Chambre'), ('Studio'), ('Appartement'), ('Maison'), ('Villa'), ('Autre');

CREATE TABLE IF NOT EXISTS parametres_formules (
  formule VARCHAR(20) NOT NULL,
  montant_mensuel DECIMAL(12,2) NOT NULL,
  commission_taux DECIMAL(5,2) NOT NULL,
  date_modification TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (formule)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO parametres_formules (formule, montant_mensuel, commission_taux) VALUES
  ('gratuit', 0, 10), ('standard', 5000, 7), ('premium', 15000, 5);
