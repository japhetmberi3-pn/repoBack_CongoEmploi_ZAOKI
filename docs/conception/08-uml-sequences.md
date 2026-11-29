# UML — Diagrammes de séquence

Les quatre scénarios les plus importants, tels qu'ils s'exécutent dans le code.

## 1. Un candidat postule à une offre

```mermaid
sequenceDiagram
    autonumber
    actor C as Candidat
    participant F as Frontend
    participant API as ApplicationController
    participant S as ApplicationService
    participant DB as MySQL
    participant FS as Stockage privé
    participant Q as File d'attente
    actor R as Recruteurs

    C->>F: Clique « Postuler »
    F->>API: POST /candidate/applications {job_offer_id, resume_id?, cover_message?}
    API->>API: Form Request : validation des champs
    API->>S: apply(profil, offre, cv, message)
    S->>S: Offre publiée et non expirée ? CV présent ?
    alt Offre fermée ou pas de CV
        S-->>F: 422 {errors: job_offer_id | resume_id}
    else Offre ouverte
        S->>DB: BEGIN + SELECT … FOR UPDATE (verrou sur l'offre)
        S->>DB: Candidature déjà existante ?
        alt Doublon
            S-->>F: 422 « Vous avez déjà postulé »
        else Nouvelle candidature
            S->>FS: Copie figée du CV
            S->>DB: INSERT applications (status = received)
            S->>DB: INSERT application_status_histories
            S->>DB: COMMIT
            S->>Q: Notification ApplicationReceived
            S-->>F: 201 {data: candidature}
            Q-->>R: Notification interne + e-mail
        end
    end
    Note over DB: La contrainte UNIQUE (job_offer_id, candidate_profile_id)<br/>bloque aussi un doublon envoyé au même instant.
```

## 2. Publication d'une offre

```mermaid
sequenceDiagram
    autonumber
    actor R as Recruteur
    participant API as API
    participant S as JobOfferService
    participant DB as MySQL
    actor M as Modérateur

    R->>API: POST /recruiter/jobs
    API->>S: create() → statut draft + historique
    R->>API: POST /recruiter/jobs/{id}/submit
    API->>S: submit()
    S->>S: canPublish() ? quota du plan ? date future ?
    alt Entreprise non vérifiée ou quota atteint
        S-->>R: 422 {errors: company | quota}
    else Conditions remplies
        S->>DB: status = pending + historique
        M->>API: GET /admin/jobs (file de modération)
        M->>API: PATCH /admin/jobs/{id}/moderation {status: published}
        API->>S: moderate()
        S->>DB: status = published, published_at, expires_at selon le plan
        S->>DB: Historique + journal d'audit
        S-->>R: Notification JobOfferModerated
    end
```

## 3. Vérification d'une entreprise

```mermaid
sequenceDiagram
    autonumber
    actor R as Recruteur
    participant API as API
    participant CS as CompanyService
    participant DB as MySQL
    actor M as Modérateur

    R->>API: POST /companies {raison sociale…}
    API->>CS: create() → owner + rôle recruiter
    R->>API: POST /companies/{id}/documents (fichier RCCM)
    API->>CS: uploadDocument()
    CS->>DB: Document pending + entreprise unverified → pending
    M->>API: PATCH /admin/company-documents/{id} {status: approved}
    M->>API: PATCH /admin/companies/{id}/verification {status: verified, reason}
    API->>CS: decideVerification()
    CS->>CS: Au moins un justificatif approuvé ?
    CS->>DB: Statut verified + company_verifications + audit_logs
    CS-->>R: Notification CompanyVerificationDecided
```

## 4. Tâches automatiques (cron)

```mermaid
sequenceDiagram
    autonumber
    participant Cron as crontab (chaque minute)
    participant Sch as Planificateur Laravel
    participant A as AutomationService
    participant DB as MySQL
    participant Q as File d'attente

    Cron->>Sch: php artisan schedule:run
    Sch->>Sch: Quelles tâches sont dues maintenant ?
    Sch->>A: ex. remindUnansweredInterviews()
    A->>DB: Entretiens proposed, sans réponse depuis 48 h, non relancés
    loop Chaque entretien trouvé
        A->>Q: Notification InterviewReminder au candidat
        A->>DB: reminded_at = maintenant (sans toucher updated_at)
    end
    Note over A,DB: L'horodatage garantit une seule relance ;<br/>il est remis à zéro si l'entretien est reprogrammé.
```
