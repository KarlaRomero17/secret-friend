<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

class ResetPasswordNotification extends ResetPassword
{
    public function toMail($notifiable): MailMessage
    {
        $baseUrl = rtrim((string) config('services.mobile.password_reset_deep_link', ''), '/');

        if ($baseUrl === '') {
            return parent::toMail($notifiable);
        }

        $separator = str_contains($baseUrl, '?') ? '&' : '?';
        $url = $baseUrl.$separator.http_build_query([
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ]);

        return (new MailMessage)
            ->subject('Restablece tu contraseña de Amigo Secreto')
            ->greeting('Hola,')
            ->line('Recibimos una solicitud para restablecer la contraseña de tu cuenta de Amigo Secreto.')
            ->action('Restablecer contraseña', $url)
            ->line(sprintf(
                'Este enlace caduca en %d minutos.',
                (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60)
            ))
            ->line('Si no solicitaste este cambio, puedes ignorar este correo: tu contraseña no se modificará.');
    }
}
