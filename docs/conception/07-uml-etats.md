# UML — Diagrammes d'états-transitions

Chaque objet à cycle de vie a son diagramme. Les transitions sont celles autorisées par le code (`app/Enums/*Status.php` et les services) : toute autre transition est refusée par le serveur avec une erreur 422.

> **Limite actuelle :** seuls les workflows de l'**offre** et de la **candidature** sont verrouillés par le serveur. Pour la vérification d'entreprise, le justificatif, l'entretien et le signalement, les diagrammes montrent les chemins prévus, mais un modérateur ou un recruteur peut aujourd'hui choisir n'importe quel statut autorisé par la route (par exemple rouvrir un signalement résolu). Verrouiller ces quatre workflows comme les deux premiers est une amélioration à prévoir.

## Offre d'emploi (`JobOfferStatus`)

```mermaid
stateDiagram-v2
    [*] --> draft : le recruteur crée
    draft --> pending : soumettre [entreprise vérifiée ou dérogation, quota disponible]
    draft --> closed : clôturer
    draft --> [*] : supprimée [aucune candidature] ou purgée après 90 j d'inactivité
    pending --> published : valider (modérateur)
    pending --> rejected : rejeter (modérateur, motif)
    pending --> draft : renvoyer en brouillon (modérateur)
    published --> suspended : suspendre (modérateur, motif)
    published --> expired : date de clôture dépassée (cron, 15 min)
    published --> closed : clôturer
    rejected --> pending : resoumettre après correction
    rejected --> draft : modérateur
    suspended --> published : rétablir (modérateur)
    suspended --> draft : modérateur
    suspended --> closed : clôturer
    expired --> pending : resoumettre avec une nouvelle date
    expired --> draft
    expired --> closed : clôturer
    closed --> [*]

    note right of published
        Seul état visible publiquement.
        Relance du recruteur 3 jours avant expiration.
    end note
```

## Candidature (`ApplicationStatus`)

```mermaid
stateDiagram-v2
    [*] --> received : le candidat postule [offre ouverte, CV, pas de doublon]
    received --> reviewing
    received --> shortlisted
    reviewing --> shortlisted
    reviewing --> interview
    shortlisted --> interview
    shortlisted --> accepted
    interview --> accepted
    interview --> shortlisted
    received --> rejected
    reviewing --> rejected
    shortlisted --> rejected
    interview --> rejected

    received --> withdrawn : le candidat retire
    reviewing --> withdrawn : le candidat retire
    shortlisted --> withdrawn : le candidat retire
    interview --> withdrawn : le candidat retire

    accepted --> [*]
    rejected --> [*]
    withdrawn --> [*]
```

États finaux : `accepted`, `rejected`, `withdrawn`. Proposer un entretien fait passer automatiquement la candidature à `interview` quand la transition est permise.

## Entretien (`InterviewStatus`)

```mermaid
stateDiagram-v2
    [*] --> proposed : le recruteur propose
    proposed --> confirmed : le candidat confirme
    proposed --> reschedule_requested : le candidat demande un autre créneau
    reschedule_requested --> proposed : le recruteur reprogramme
    confirmed --> proposed : le recruteur reprogramme
    proposed --> cancelled : le recruteur annule (motif), ou date passée sans réponse (cron)
    confirmed --> cancelled : le recruteur annule (motif)
    reschedule_requested --> cancelled : le recruteur annule (motif)
    proposed --> declined : le candidat décline (commentaire)
    confirmed --> declined : le candidat décline (commentaire)
    reschedule_requested --> declined : le candidat décline (commentaire)
    confirmed --> completed : le recruteur marque terminé
    cancelled --> [*]
    declined --> [*]
    completed --> [*]

    note right of proposed
        Relance du candidat après 48 h sans réponse.
    end note
    note right of confirmed
        Rappel au candidat et aux recruteurs
        24 h avant (cron, toutes les 30 min).
    end note
```

## Vérification d'entreprise (`CompanyVerificationStatus`)

```mermaid
stateDiagram-v2
    [*] --> unverified : création
    unverified --> pending : premier justificatif déposé
    rejected --> pending : nouveau justificatif déposé
    pending --> verified : modérateur [≥ 1 justificatif approuvé]
    pending --> rejected : modérateur (motif)
    verified --> suspended : modérateur (motif)
    suspended --> verified : modérateur
    verified --> pending : modérateur (nouvel examen)
```

## Justificatif (`CompanyDocumentStatus`)

```mermaid
stateDiagram-v2
    [*] --> pending : dépôt
    pending --> approved : modérateur
    pending --> rejected : modérateur (motif)
    pending --> to_renew : modérateur, ou date de validité dépassée (cron)
    approved --> to_renew : date de validité dépassée (cron, chaque nuit)
    approved --> rejected : modérateur
```

## Signalement (`ReportStatus`)

```mermaid
stateDiagram-v2
    [*] --> new : un utilisateur signale
    new --> in_progress : un modérateur le prend en charge
    in_progress --> resolved : décision + note
    in_progress --> rejected : sans suite + note
    new --> resolved : décision + note
    new --> rejected : sans suite + note
    resolved --> [*]
    rejected --> [*]

    note right of resolved
        Sanction possible : suspendre ou clôturer l'offre,
        suspendre l'entreprise, suspendre le compte.
        L'auteur du signalement est prévenu.
    end note
```

À partir de 3 signalements ouverts d'utilisateurs distincts, une offre publiée passe automatiquement à `suspended` (RG28) ; elle revient à `published` si tous ses signalements sont rejetés.

## Abonnement (`SubscriptionStatus`)

```mermaid
stateDiagram-v2
    [*] --> pending : le recruteur choisit une formule (facture émise)
    [*] --> active : activation directe par l'administrateur
    pending --> active : paiement constaté (facture payée)
    pending --> cancelled : demande ou facture annulée
    active --> cancelled : annulé (motif) ou remplacé par une autre formule
    active --> expired : date de fin atteinte (cron, toutes les heures)
    cancelled --> [*]
    expired --> [*]

    note right of active
        Renouvellement de la même formule :
        nouvel abonnement qui démarre à la fin
        de la période en cours. Relance 7 jours avant.
    end note
```

## Facture (`InvoiceStatus`)

```mermaid
stateDiagram-v2
    [*] --> pending : émise (demande du recruteur, activation ou renouvellement)
    pending --> paid : paiement constaté (Mobile Money, virement, espèces)
    pending --> cancelled : annulée (motif) — l'abonnement en attente est annulé
    paid --> refunded : remboursement (hors API en V1)
    paid --> [*]
    cancelled --> [*]
    refunded --> [*]
```
