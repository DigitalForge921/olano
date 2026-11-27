USE olano;

CREATE TABLE IF NOT EXISTS parametres_formules (
  formule VARCHAR(20) NOT NULL,
  montant_mensuel DECIMAL(12,2) NOT NULL,
  commission_taux DECIMAL(5,2) NOT NULL,
  date_modification TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (formule)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO parametres_formules (formule, montant_mensuel, commission_taux) VALUES
  ('gratuit', 0, 10), ('standard', 5000, 7), ('premium', 15000, 5)
ON DUPLICATE KEY UPDATE formule = VALUES(formule);
