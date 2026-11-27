USE olano;

CREATE TABLE IF NOT EXISTS conversations_logements (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  logement_id BIGINT UNSIGNED NOT NULL,
  locataire_id BIGINT UNSIGNED NOT NULL,
  date_creation TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  derniere_activite TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_conversation_logement_locataire (logement_id, locataire_id),
  KEY idx_conversations_locataire (locataire_id, derniere_activite),
  KEY idx_conversations_logement (logement_id, derniere_activite),
  CONSTRAINT fk_conversations_logement FOREIGN KEY (logement_id) REFERENCES logements(id) ON DELETE CASCADE,
  CONSTRAINT fk_conversations_locataire FOREIGN KEY (locataire_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS messages_conversation (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  conversation_id BIGINT UNSIGNED NOT NULL,
  auteur_id BIGINT UNSIGNED NOT NULL,
  contenu VARCHAR(3000) NOT NULL,
  lu_at DATETIME NULL,
  date_creation TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_messages_conversation_date (conversation_id, date_creation),
  KEY idx_messages_non_lus (auteur_id, lu_at, conversation_id),
  CONSTRAINT fk_messages_conversation FOREIGN KEY (conversation_id) REFERENCES conversations_logements(id) ON DELETE CASCADE,
  CONSTRAINT fk_messages_auteur FOREIGN KEY (auteur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
