USE olano;

-- Les annonces courtes durées peuvent maintenant être tarifées à l'heure,
-- par forfait de 3 heures, à la journée, à la nuit ou à la semaine.
ALTER TABLE logements
  MODIFY COLUMN unite_prix ENUM('heure', '3_heures', 'journee', 'nuit', 'semaine', 'mois') NOT NULL;

-- Les réservations mémorisent les heures exactes et l'unité du prix au moment
-- de la demande afin qu'une modification ultérieure de l'annonce ne change pas son total.
ALTER TABLE reservations
  MODIFY COLUMN date_debut DATETIME NOT NULL,
  MODIFY COLUMN date_fin DATETIME NOT NULL,
  ADD COLUMN unite_prix ENUM('heure', '3_heures', 'journee', 'nuit', 'semaine', 'mois') NULL AFTER montant_estime;

UPDATE reservations r
JOIN logements l ON l.id = r.logement_id
SET r.unite_prix = l.unite_prix
WHERE r.unite_prix IS NULL;

ALTER TABLE reservations
  MODIFY COLUMN unite_prix ENUM('heure', '3_heures', 'journee', 'nuit', 'semaine', 'mois') NOT NULL DEFAULT 'nuit';

-- Les frais de prestataire restent séparés de la commission Olano.
ALTER TABLE paiements
  ADD COLUMN commission_taux DECIMAL(5,2) NOT NULL DEFAULT 0.00 AFTER montant,
  ADD COLUMN commission_montant DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER commission_taux,
  ADD COLUMN frais_prestataire DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER commission_montant,
  ADD COLUMN montant_net_proprietaire DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER frais_prestataire;
