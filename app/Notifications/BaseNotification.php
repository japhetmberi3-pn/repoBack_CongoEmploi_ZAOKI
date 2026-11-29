<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Couche de notification extensible : base de données (interne) + e-mail.
 * D'autres canaux (SMS, WhatsApp Business…) pourront être ajoutés dans via()
 * lorsqu'un fournisseur sera choisi. Les messages évitent d'exposer des
 * données personnelles inutiles.
 */
abstract class BaseNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** Identifiant de l'événement, utilisé pour les préférences utilisateur. */
    abstract protected function event(): string;

    abstract protected function title(): string;

    abstract protected function body(): string;

    protected function actionUrl(): ?string
    {
        return null;
    }

    protected function payload(): array
    {
        return [];
    }

    public function via(object $notifiable): array
    {
        $channels = ['database'];

        if (method_exists($notifiable, 'wantsNotification') && $notifiable->wantsNotification('mail', $this->event())) {
            $channels[] = 'mail';
        }

        return $channels;
    }

    public function toArray(object $notifiable): array
    {
        return [
            'event' => $this->event(),
            'title' => $this->title(),
            'body' => $this->body(),
            'action_url' => $this->actionUrl(),
            ...$this->payload(),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject($this->title().' — ZAOKI')
            ->greeting('Bonjour,')
            ->line($this->body());

        if ($url = $this->actionUrl()) {
            $mail->action('Voir sur ZAOKI', $url);
        }

        return $mail->salutation("L'équipe ZAOKI");
    }

    protected function frontend(string $path): string
    {
        return rtrim(config('app.frontend_url'), '/').'/'.ltrim($path, '/');
    }
}
