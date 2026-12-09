<?php

namespace App\Services\Concerns;

use App\Enums\NotificationStatus;
use App\Models\Draw;
use App\Models\Notification;
use App\Models\Participant;
use Illuminate\Support\Str;

/**
 * Comportamiento común de entrega: estados ya enviados, resolución de
 * dador/receptor/evento, simulación y marcado de fallos.
 *
 * Privacidad: la asignación solo se resuelve aquí, en el servidor. El
 * destinatario del mensaje es siempre el dador (notification.participant).
 */
trait HandlesNotificationDelivery
{
    /**
     * @var NotificationStatus[]
     */
    private const array SENT_STATUSES = [
        NotificationStatus::Sent,
        NotificationStatus::Delivered,
        NotificationStatus::Read,
        NotificationStatus::Simulated,
    ];

    public function isSentStatus(NotificationStatus $status): bool
    {
        return in_array($status, self::SENT_STATUSES, true);
    }

    public function isAlreadySent(Notification $notification): bool
    {
        return $this->isSentStatus($notification->status);
    }

    /**
     * Carga y devuelve [dador, receptor, evento] de la notificación,
     * o null si la asignación no es válida.
     *
     * @return array{0: Participant, 1: Participant, 2: Draw}|null
     */
    protected function assignmentParts(Notification $notification): ?array
    {
        $notification->loadMissing([
            'assignment.receiverParticipant',
            'participant',
            'draw',
        ]);

        $giver = $notification->participant;
        $receiver = $notification->assignment?->receiverParticipant;
        $draw = $notification->draw;

        if ($notification->assignment === null || $receiver === null || $giver === null || $draw === null) {
            return null;
        }

        return [$giver, $receiver, $draw];
    }

    protected function markSimulated(Notification $notification, string $channel): void
    {
        $notification->forceFill([
            'channel' => $channel,
            'status' => NotificationStatus::Simulated,
            'provider_message_id' => 'sim_'.Str::uuid(),
            'error_message' => null,
            'sent_at' => now(),
        ])->save();
    }

    protected function markFailed(Notification $notification, string $channel, string $message): void
    {
        $notification->forceFill([
            'channel' => $channel,
            'status' => NotificationStatus::Failed,
            'error_message' => Str::limit($message, 1000, ''),
        ])->save();
    }

    protected function firstName(string $name): string
    {
        $parts = preg_split('/\s+/u', trim($name)) ?: [];

        return $parts[0] ?? trim($name);
    }

    protected function phoneLast4(string $phone): string
    {
        return substr($phone, -4);
    }
}
