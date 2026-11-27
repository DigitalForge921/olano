USE olano;

ALTER TABLE utilisateurs
  MODIFY profil ENUM('locataire', 'proprietaire', 'agent', 'administrateur') NOT NULL DEFAULT 'locataire';

-- Après avoir créé votre compte, remplacez l'adresse ci-dessous par votre adresse
-- e-mail pour lui attribuer le rôle administrateur.
-- UPDATE utilisateurs SET profil = 'administrateur' WHERE email = 'votre@email.com';
