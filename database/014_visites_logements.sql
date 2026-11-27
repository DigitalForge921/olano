USE olano;

CREATE TABLE IF NOT EXISTS demandes_visite (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  logement_id BIGINT UNSIGNED NOT NULL,
  locataire_id BIGINT UNSIGNED NOT NULL,
  message VARCHAR(1000) NULL,
  disponibilite_souhaitee DATETIME NOT NULL,
  rendez_vous DATETIME NULL,
  statut ENUM('demandee', 'acceptee', 'refusee', 'payee', 'annulee') NOT NULL DEFAULT 'demandee',
  date_creation TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  date_modification TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_demandes_visite_hote (logement_id, statut, date_creation),
  KEY idx_demandes_visite_locataire (locataire_id, date_creation),
  CONSTRAINT fk_demandes_visite_logement FOREIGN KEY (logement_id) REFERENCES logements(id) ON DELETE RESTRICT,
  CONSTRAINT fk_demandes_visite_locataire FOREIGN KEY (locataire_id) REFERENCES utilisateurs(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE paiements
  ADD COLUMN visite_id BIGINT UNSIGNED NULL AFTER abonnement_id,
  ADD UNIQUE KEY uq_paiements_visite (visite_id),
  ADD CONSTRAINT fk_paiements_visite FOREIGN KEY (visite_id) REFERENCES demandes_visite(id) ON DELETE CASCADE;

ALTER TABLE notifications
  ADD COLUMN visite_id BIGINT UNSIGNED NULL AFTER reservation_id,
  ADD UNIQUE KEY uq_notification_visite (utilisateur_id, type, visite_id),
  ADD KEY idx_notifications_visite (visite_id),
  ADD CONSTRAINT fk_notifications_visite FOREIGN KEY (visite_id) REFERENCES demandes_visite(id) ON DELETE CASCADE;
