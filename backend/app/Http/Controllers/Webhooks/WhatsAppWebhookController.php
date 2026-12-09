<?php

namespace App\Http\Controllers\Webhooks;

use App\Enums\NotificationStatus;
use App\Http\Controllers\Controller;
use App\Models\Notification;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class WhatsAppWebhookController extends Controller
{
    private const array STATUS_RANKS = [
        'pending' => 0,
        'queued' => 1,
        'failed' => 1,
        'sent' => 2,
        'simulated' => 2,
        'delivered' => 3,
        'read' => 4,
    ];

    public function verify(Request $request): Response
    {
        $mode = (string) $request->query('hub_mode', '');
        $token = (string) $request->query('hub_verify_token', '');
        $challenge = (string) $request->query('hub_challenge', '');
        $expectedToken = (string) config('services.whatsapp.webhook_verify_token', '');

        if ($mode === 'subscribe'
            && $expectedToken !== ''
            && hash_equals($expectedToken, $token)) {
            return response($challenge, 200);
        }

        abort(403);
    }

    public function store(Request $request): JsonResponse
    {
        $this->assertValidSignature($request);

        $payload = $request->json()->all();

        foreach (data_get($payload, 'entry', []) as $entry) {
            foreach (data_get($entry, 'changes', []) as $change) {
                $statuses = data_get($change, 'value.statuses', []);

                if (! is_array($statuses)) {
                    continue;
                }

                foreach ($statuses as $status) {
                    $this->handleStatus(is_array($status) ? $status : []);
                }
            }
        }

        return response()->json(['status' => 'ok']);
    }

    private function assertValidSignature(Request $request): void
    {
        $secret = (string) config('services.whatsapp.app_secret', '');
        $signature = (string) $request->header('X-Hub-Signature-256', '');

        if ($secret === '' || ! str_starts_with($signature, 'sha256=')) {
            abort(403);
        }

        $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), $secret);

        if (! hash_equals($expected, $signature)) {
            abort(403);
        }
    }

    /**
     * @param  array<string, mixed>  $status
     */
    private function handleStatus(array $status): void
    {
        $messageId = $status['id'] ?? null;
        $newStatus = $status['status'] ?? null;

        if (! is_string($messageId) || ! is_string($newStatus)) {
            return;
        }

        // Los ids de SMS nunca deben coincidir con estados de WhatsApp.
        $notification = Notification::where('channel', 'whatsapp')
            ->where('provider_message_id', $messageId)
            ->first();

        if ($notification === null) {
            return;
        }

        $timestamp = isset($status['timestamp'])
            ? Carbon::createFromTimestampUTC((int) $status['timestamp'])
            : now();

        $currentRank = self::STATUS_RANKS[$notification->status->value] ?? 0;
        $newRank = self::STATUS_RANKS[$newStatus] ?? null;

        if ($newRank === null) {
            return;
        }

        if ($newStatus === 'failed') {
            if ($currentRank >= self::STATUS_RANKS['delivered']) {
                return;
            }

            $error = $status['errors'][0] ?? null;
            $parts = array_filter([
                is_array($error) ? ($error['title'] ?? null) : null,
                is_array($error) ? ($error['message'] ?? null) : null,
                is_array($error['error_data'] ?? null) ? ($error['error_data']['details'] ?? null) : null,
            ]);

            $notification->forceFill([
                'status' => NotificationStatus::Failed,
                'error_message' => $parts !== []
                    ? implode(' ', $parts)
                    : 'WhatsApp reportó el mensaje como fallido.',
            ])->save();

            return;
        }

        if ($newRank <= $currentRank) {
            return;
        }

        $changes = ['status' => NotificationStatus::from($newStatus)];

        if ($newStatus === 'sent' && $notification->sent_at === null) {
            $changes['sent_at'] = $timestamp;
        }

        if (in_array($newStatus, ['delivered', 'read'], true) && $notification->delivered_at === null) {
            $changes['delivered_at'] = $timestamp;
        }

        if ($newStatus === 'read') {
            $changes['read_at'] = $timestamp;
        }

        $notification->forceFill($changes)->save();
    }
}
