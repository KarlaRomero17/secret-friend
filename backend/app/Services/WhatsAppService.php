<?php

namespace App\Services;

use App\Contracts\AssignmentNotifier;
use App\Enums\NotificationStatus;
use App\Exceptions\WhatsAppApiException;
use App\Exceptions\WhatsAppConfigurationException;
use App\Models\Notification;
use App\Services\Concerns\HandlesNotificationDelivery;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WhatsAppService implements AssignmentNotifier
{
    use HandlesNotificationDelivery;

    public function channel(): string
    {
        return 'whatsapp';
    }

    /**
     * Envía (o simula) el mensaje de una notificación.
     *
     * La asignación se resuelve aquí, en el servidor: el destinatario
     * del mensaje es el dador (notification.participant), a quien se
     * saluda por su primer nombre; {{2}} es su amigo secreto. Nunca se
     * expone al organizador.
     *
     * @throws WhatsAppApiException cuando Meta rechaza o no responde;
     *                              la notificación queda marcada como Failed antes de lanzar.
     */
    public function sendAssignment(Notification $notification): void
    {
        if ($this->isAlreadySent($notification)) {
            return;
        }

        $parts = $this->assignmentParts($notification);

        if ($parts === null) {
            $this->markFailed(
                $notification,
                $this->channel(),
                'La notificación no tiene una asignación válida.'
            );

            throw new WhatsAppConfigurationException(
                'La notificación no tiene una asignación válida.'
            );
        }

        [$giver, $receiver, $draw] = $parts;

        $mode = config('services.whatsapp.mode', 'simulation');

        $notification->attempts += 1;
        $notification->save();

        if ($mode === 'simulation') {
            $this->markSimulated($notification, $this->channel());

            Log::info('WhatsApp notification simulated', [
                'notification_id' => $notification->id,
                'channel' => $this->channel(),
                'phone_last4' => $this->phoneLast4($giver->phone),
            ]);

            return;
        }

        if ($mode !== 'live') {
            $this->markFailed(
                $notification,
                $this->channel(),
                "WHATSAPP_MODE no válido: {$mode}."
            );

            throw new WhatsAppConfigurationException(
                'WHATSAPP_MODE debe ser "simulation" o "live".'
            );
        }

        try {
            $this->ensureConfigured();
        } catch (WhatsAppConfigurationException $exception) {
            $this->markFailed($notification, $this->channel(), $exception->getMessage());

            throw $exception;
        }

        // El mensaje va al teléfono del dador, no al del receptor.
        $payload = $this->templatePayload($notification, $giver->phone);
        $url = $this->messagesUrl();

        try {
            $response = Http::withToken(config('services.whatsapp.token'))
                ->acceptJson()
                ->timeout(15)
                ->post($url, $payload);
        } catch (ConnectionException $exception) {
            $this->markFailed(
                $notification,
                $this->channel(),
                'No se pudo conectar con WhatsApp (Meta).'
            );

            throw new WhatsAppApiException(
                'No se pudo conectar con WhatsApp (Meta).',
                retryable: true,
                previous: $exception,
            );
        }

        if ($response->successful()) {
            $messageId = $response->json('messages.0.id');

            if (! is_string($messageId) || $messageId === '') {
                $this->markFailed(
                    $notification,
                    $this->channel(),
                    'WhatsApp respondió sin identificador de mensaje.'
                );

                throw new WhatsAppApiException(
                    'WhatsApp respondió sin identificador de mensaje.',
                    retryable: true,
                );
            }

            $notification->forceFill([
                'channel' => $this->channel(),
                'status' => NotificationStatus::Sent,
                'provider_message_id' => $messageId,
                'error_message' => null,
                'sent_at' => now(),
            ])->save();

            Log::info('WhatsApp message accepted by Meta', [
                'notification_id' => $notification->id,
                'channel' => $this->channel(),
                'provider_message_id' => $messageId,
                'phone_last4' => $this->phoneLast4($giver->phone),
            ]);

            return;
        }

        [$message, $retryable] = $this->describeError($response);

        $this->markFailed($notification, $this->channel(), $message);

        throw new WhatsAppApiException($message, retryable: $retryable);
    }

    private function ensureConfigured(): void
    {
        $missing = [];

        foreach (['token', 'phone_number_id', 'template_name'] as $key) {
            if (blank(config("services.whatsapp.{$key}"))) {
                $missing[] = $key;
            }
        }

        if ($missing !== []) {
            throw new WhatsAppConfigurationException(
                'Configuración de WhatsApp incompleta: faltan '.implode(', ', $missing).'.'
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function templatePayload(Notification $notification, string $giverPhone): array
    {
        $giver = $notification->participant;
        $receiver = $notification->assignment->receiverParticipant;
        $draw = $notification->draw;

        return [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $giverPhone,
            'type' => 'template',
            'template' => [
                'name' => config('services.whatsapp.template_name'),
                'language' => [
                    'code' => config('services.whatsapp.template_language', 'es'),
                ],
                'components' => [
                    [
                        'type' => 'body',
                        'parameters' => [
                            ['type' => 'text', 'text' => $this->firstName($giver->name)],
                            ['type' => 'text', 'text' => $this->firstName($receiver->name)],
                            ['type' => 'text', 'text' => $draw->name],
                        ],
                    ],
                ],
            ],
        ];
    }

    private function messagesUrl(): string
    {
        $version = config('services.whatsapp.graph_api_version', 'v27.0');
        $phoneNumberId = config('services.whatsapp.phone_number_id');

        return "https://graph.facebook.com/{$version}/{$phoneNumberId}/messages";
    }

    /**
     * @return array{0: string, 1: bool} mensaje legible y si es reintentable
     */
    private function describeError(mixed $response): array
    {
        $status = $response->status();
        $error = $response->json('error');
        $code = is_array($error) ? ($error['code'] ?? null) : null;
        $metaMessage = is_array($error) ? ($error['message'] ?? null) : null;
        $details = is_array($error['error_data'] ?? null)
            ? ($error['error_data']['details'] ?? null)
            : null;

        $message = trim(implode(' ', array_filter([
            is_string($metaMessage) ? $metaMessage : null,
            is_string($details) ? $details : null,
        ])));

        if ($message === '') {
            $message = "WhatsApp respondió HTTP {$status}.";
        }

        $retryable = $status === 429
            || $status >= 500
            || in_array($code, [130429, 131056, 80007, 4], true);

        return [$message, $retryable];
    }
}
