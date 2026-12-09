<?php

namespace App\Services;

use App\Contracts\AssignmentNotifier;
use App\Enums\NotificationStatus;
use App\Exceptions\SmsGatewayConfigurationException;
use App\Exceptions\SmsGatewayException;
use App\Models\Notification;
use App\Services\Concerns\HandlesNotificationDelivery;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Envía la asignación como SMS normal a través de un teléfono Android
 * propio que actúa como pasarela HTTP en la red local (sms-bridge/).
 *
 * El mensaje llega al teléfono del dador (notification.participant) y
 * le revela en privado quién es su amigo secreto. Nunca se expone al
 * organizador y nunca se registran teléfono completo ni mensaje.
 */
class AndroidSmsService implements AssignmentNotifier
{
    use HandlesNotificationDelivery;

    /** Máximo razonable para un SMS (con posibles segmentos); ver docs/sms-android-gateway.md. */
    public const MAX_MESSAGE_LENGTH = 320;

    public function channel(): string
    {
        return 'sms';
    }

    /**
     * @throws SmsGatewayException en caso de fallo de entrega; la
     *                             notificación queda marcada como Failed antes de lanzar.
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

            throw new SmsGatewayConfigurationException(
                'La notificación no tiene una asignación válida.'
            );
        }

        [$giver, $receiver, $draw] = $parts;

        $mode = config('services.sms_gateway.mode', 'simulation');

        $notification->attempts += 1;
        $notification->save();

        if ($mode === 'simulation') {
            $this->markSimulated($notification, $this->channel());

            Log::info('SMS notification simulated', [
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
                "SMS_GATEWAY_MODE no válido: {$mode}."
            );

            throw new SmsGatewayConfigurationException(
                'SMS_GATEWAY_MODE debe ser "simulation" o "live".'
            );
        }

        $message = $this->buildMessage($giver->name, $receiver->name, $draw->name);

        if (mb_strlen($message) > self::MAX_MESSAGE_LENGTH) {
            $error = 'El mensaje SMS supera los '.self::MAX_MESSAGE_LENGTH.' caracteres permitidos; '
                .'acorta el nombre del evento o los nombres de los participantes.';

            $this->markFailed($notification, $this->channel(), $error);

            throw new SmsGatewayException($error, retryable: false);
        }

        try {
            $this->ensureConfigured();
        } catch (SmsGatewayConfigurationException $exception) {
            $this->markFailed($notification, $this->channel(), $exception->getMessage());

            throw $exception;
        }

        $payload = [
            'to' => $giver->phone,
            'message' => $message,
            'notification_id' => $notification->id,
            'idempotency_key' => 'notification-'.$notification->id,
        ];

        try {
            $response = Http::withToken((string) config('services.sms_gateway.token'))
                ->acceptJson()
                ->timeout($this->httpTimeout())
                ->post((string) config('services.sms_gateway.url'), $payload);
        } catch (ConnectionException $exception) {
            $this->markFailed(
                $notification,
                $this->channel(),
                'No se pudo conectar con la pasarela SMS.'
            );

            throw new SmsGatewayException(
                'No se pudo conectar con la pasarela SMS.',
                retryable: true,
                previous: $exception,
            );
        }

        if ($response->successful()) {
            $providerMessageId = $response->json('provider_message_id');

            if (! is_string($providerMessageId) || $providerMessageId === '') {
                $this->markFailed(
                    $notification,
                    $this->channel(),
                    'La pasarela SMS respondió sin identificador de mensaje.'
                );

                throw new SmsGatewayException(
                    'La pasarela SMS respondió sin identificador de mensaje.',
                    retryable: true,
                );
            }

            $notification->forceFill([
                'channel' => $this->channel(),
                'status' => NotificationStatus::Sent,
                'provider_message_id' => $providerMessageId,
                'error_message' => null,
                'sent_at' => now(),
                'delivered_at' => null,
                'read_at' => null,
            ])->save();

            Log::info('SMS message accepted by gateway', [
                'notification_id' => $notification->id,
                'channel' => $this->channel(),
                'provider_message_id' => $providerMessageId,
                'phone_last4' => $this->phoneLast4($giver->phone),
            ]);

            return;
        }

        [$errorMessage, $retryable] = $this->describeError($response);

        $this->markFailed($notification, $this->channel(), $errorMessage);

        throw new SmsGatewayException($errorMessage, retryable: $retryable);
    }

    public function buildMessage(string $giverName, string $receiverName, string $drawName): string
    {
        return 'Hola '.$this->firstName($giverName)
            .': tu amigo secreto en '.$drawName
            .' es '.$this->firstName($receiverName)
            .'. Que sea un secreto.';
    }

    private function ensureConfigured(): void
    {
        $missing = [];

        foreach (['url', 'token'] as $key) {
            if (blank(config("services.sms_gateway.{$key}"))) {
                $missing[] = $key;
            }
        }

        if ($missing !== []) {
            throw new SmsGatewayConfigurationException(
                'Configuración de la pasarela SMS incompleta: faltan '.implode(', ', $missing).'.'
            );
        }
    }

    /**
     * Timeout HTTP siempre por debajo del timeout del job (90 s).
     */
    private function httpTimeout(): int
    {
        $configured = (int) config('services.sms_gateway.timeout_seconds', 30);

        return max(1, min($configured, 60));
    }

    /**
     * @return array{0: string, 1: bool} mensaje legible y si es reintentable
     */
    private function describeError(mixed $response): array
    {
        $status = $response->status();

        $message = $response->json('error') ?? $response->json('message');
        $message = is_string($message) && $message !== ''
            ? $message
            : "La pasarela SMS respondió HTTP {$status}.";

        $retryable = $status === 429 || $status >= 500;

        return [Str::limit($message, 1000, ''), $retryable];
    }
}
