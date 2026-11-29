# MCD — Modèle conceptuel des données

Le MCD décrit les entités et leurs associations, indépendamment de MySQL. Les cardinalités Merise (min,max) se lisent depuis l'entité : « un utilisateur possède **(0,n)** rôles ». Elles découlent des [règles de gestion](01-regles-de-gestion.md).

## Schéma

Notation de Mermaid (pattes d'oie) : `||` = exactement 1, `o|` = 0 ou 1, `}o` = 0 à n, `}|` = 1 à n. Seuls les identifiants et les attributs principaux sont affichés.

```mermaid
erDiagram
    UTILISATEUR }o--o{ ROLE : "posséder"
    ROLE }o--o{ PERMISSION : "accorder"
    UTILISATEUR ||--o| PROFIL_CANDIDAT : "avoir"
    PROFIL_CANDIDAT ||--o{ FORMATION : "suivre"
    PROFIL_CANDIDAT ||--o{ EXPERIENCE : "exercer"
    PROFIL_CANDIDAT ||--o{ LANGUE : "parler"
    PROFIL_CANDIDAT ||--o{ CERTIFICATION : "obtenir"
    PROFIL_CANDIDAT }o--o{ COMPETENCE : "maîtriser"
    PROFIL_CANDIDAT ||--o{ CV : "déposer"
    VILLE }o--o| DEPARTEMENT : "appartenir"
    PROFIL_CANDIDAT }o--o| VILLE : "habiter"

    UTILISATEUR }|--o{ ENTREPRISE : "être membre"
    ENTREPRISE }o--o| SECTEUR : "relever de"
    ENTREPRISE }o--o| VILLE : "être située"
    ENTREPRISE ||--o{ JUSTIFICATIF : "fournir"
    ENTREPRISE ||--o{ DECISION_VERIFICATION : "faire l'objet"

    ENTREPRISE ||--o{ OFFRE : "publier"
    UTILISATEUR |o--o{ OFFRE : "rédiger"
    OFFRE }o--o{ COMPETENCE : "exiger"
    OFFRE ||--o{ HISTORIQUE_OFFRE : "tracer"
    UTILISATEUR }o--o{ OFFRE : "sauvegarder"

    PROFIL_CANDIDAT ||--o{ CANDIDATURE : "postuler"
    OFFRE ||--o{ CANDIDATURE : "recevoir"
    CV |o--o{ CANDIDATURE : "accompagner"
    CANDIDATURE ||--|{ HISTORIQUE_CANDIDATURE : "historiser"
    CANDIDATURE ||--o{ ENTRETIEN : "planifier"

    UTILISATEUR ||--o{ NOTIFICATION : "recevoir"
    UTILISATEUR |o--o{ SIGNALEMENT : "émettre"
    SIGNALEMENT ||--o{ ACTION_SIGNALEMENT : "traiter"
    PLAN ||--o{ ABONNEMENT : "définir"
    ENTREPRISE ||--o{ ABONNEMENT : "souscrire"
    ABONNEMENT ||--o{ HISTORIQUE_ABONNEMENT : "tracer"
    ABONNEMENT ||--o{ FACTURE : "facturer"
    ENTREPRISE ||--o{ FACTURE : "recevoir"
    UTILISATEUR |o--o{ JOURNAL_AUDIT : "effectuer"

    UTILISATEUR {
        int id PK
        string email
        string status
    }
    PROFIL_CANDIDAT {
        int id PK
        string nom
        string visibilite
        bool consentement_contact
    }
    ENTREPRISE {
        int id PK
        string raison_sociale
        string statut_verification
        bool derogation
    }
    OFFRE {
        int id PK
        string titre
        string slug
        string type
        string statut
        date expiration
    }
    CANDIDATURE {
        int id PK
        string statut
        text message
    }
    ENTRETIEN {
        int id PK
        datetime date
        string mode
        string statut
    }
    SIGNALEMENT {
        int id PK
        string categorie
        string statut
    }
    PLAN {
        int id PK
        string nom
        int offres_actives_max
    }
    ABONNEMENT {
        int id PK
        string statut
        date debut
        date fin
        bool renouvellement
    }
    FACTURE {
        int id PK
        string numero UK
        int montant
        string statut
        date emise_le
        date payee_le
    }
```

## Associations et cardinalités Merise

| Association | Entité A (card.) | Entité B (card.) | Attributs portés | Règle |
| --- | --- | --- | --- | --- |
| Posséder | UTILISATEUR (0,n) | ROLE (0,n) | date d'attribution, attribué par | RG1 |
| Accorder | ROLE (0,n) | PERMISSION (0,n) | — | RG1 |
| Avoir | UTILISATEUR (0,1) | PROFIL_CANDIDAT (1,1) | — | RG2 |
| Suivre / Exercer / Parler / Obtenir | PROFIL_CANDIDAT (0,n) | FORMATION, EXPERIENCE, LANGUE, CERTIFICATION (1,1) | — | RG3 |
| Maîtriser | PROFIL_CANDIDAT (0,n) | COMPETENCE (0,n) | niveau | RG3 |
| Déposer | PROFIL_CANDIDAT (0,n) | CV (1,1) | — | RG3 |
| Habiter | PROFIL_CANDIDAT (0,1) | VILLE (0,n) | — | — |
| Appartenir | VILLE (0,1) | DEPARTEMENT (0,n) | — | — |
| Être membre | UTILISATEUR (0,n) | ENTREPRISE (1,n) | rôle interne, statut, invité par | RG6, RG7 |
| Relever de / Être située | ENTREPRISE (0,1) | SECTEUR, VILLE (0,n) | — | — |
| Fournir | ENTREPRISE (0,n) | JUSTIFICATIF (1,1) | — | RG8 |
| Faire l'objet | ENTREPRISE (0,n) | DECISION_VERIFICATION (1,1) | — | RG9 |
| Publier | ENTREPRISE (0,n) | OFFRE (1,1) | — | RG10 |
| Rédiger | UTILISATEUR (0,n) | OFFRE (0,1) | — | RG7 |
| Exiger | OFFRE (0,n) | COMPETENCE (0,n) | obligatoire ou non | — |
| Tracer (offre) | OFFRE (0,n) | HISTORIQUE_OFFRE (1,1) | — | RG11 |
| Sauvegarder | UTILISATEUR (0,n) | OFFRE (0,n) | date | — |
| Postuler | PROFIL_CANDIDAT (0,n) | CANDIDATURE (1,1) | — | RG14 |
| Recevoir (candidature) | OFFRE (0,n) | CANDIDATURE (1,1) | — | RG14 |
| Accompagner | CV (0,n) | CANDIDATURE (0,1) | — | RG21 |
| Historiser | CANDIDATURE (1,n) | HISTORIQUE_CANDIDATURE (1,1) | — | RG15 |
| Planifier | CANDIDATURE (0,n) | ENTRETIEN (1,1) | — | RG17 |
| Recevoir (notification) | UTILISATEUR (0,n) | NOTIFICATION (1,1) | — | — |
| Émettre | UTILISATEUR (0,n) | SIGNALEMENT (0,1) | — | RG18 |
| Viser | SIGNALEMENT (1,1) | OFFRE, ENTREPRISE ou UTILISATEUR (0,n) | — | RG18 |
| Traiter | SIGNALEMENT (0,n) | ACTION_SIGNALEMENT (1,1) | — | RG18 |
| Souscrire | ENTREPRISE (0,n) | ABONNEMENT (1,1) | — | RG19 |
| Définir | PLAN (0,n) | ABONNEMENT (1,1) | — | RG19 |
| Facturer | ABONNEMENT (0,n) | FACTURE (0,1) | — | RG25, RG27 |
| Recevoir (facture) | ENTREPRISE (0,n) | FACTURE (1,1) | — | RG27 |
| Effectuer | UTILISATEUR (0,n) | JOURNAL_AUDIT (0,1) | — | RG20 |

**Remarques de conception**

- **CANDIDATURE est une entité**, et non une association porteuse entre PROFIL_CANDIDAT et OFFRE : elle a sa propre vie (statut, historique, entretiens). La règle « une seule candidature par couple profil–offre » (RG14) devient une contrainte d'unicité dans le MPD.
- **Viser** est une association polymorphe : un signalement porte sur un seul élément, qui peut être une offre, une entreprise ou un utilisateur. Le MLD la traduit par le couple (`reportable_type`, `reportable_id`).
- Les cardinalités minimales à 0 côté UTILISATEUR (Rédiger, Émettre, Effectuer) gardent l'historique quand un compte est supprimé : la clé étrangère passe à NULL.
- Passage au MLD : une association (0,n)–(0,n) ou (1,n)–(0,n) devient une table (`role_user`, `permission_role`, `company_users`, `candidate_skills`, `job_skills`, `saved_job_offers`) ; une association (x,1) devient une clé étrangère du côté (1,1) ou (0,1).
