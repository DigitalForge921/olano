USE olano;

ALTER TABLE notifications
  ADD COLUMN conversation_id BIGINT UNSIGNED NULL AFTER visite_id,
  ADD UNIQUE KEY uq_notification_conversation (utilisateur_id, conversation_id, type),
  ADD KEY idx_notifications_conversation (conversation_id),
  ADD CONSTRAINT fk_notifications_conversation FOREIGN KEY (conversation_id) REFERENCES conversations_logements(id) ON DELETE CASCADE;
