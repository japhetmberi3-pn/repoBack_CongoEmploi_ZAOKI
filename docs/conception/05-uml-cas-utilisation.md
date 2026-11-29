# UML — Diagramme de cas d'utilisation

Cinq acteurs humains et un acteur système (le planificateur) utilisent la plateforme. Les droits s'empilent : un candidat fait tout ce que fait un visiteur, un administrateur tout ce que fait un modérateur.

```mermaid
flowchart LR
    V((Visiteur))
    C((Candidat))
    R((Recruteur))
    M((Modérateur))
    A((Administrateur))
    S([Planificateur<br/>cron])

    C -. hérite .-> V
    A -. hérite .-> M

    subgraph Plateforme["ZAOKI — API v1"]
        direction TB
        UC1[Rechercher et consulter des offres]
        UC2[Consulter une fiche entreprise]
        UC3[Créer un compte / se connecter]
        UC4[Gérer son profil et ses compétences]
        UC5[Déposer et gérer ses CV]
        UC6[Postuler à une offre]
        UC7[Suivre et retirer ses candidatures]
        UC8[Répondre à une invitation d'entretien]
        UC9[Sauvegarder des offres]
        UC10[Signaler une offre, une entreprise ou un utilisateur]
        UC11[Créer et gérer une entreprise et ses membres]
        UC12[Déposer des justificatifs]
        UC13[Créer, soumettre et clôturer des offres]
        UC14[Traiter les candidatures reçues]
        UC15[Proposer des entretiens]
        UC16[Rechercher des profils]
        UC17[Modérer les offres]
        UC18[Vérifier les entreprises et justificatifs]
        UC19[Traiter les signalements]
        UC20[Consulter les statistiques]
        UC21[Gérer les utilisateurs et les rôles]
        UC22[Gérer plans et abonnements]
        UC23[Gérer référentiels et paramètres]
        UC24[Consulter le journal d'audit]
        UC25[Accorder une dérogation de publication]
        UC26[Expirer offres et abonnements]
        UC27[Relancer et nettoyer]
        UC28[Choisir une formule, payer, consulter ses factures]
        UC29[Encaisser les factures, renouveler]
        UC30[Gérer son compte et exporter ses données]
        UC31[Reporter ou annuler un entretien / le décliner]
        UC32[Anonymiser les comptes supprimés, sauvegarder la base]
    end

    V --- UC1 & UC2 & UC3
    C --- UC4 & UC5 & UC6 & UC7 & UC8 & UC9 & UC10 & UC30 & UC31
    R --- UC11 & UC12 & UC13 & UC14 & UC15 & UC16 & UC10 & UC28 & UC30 & UC31
    M --- UC17 & UC18 & UC19 & UC20
    A --- UC21 & UC22 & UC23 & UC24 & UC25 & UC29
    S --- UC26 & UC27 & UC32

    UC6 -. «include» .-> UC5
    UC15 -. «extend» .-> UC14
    UC13 -. «include» .-> UC12
    UC13 -. «include» .-> UC28
```

| Relation | Sens |
| --- | --- |
| Postuler «include» Déposer un CV | Une candidature exige un CV (RG14). |
| Soumettre une offre «include» Justificatifs | La soumission exige une entreprise vérifiée, donc des justificatifs approuvés (RG9, RG10). |
| Proposer un entretien «extend» Traiter les candidatures | L'entretien est une étape facultative du traitement. |
| Soumettre une offre «include» Choisir une formule | Sans formule active, aucune offre ne peut être soumise (RG12, RG23). |

Correspondance avec l'API : chaque cas d'utilisation correspond aux routes décrites dans le guide d'intégration et dans `routes/api.php` (préfixes `/candidate`, `/recruiter`, `/admin`).
