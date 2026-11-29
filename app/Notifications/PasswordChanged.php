<?php

namespace App\Notifications;

/** Alerte de sécurité : le mot de passe vient d'être modifié. */
class PasswordChanged extends BaseNotification
{
    protected function event(): string
    {
        return 'security_alert';
    }

    protected function title(): string
    {
        return 'Votre mot de passe a été modifié';
    }

    protected function body(): string
    {
        return "Le mot de passe de votre compte ZAOKI vient d'être modifié et vos autres sessions ont été fermées. Si vous n'êtes pas à l'origine de ce changement, réinitialisez votre mot de passe et contactez le support.";
    }

    /** Alerte de sécurité : toujours envoyée par e-mail, quelles que soient les préférences. */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }
}
