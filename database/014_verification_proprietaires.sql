USE olano;

ALTER TABLE utilisateurs
  ADD COLUMN verification_statut ENUM('non_concerne', 'a_verifier', 'en_attente', 'verifie', 'a_corriger') NOT NULL DEFAULT 'non_concerne' AFTER statut,
  ADD COLUMN verification_document VARCHAR(255) NULL AFTER verification_statut,
  ADD COLUMN verification_note VARCHAR(500) NULL AFTER verification_document,
  ADD COLUMN verification_date DATETIME NULL AFTER verification_note,
  ADD KEY idx_utilisateurs_verification (verification_statut, profil);

-- Existing owner accounts must submit their details before publishing new listings.
UPDATE utilisateurs
SET verification_statut = 'a_verifier'
WHERE profil = 'proprietaire';
