<?php

namespace App\Notifications;

class IncompleteProfileReminder extends BaseNotification
{
    protected function event(): string
    {
        return 'profile_reminder';
    }

    protected function title(): string
    {
        return 'Complétez votre profil pour postuler';
    }

    protected function body(): string
    {
        return 'Vous n’avez pas encore déposé de CV. Ajoutez-le pour pouvoir postuler aux offres en un clic.';
    }

    protected function actionUrl(): ?string
    {
        return $this->frontend('candidat/profil');
    }
}
