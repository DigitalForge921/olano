USE olano;

CREATE TABLE IF NOT EXISTS categories_logements (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  nom VARCHAR(60) NOT NULL,
  actif TINYINT(1) NOT NULL DEFAULT 1,
  date_creation TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_categories_logements_nom (nom),
  KEY idx_categories_logements_actif (actif, nom)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO categories_logements (nom) VALUES
  ('Chambre'), ('Studio'), ('Appartement'), ('Maison'), ('Villa'), ('Autre');
