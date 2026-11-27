USE olano;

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
) ENGINE=InnoDB;
