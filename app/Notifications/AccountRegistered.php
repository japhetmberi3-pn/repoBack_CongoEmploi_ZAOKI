<?php

namespace App\Notifications;

/** Confirmation d'inscription (en plus du lien de vérification de l'adresse e-mail). */
class AccountRegistered extends BaseNotification
{
    public function __construct(public bool $isRecruiter = false) {}

    protected function event(): string
    {
        return 'account_registered';
    }

    protected function title(): string
    {
        return 'Bienvenue sur ZAOKI';
    }

    protected function body(): string
    {
        return $this->isRecruiter
            ? 'Votre compte recruteur est créé. Prochaines étapes : créer la fiche de votre entreprise, déposer vos justificatifs (RCCM) pour la faire vérifier, puis choisir une formule pour publier vos offres.'
            : 'Votre compte candidat est créé. ZAOKI est gratuit pour les candidats : complétez votre profil et déposez votre CV pour postuler aux offres d\'emploi et de stage.';
    }

    protected function actionUrl(): ?string
    {
        return $this->frontend($this->isRecruiter ? 'recruteur' : 'candidat/profil');
    }
}
