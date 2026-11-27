USE olano;

ALTER TABLE logements
  ADD COLUMN abonnement_suspendu TINYINT(1) NOT NULL DEFAULT 0 AFTER statut,
  ADD COLUMN statut_avant_abonnement ENUM('en_attente', 'publie') NULL AFTER abonnement_suspendu;
