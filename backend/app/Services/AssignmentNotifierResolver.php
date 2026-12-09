<?php

namespace App\Services;

use App\Contracts\AssignmentNotifier;
use App\Exceptions\AssignmentDeliveryException;
use Illuminate\Contracts\Container\Container;

/**
 * Elige el canal de entrega según ASSIGNMENT_CHANNEL.
 *
 * Valores válidos: «whatsapp» y «sms». La simulación no es un canal:
 * se controla dentro de cada driver (WHATSAPP_MODE / SMS_GATEWAY_MODE).
 * Un valor desconocido es un error de configuración visible, nunca un
 * envío silencioso por el canal equivocado.
 */
class AssignmentNotifierResolver
{
    public function __construct(private readonly Container $container) {}

    public function resolve(): AssignmentNotifier
    {
        return match ($this->configuredChannel()) {
            'whatsapp' => $this->container->make(WhatsAppService::class),
            'sms' => $this->container->make(AndroidSmsService::class),
            default => throw new AssignmentDeliveryException(
                'ASSIGNMENT_CHANNEL debe ser "whatsapp" o "sms".'
            ),
        };
    }

    public function channel(): string
    {
        $channel = $this->configuredChannel();

        if (! in_array($channel, ['whatsapp', 'sms'], true)) {
            throw new AssignmentDeliveryException(
                'ASSIGNMENT_CHANNEL debe ser "whatsapp" o "sms".'
            );
        }

        return $channel;
    }

    private function configuredChannel(): string
    {
        return (string) config('services.assignment.channel', 'sms');
    }
}
