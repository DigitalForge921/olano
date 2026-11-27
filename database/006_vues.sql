USE olano;

CREATE TABLE IF NOT EXISTS vues_logements (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  logement_id BIGINT UNSIGNED NOT NULL,
  date_vue DATE NOT NULL,
  visiteur_hash CHAR(64) NOT NULL,
  date_creation TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_vue_logement_jour (logement_id, date_vue, visiteur_hash),
  KEY idx_vues_logement (logement_id, date_vue),
  CONSTRAINT fk_vues_logement FOREIGN KEY (logement_id) REFERENCES logements(id) ON DELETE CASCADE
) ENGINE=InnoDB;
