USE olano;

CREATE TABLE IF NOT EXISTS messages_contact (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  utilisateur_id BIGINT UNSIGNED NULL,
  nom VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL,
  sujet VARCHAR(160) NOT NULL,
  message TEXT NOT NULL,
  statut ENUM('nouveau', 'traite') NOT NULL DEFAULT 'nouveau',
  date_creation TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  date_traitement DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_messages_contact_statut_date (statut, date_creation),
  KEY idx_messages_contact_email (email),
  CONSTRAINT fk_messages_contact_utilisateur FOREIGN KEY (utilisateur_id)
    REFERENCES utilisateurs(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
