USE olano;

CREATE TABLE IF NOT EXISTS avis (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  reservation_id BIGINT UNSIGNED NOT NULL,
  logement_id BIGINT UNSIGNED NOT NULL,
  locataire_id BIGINT UNSIGNED NOT NULL,
  note TINYINT UNSIGNED NOT NULL,
  commentaire VARCHAR(1000) NOT NULL,
  statut ENUM('publie', 'masque') NOT NULL DEFAULT 'publie',
  date_creation TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_avis_reservation (reservation_id),
  KEY idx_avis_logement (logement_id, statut, date_creation),
  CONSTRAINT fk_avis_reservation FOREIGN KEY (reservation_id) REFERENCES reservations(id) ON DELETE CASCADE,
  CONSTRAINT fk_avis_logement FOREIGN KEY (logement_id) REFERENCES logements(id) ON DELETE CASCADE,
  CONSTRAINT fk_avis_locataire FOREIGN KEY (locataire_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB;
