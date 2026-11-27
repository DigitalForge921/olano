USE olano;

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
