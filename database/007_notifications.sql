USE olano;

CREATE TABLE IF NOT EXISTS notifications (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  reservation_id BIGINT UNSIGNED NULL,
  type VARCHAR(40) NOT NULL,
  titre VARCHAR(160) NOT NULL,
  message VARCHAR(500) NOT NULL,
  lien VARCHAR(255) NOT NULL,
  lu_at DATETIME NULL,
  date_creation TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_notification_evenement (utilisateur_id, type, reservation_id),
  KEY idx_notifications_utilisateur (utilisateur_id, lu_at, date_creation),
  CONSTRAINT fk_notifications_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE,
  CONSTRAINT fk_notifications_reservation FOREIGN KEY (reservation_id) REFERENCES reservations(id) ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT IGNORE INTO notifications (utilisateur_id, reservation_id, type, titre, message, lien)
SELECT l.proprietaire_id, r.id, 'reservation_demandee', 'Nouvelle demande de réservation',
       CONCAT('Une demande a été envoyée pour « ', l.titre, ' ».'),
       CONCAT('reservations-professionnel.php?id=', r.id)
FROM reservations r
JOIN logements l ON l.id = r.logement_id
WHERE r.statut = 'demandee';
