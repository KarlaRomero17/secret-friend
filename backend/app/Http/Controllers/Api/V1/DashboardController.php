<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\DrawStatus;
use App\Enums\NotificationStatus;
use App\Http\Controllers\Controller;
use App\Models\Notification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $draws = $request->user()->draws();

        $statusCounts = (clone $draws)
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $active = collect([
            DrawStatus::Prepared->value,
            DrawStatus::Drawn->value,
            DrawStatus::Notifying->value,
        ])->sum(fn (string $status): int => (int) ($statusCounts[$status] ?? 0));

        $notificationCounts = Notification::query()
            ->whereHas('draw', fn ($query) => $query->where('user_id', $request->user()->id))
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $notificationsByStatus = [];

        foreach (NotificationStatus::cases() as $status) {
            $notificationsByStatus[$status->value] = (int) ($notificationCounts[$status->value] ?? 0);
        }

        return response()->json([
            'data' => [
                'total_draws' => (clone $draws)->count(),
                'draft_draws' => (int) ($statusCounts[DrawStatus::Draft->value] ?? 0),
                'active_draws' => $active,
                'finished_draws' => (int) ($statusCounts[DrawStatus::Finished->value] ?? 0),
                'upcoming_exchanges' => (clone $draws)
                    ->where('event_date', '>=', now()->toDateString())
                    ->where('status', '!=', DrawStatus::Finished->value)
                    ->count(),
                'notifications_by_status' => $notificationsByStatus,
            ],
        ]);
    }
}
