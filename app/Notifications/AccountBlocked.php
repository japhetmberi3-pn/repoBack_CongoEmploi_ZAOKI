<?php

namespace App\Notifications;

/** Alerte de sécurité : compte bloqué après trop de tentatives de connexion. */
class AccountBlocked extends BaseNotification
{
    protected function event(): string
    {
        return 'security_alert';
    }

    protected function title(): string
    {
        return 'Votre compte est bloqué';
    }

    protected function body(): string
    {
        return "Votre compte ZAOKI a été bloqué après plusieurs tentatives de connexion avec un mauvais mot de passe. Pour le débloquer, utilisez « Mot de passe oublié » et choisissez un nouveau mot de passe. Si ce n'était pas vous, quelqu'un a peut-être essayé d'accéder à votre compte.";
    }

    protected function actionUrl(): ?string
    {
        return $this->frontend('mot-de-passe-oublie');
    }

    /** Alerte de sécurité : toujours envoyée par e-mail, quelles que soient les préférences. */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }
}
