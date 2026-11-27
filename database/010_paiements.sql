USE olano;

CREATE TABLE IF NOT EXISTS paiements (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  reservation_id BIGINT UNSIGNED NULL,
  abonnement_id BIGINT UNSIGNED NULL,
  reference VARCHAR(40) NOT NULL,
  montant DECIMAL(12,2) NOT NULL,
  devise CHAR(3) NOT NULL DEFAULT 'XOF',
  statut ENUM('prepare', 'en_attente', 'paye', 'echec', 'annule', 'rembourse') NOT NULL DEFAULT 'prepare',
  fournisseur VARCHAR(40) NULL,
  reference_fournisseur VARCHAR(120) NULL,
  url_paiement VARCHAR(500) NULL,
  date_paiement DATETIME NULL,
  date_creation TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  date_modification TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_paiements_reference (reference),
  UNIQUE KEY uq_paiements_reservation (reservation_id),
  UNIQUE KEY uq_paiements_abonnement (abonnement_id),
  KEY idx_paiements_utilisateur_statut (utilisateur_id, statut, date_creation),
  CONSTRAINT fk_paiements_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE,
  CONSTRAINT fk_paiements_reservation FOREIGN KEY (reservation_id) REFERENCES reservations(id) ON DELETE CASCADE,
  CONSTRAINT fk_paiements_abonnement FOREIGN KEY (abonnement_id) REFERENCES abonnements(id) ON DELETE CASCADE
) ENGINE=InnoDB;
