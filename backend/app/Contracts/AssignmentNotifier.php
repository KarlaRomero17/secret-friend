<?php

namespace App\Contracts;

use App\Enums\NotificationStatus;
use App\Models\Notification;

interface AssignmentNotifier
{
    /**
     * Canal de entrega asociado a esta implementación ('whatsapp' o 'sms').
     */
    public function channel(): string;

    /**
     * Envía (o simula) el mensaje de asignación de la notificación.
     *
     * El mensaje llega al dador (notification.participant) y le revela en
     * privado quién es su amigo secreto (assignment.receiverParticipant).
     */
    public function sendAssignment(Notification $notification): void;

    public function isSentStatus(NotificationStatus $status): bool;
}
