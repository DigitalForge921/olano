USE olano;

CREATE TABLE IF NOT EXISTS abonnements (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  formule ENUM('gratuit', 'standard', 'premium') NOT NULL,
  periode ENUM('mensuel', 'trimestriel', 'annuel') NOT NULL DEFAULT 'mensuel',
  montant DECIMAL(12,2) NOT NULL DEFAULT 0,
  statut ENUM('actif', 'en_attente_paiement', 'expire', 'annule') NOT NULL DEFAULT 'en_attente_paiement',
  date_debut DATE NULL,
  date_fin DATE NULL,
  date_creation TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  date_modification TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_abonnements_utilisateur_statut (utilisateur_id, statut, date_creation),
  KEY idx_abonnements_echeance (statut, date_fin),
  CONSTRAINT fk_abonnements_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT INTO abonnements (utilisateur_id, formule, periode, montant, statut, date_debut)
SELECT u.id, 'gratuit', 'mensuel', 0, 'actif', CURDATE()
FROM utilisateurs u
WHERE u.profil IN ('proprietaire', 'agent')
  AND NOT EXISTS (
    SELECT 1 FROM abonnements a
    WHERE a.utilisateur_id = u.id AND a.statut = 'actif'
  );
