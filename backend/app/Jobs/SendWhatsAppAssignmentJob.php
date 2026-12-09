<?php

namespace App\Jobs;

use App\Contracts\AssignmentNotifier;
use App\Enums\NotificationStatus;
use App\Exceptions\AssignmentDeliveryException;
use App\Models\Notification;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Str;
use Throwable;

class SendWhatsAppAssignmentJob implements ShouldBeUnique, ShouldQueue
{
    use InteractsWithQueue;

    public int $tries = 3;

    public int $timeout = 90;

    public function __construct(public readonly int $notificationId) {}

    /**
     * Un envío en curso por notificación: evita duplicados si el
     * organizador pulsa reintentar mientras el job espera su reintento.
     */
    public function uniqueId(): string
    {
        return (string) $this->notificationId;
    }

    public function uniqueFor(): int
    {
        // Cubre los backoff (10s + 60s) y la ejecución de los 3 intentos.
        return 900;
    }

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [10, 60, 300];
    }

    public function handle(AssignmentNotifier $notifier): void
    {
        $notification = Notification::with([
            'assignment.receiverParticipant',
            'participant',
            'draw',
        ])->find($this->notificationId);

        if ($notification === null) {
            return;
        }

        try {
            $notifier->sendAssignment($notification);
        } catch (AssignmentDeliveryException $exception) {
            // El servicio ya marcó la notificación como Failed.
            // Solo se relanza para que la cola reintente si es transitorio.
            if ($exception->retryable && $this->attempts() < $this->tries) {
                throw $exception;
            }
        }
    }

    public function failed(Throwable $exception): void
    {
        $notification = Notification::find($this->notificationId);

        if ($notification === null) {
            return;
        }

        $sentStatuses = [
            NotificationStatus::Sent,
            NotificationStatus::Delivered,
            NotificationStatus::Read,
            NotificationStatus::Simulated,
        ];

        if (! in_array($notification->status, $sentStatuses, true)) {
            $notification->forceFill([
                'status' => NotificationStatus::Failed,
                'error_message' => blank($notification->error_message)
                    ? Str::limit($exception->getMessage(), 1000, '')
                    : $notification->error_message,
            ])->save();
        }
    }
}
