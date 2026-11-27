<?php
function olanoCreateNotification(PDO $pdo, int $userId, ?int $reservationId, string $type, string $title, string $message, string $link, ?int $visitId = null, ?int $conversationId = null): void
{
    $statement = $pdo->prepare('INSERT IGNORE INTO notifications (utilisateur_id, reservation_id, visite_id, conversation_id, type, titre, message, lien) VALUES (:user_id, :reservation_id, :visit_id, :conversation_id, :type, :title, :message, :link)');
    $statement->execute(['user_id'=>$userId, 'reservation_id'=>$reservationId, 'visit_id'=>$visitId, 'conversation_id'=>$conversationId, 'type'=>$type, 'title'=>$title, 'message'=>$message, 'link'=>$link]);
}
