<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\DrawStatus;
use App\Enums\NotificationStatus;
use App\Exceptions\InvalidDrawStateException;
use App\Http\Controllers\Concerns\ResolvesOwnedDraw;
use App\Http\Controllers\Controller;
use App\Http\Resources\DrawResource;
use App\Http\Resources\NotificationResource;
use App\Jobs\SendWhatsAppAssignmentJob;
use App\Models\Draw;
use App\Services\AssignmentNotifierResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class NotificationController extends Controller
{
    use ResolvesOwnedDraw;

    public function __construct(private readonly AssignmentNotifierResolver $notifiers) {}

    public function index(int $draw): JsonResponse
    {
        $draw = $this->resolveOwnedDraw($draw);

        // Carga solo el token del enlace; nunca el receptor de la asignación.
        $notifications = $draw->notifications()
            ->with(['participant', 'assignment:id,draw_id,reveal_token'])
            ->join(
                'participants',
                'participants.id',
                '=',
                'notifications.participant_id'
            )
            ->orderBy('participants.name')
            ->orderBy('notifications.id')
            ->select('notifications.*')
            ->get();

        return response()->json([
            'data' => NotificationResource::collection($notifications),
        ]);
    }

    /**
     * Pone en cola los envíos pendientes del sorteo.
     */
    public function notify(int $draw): JsonResponse
    {
        $draw = $this->resolveOwnedDraw($draw, 'update');

        $notificationIds = DB::transaction(function () use ($draw): array {
            $locked = Draw::whereKey($draw->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->isDrawn()) {
                throw new InvalidDrawStateException(
                    'Realiza el sorteo antes de enviar las notificaciones.'
                );
            }

            $ids = $locked->notifications()
                ->where('status', NotificationStatus::Pending->value)
                ->lockForUpdate()
                ->pluck('id')
                ->map(fn ($id): int => (int) $id)
                ->all();

            if ($ids !== []) {
                $locked->notifications()
                    ->whereIn('id', $ids)
                    ->update([
                        'status' => NotificationStatus::Queued->value,
                        'channel' => $this->notifiers->channel(),
                    ]);

                $locked->status = DrawStatus::Notifying;
                $locked->save();
            }

            return $ids;
        });

        foreach ($notificationIds as $notificationId) {
            dispatch(new SendWhatsAppAssignmentJob($notificationId));
        }

        $draw->refresh()->loadCount(['participants', 'notifications']);

        return response()->json([
            'data' => [
                'draw' => new DrawResource($draw),
                'dispatched_count' => count($notificationIds),
            ],
        ], 202);
    }

    /**
     * Reintenta una notificación no enviada (pending/queued/failed).
     */
    public function retry(int $draw, int $notification): JsonResponse
    {
        $draw = $this->resolveOwnedDraw($draw, 'update');

        $notification = $draw->notifications()
            ->with('participant')
            ->whereKey($notification)
            ->firstOrFail();

        if ($this->notifiers->resolve()->isSentStatus($notification->status)) {
            throw new InvalidDrawStateException(
                'Esta notificación ya fue enviada y no puede reintentarse.'
            );
        }

        $notification->forceFill([
            'channel' => $this->notifiers->channel(),
            'status' => NotificationStatus::Queued,
            'error_message' => null,
        ])->save();

        dispatch(new SendWhatsAppAssignmentJob($notification->id));

        return response()->json([
            'data' => new NotificationResource($notification),
        ], 202);
    }

    /**
     * Marca una notificación como compartida manualmente (enlace por WhatsApp).
     */
    public function markShared(int $draw, int $notification): JsonResponse
    {
        $draw = $this->resolveOwnedDraw($draw, 'update');

        $notification = $draw->notifications()
            ->with(['participant', 'assignment:id,draw_id,reveal_token'])
            ->whereKey($notification)
            ->firstOrFail();

        if (! $this->notifiers->resolve()->isSentStatus($notification->status)) {
            $notification->forceFill([
                'channel' => 'link',
                'status' => NotificationStatus::Sent,
                'sent_at' => $notification->sent_at ?? now(),
                'error_message' => null,
            ])->save();
        }

        return response()->json([
            'data' => new NotificationResource($notification),
        ]);
    }
}
