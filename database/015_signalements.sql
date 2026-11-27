USE olano;

ALTER TABLE messages_contact
  ADD COLUMN categorie ENUM('contact', 'signalement') NOT NULL DEFAULT 'contact' AFTER sujet,
  ADD COLUMN logement_id BIGINT UNSIGNED NULL AFTER categorie,
  ADD KEY idx_messages_contact_logement (logement_id),
  ADD CONSTRAINT fk_messages_contact_logement FOREIGN KEY (logement_id)
    REFERENCES logements(id) ON DELETE SET NULL;

UPDATE messages_contact
SET categorie = 'signalement'
WHERE sujet LIKE 'Signalement d’une annonce%';
