USE olano;

CREATE TABLE IF NOT EXISTS reservations (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  logement_id BIGINT UNSIGNED NOT NULL,
  locataire_id BIGINT UNSIGNED NOT NULL,
  date_debut DATE NOT NULL,
  date_fin DATE NOT NULL,
  voyageurs TINYINT UNSIGNED NOT NULL DEFAULT 1,
  message VARCHAR(1000) NULL,
  montant_estime DECIMAL(12,2) NOT NULL,
  statut ENUM('demandee', 'acceptee', 'refusee', 'annulee', 'terminee') NOT NULL DEFAULT 'demandee',
  date_creation TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  date_modification TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_reservations_logement_dates (logement_id, date_debut, date_fin, statut),
  KEY idx_reservations_locataire (locataire_id, date_creation),
  CONSTRAINT fk_reservations_logement FOREIGN KEY (logement_id) REFERENCES logements(id) ON DELETE RESTRICT,
  CONSTRAINT fk_reservations_locataire FOREIGN KEY (locataire_id) REFERENCES utilisateurs(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
