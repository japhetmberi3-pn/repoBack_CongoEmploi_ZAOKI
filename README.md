# ZAOKI — Backend (API REST v1)

API Laravel de la plateforme **ZAOKI** (anciennement « Congo Emploi ») : plateforme professionnelle de recrutement et de
recherche d'emplois et de stages au Congo-Brazzaville, gratuite pour les candidats, payante et abordable pour les recruteurs.
Ce dépôt couvre **uniquement le backend** (cf. cahier des charges backend v1.0, complété par le rapport de mise à jour ZAOKI).

> **Nom à confirmer :** « ZAOKI » doit encore être vérifié auprès de l'OAPI et de la DANPI avant son adoption juridique.
> Bases de données : `zaoki` et `zaoki_test` (compte dédié `zaoki_app`). Le nom du dossier du dépôt est inchangé.

- Laravel 13 · PHP 8.3+ · MySQL/MariaDB · Laravel Sanctum (jetons Bearer)
- Toutes les routes sont préfixées par `/api/v1` et renvoient du JSON.

## Installation locale (XAMPP)

```bash
composer install
cp .env.example .env          # puis ajuster DB_* si besoin
php artisan key:generate

# Base de données (le MySQL de XAMPP écoute sur le port 3307)
/opt/lampp/bin/mysql -h 127.0.0.1 -P 3307 -u root \
  -e "CREATE DATABASE zaoki CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
      CREATE DATABASE zaoki_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

php artisan migrate --seed    # tables + rôles, référentiels, plans, admin (+ démo en local)
php artisan serve             # http://127.0.0.1:8000/api/v1/jobs
php artisan queue:work        # e-mails et notifications (file d'attente « database »)
php artisan schedule:work     # tâches planifiées, si le cron n'est pas installé (voir plus bas)
```

Comptes créés par les seeders :

| Compte | Identifiants |
|---|---|
| Administrateur | `admin@zaoki.local` — mot de passe affiché lors du seed (ou `ADMIN_PASSWORD` dans `.env`) |
| Démo (local uniquement) | `recruteur@demo.cg`, `candidat@demo.cg`, `moderateur@demo.cg` — mot de passe `password` |

En local, les e-mails sont écrits dans `storage/logs/laravel.log` (`MAIL_MAILER=log`).

## Tests

```bash
php artisan test   # utilise la base zaoki_test (voir phpunit.xml)
```

La suite couvre : authentification et verrouillage, limitation de débit, permissions et isolation entre entreprises (IDOR),
cycle de publication et modération, quotas de plan, candidatures (doublons, offres fermées/expirées, workflow, historique
visible), retrait, entretiens, fichiers (formats refusés, taille, accès privé, suppression), vérification d'entreprise,
signalements, suspension, abonnements, tâche d'expiration.

## Architecture

```
app/
├── Enums/                  Statuts et workflows (JobOfferStatus, ApplicationStatus…) avec libellés FR
├── Http/
│   ├── Controllers/Api/V1/ Public · Auth · Candidate · Recruiter · Admin
│   ├── Middleware/         active (compte actif), role:…, permission:…
│   ├── Requests/           Form Requests (validation serveur)
│   └── Resources/          Ressources API (format JSON, masquage des données privées)
├── Models/                 Modèles Eloquent
├── Notifications/          Notifications internes + e-mail (en file d'attente)
├── Policies/               Contrôle d'accès par ressource
└── Services/               Règles métier : JobOfferService, ApplicationService, CompanyService,
                            PrivateFileService, AuditLogger
config/zaoki.php            Paramètres métier (versions CGU, tailles max des fichiers…)
routes/api.php              Routes /api/v1
routes/console.php          Commandes jobs:expire, subscriptions:expire + planification
```

**Note de nommage :** les offres sont stockées dans la table `job_offers` (modèle `JobOffer`), car Laravel réserve la table
`jobs` à sa file d'attente.

## Tâches planifiées (cron)

Une seule entrée dans la crontab du serveur :

```
* * * * * cd /chemin/vers/congo-emploi-backend && php artisan schedule:run >> storage/logs/scheduler.log 2>&1
```

| Tâche | Fréquence | Effet |
|---|---|---|
| `jobs:expire` | 15 min | Offres publiées dont la date est dépassée → expirées |
| `subscriptions:expire` | 1 h | Abonnements arrivés à échéance → expirés, entreprise prévenue |
| `zaoki:automation subscriptions:remind-expiring` | 08:30 | Formule qui expire dans 7 jours sans renouvellement → entreprise prévenue |
| `zaoki:automation interviews:remind-upcoming` | 30 min | Entretien confirmé dans les 24 h → rappel au candidat et aux recruteurs |
| `zaoki:automation accounts:anonymize` | 04:00 | Compte supprimé depuis plus de 365 jours → anonymisé, CV effacés |
| `zaoki:backup` | 01:30 | Sauvegarde compressée de la base, copies conservées 14 jours |
| `zaoki:automation interviews:remind` | 1 h | Invitation à un entretien sans réponse depuis 48 h → relance du candidat |
| `zaoki:automation interviews:cancel-unanswered` | 1 h | Invitation dont la date est passée sans réponse → annulée, recruteurs prévenus |
| `zaoki:automation jobs:remind-expiring` | 08:00 | Offre qui expire dans 3 jours → recruteur prévenu |
| `zaoki:automation jobs:remind-drafts` | 09:00 | Brouillon inactif depuis 30 jours → relance |
| `zaoki:automation profiles:remind-incomplete` | 10:00 | Candidat inscrit depuis 3 jours sans CV → relance |
| `zaoki:automation documents:flag-expired` | 02:00 | Justificatif dont la validité est passée → « à renouveler » |
| `zaoki:automation jobs:purge-drafts` | 03:00 | Brouillon inactif depuis 90 jours sans candidature → supprimé |
| `sanctum:prune-expired`, `auth:clear-resets` | minuit | Nettoyage des jetons et liens expirés |

Heures de Brazzaville. Seuils réglables dans `config/zaoki.php` (section `automation`). Chaque relance n'est envoyée qu'une fois.
Une tâche se lance aussi à la main : `php artisan zaoki:automation interviews:remind`.

## Référencement (SEO)

L'API fournit le SEO prêt à injecter par le frontend (rendu côté serveur indispensable) :

- bloc `seo` sur `GET /jobs/{slug}`, `GET /companies/{slug}` et `GET /jobs` : `title` (≤ 60 car.), `description`
  (≤ 158 car.), `canonical_url`, `robots`, Open Graph, Twitter et `json_ld` ;
- données structurées **JobPosting** (Google pour l'emploi), **Organization** et **BreadcrumbList** ;
- pages d'atterrissage indexables par ville, type et secteur ; recherche libre et filtres combinés en `noindex` ;
- offre expirée ou clôturée : **410 Gone** + offres similaires ; jamais publiée ou suspendue : 404 ;
- `GET /api/v1/sitemap.xml`, à exposer sur le domaine du site par réécriture ;
- l'API elle-même envoie `X-Robots-Tag: noindex`.

URL publiques attendues (liens canoniques, plan du site) : `config/zaoki.php` → `seo.paths`, à aligner sur les routes du front.
Tests : `tests/Feature/SeoTest.php`.

## Formules et facturation

Gratuit pour les candidats. Tarifs de départ pour les recruteurs (à valider avant le lancement commercial) :

| Formule | Prix indicatif | Offres actives | Durée de publication | Recruteurs |
|---|---:|---|---|---|
| Publication ponctuelle (`ponctuelle`) | 5 000 FCFA | 1 offre sur la période | 30 jours | 1 |
| Starter (`starter`) | 15 000 FCFA/mois | 3 | 30 jours | 1 |
| Business (`business`) | 35 000 FCFA/mois | 10 | 45 jours | 3 |
| Enterprise (`enterprise`) | à partir de 75 000 FCFA/mois | sur mesure (illimité par défaut) | 60 jours | illimité |

Parcours (pas d'encaissement en ligne en V1, aucune donnée bancaire enregistrée) :

1. Le recruteur choisit une formule : `POST /companies/{id}/subscriptions` → abonnement « en attente » + facture `ZAO-AAAA-NNNNNN`.
2. Il paie par Mobile Money, virement ou espèces en indiquant le numéro de facture.
3. L'équipe constate le paiement : `POST /admin/invoices/{id}/pay` (référence de transaction obligatoire sauf espèces) → formule active.
4. Même formule = renouvellement à la suite de la période en cours ; autre formule = remplacement immédiat.
5. Relance 7 jours avant l'échéance, puis expiration : les offres publiées restent en ligne jusqu'à leur date de clôture,
   mais aucune nouvelle offre ne peut être soumise.

Le recruteur suit sa formule et ses quotas sur `GET /companies/{id}/subscription` (offres actives / maximum, offres consommées
sur la période, `can_submit_job`, demande en attente) et ses factures sur `GET /companies/{id}/invoices`.
Les anciennes formules « Congo Emploi » (`gratuit`, `pme`, `premium`) restent en base, désactivées.

## Notifications

Canal plateforme (`/notifications`) toujours actif ; e-mail selon les préférences (`PATCH /me/preferences`) ; les alertes de
sécurité partent toujours par e-mail. Le SMS sera branché dans `BaseNotification::via()` quand un fournisseur sera retenu
(`SMS_ENABLED`).

| Événement | Destinataire | Classe |
|---|---|---|
| Inscription | nouvel utilisateur | `AccountRegistered` (+ lien de vérification d'e-mail) |
| Entreprise vérifiée / refusée / suspendue | membres | `CompanyVerificationDecided` |
| Offre publiée / refusée / suspendue | auteur | `JobOfferModerated` |
| Offre bientôt expirée / expirée | auteur | `JobOfferExpiringSoon`, `JobOfferExpired` |
| Candidature reçue | recruteurs | `ApplicationReceived` |
| Changement de statut de candidature | candidat | `ApplicationStatusChanged` |
| Invitation, report, annulation d'entretien | candidat | `InterviewScheduled`, `InterviewUpdated` |
| Réponse du candidat (confirme, autre créneau, décline) | recruteurs | `InterviewResponded` |
| Rappel d'entretien (sans réponse / 24 h avant) | candidat (+ recruteurs) | `InterviewReminder`, `InterviewUpcoming` |
| Demande de formule | administrateurs | `SubscriptionRequested` |
| Paiement reçu, formule activée / renouvelée | propriétaire et admins de l'entreprise | `InvoicePaid`, `SubscriptionActivated` |
| Formule bientôt échue / expirée | propriétaire et admins de l'entreprise | `SubscriptionExpiringSoon`, `SubscriptionExpired` |
| Signalement traité | auteur du signalement | `ReportProcessed` |
| Mot de passe modifié | utilisateur | `PasswordChanged` |

## Dossier de conception (Merise et UML)

Traçabilité du rapport de mise à jour ZAOKI : [docs/mise-a-jour-zaoki.md](docs/mise-a-jour-zaoki.md).

Voir [docs/conception](docs/conception/README.md) : règles de gestion, MCD, MLD, MPD, cas d'utilisation, classes,
états-transitions et séquences.

## Rôles et permissions

Rôles : `candidate`, `recruiter`, `moderator`, `admin`. Un utilisateur peut cumuler plusieurs rôles.
L'administrateur possède toutes les permissions. Permissions (table `permissions`) :

| Permission | Modérateur | Usage |
|---|:-:|---|
| `jobs.moderate` | ✔ | Modérer les offres |
| `companies.verify` | ✔ | Vérifier entreprises et justificatifs |
| `reports.manage` | ✔ | Traiter les signalements |
| `stats.view` | ✔ | Statistiques |
| `companies.exception` | | Dérogation de publication pour une entreprise non vérifiée |
| `users.manage`, `roles.manage` | | Comptes et rôles |
| `plans.manage` | | Plans et abonnements |
| `references.manage`, `settings.manage`, `audit.view` | | Référentiels, paramètres, journal d'audit |

Côté recruteur, l'accès est contrôlé **par entreprise** (`company_users`, rôles internes `owner` / `admin` / `recruiter`).

## Workflows

**Offre :** `draft → pending → published → expired | suspended | closed` (et `pending → rejected → draft`).
Soumission impossible si l'entreprise n'est pas vérifiée (sauf dérogation), sans formule active ou si le quota est atteint.
À la publication, la date d'expiration est fixée selon le plan. Chaque transition est historisée (`job_offer_status_histories`).

**Candidature :** `received → reviewing → shortlisted → interview → accepted | rejected`, `withdrawn` par le candidat tant que
l'état n'est pas final. Unicité garantie par contrainte en base + verrou transactionnel. Historique dans
`application_status_histories`, avec étapes/notes internes masquées au candidat.

**Entretien :** `proposed → confirmed | reschedule_requested | declined`, puis `completed`. Le recruteur reporte (le candidat
reconfirme) ou annule avec un motif ; le candidat peut décliner avec un commentaire. Un entretien annulé, décliné ou terminé
n'est plus modifiable.

**Signalement :** `new → in_progress → resolved | rejected` ; un seul signalement ouvert par utilisateur et par élément ;
suspension conservatoire d'une offre à 3 signalements ; sanction possible à la résolution (`suspend_job_offer`,
`close_job_offer`, `suspend_company`, `suspend_user`) ; l'auteur est informé de l'issue.

**Vérification d'entreprise :** dépôt des justificatifs (PDF/JPG/PNG, 8 Mo max) → `pending` → examen de chaque justificatif
→ décision motivée. RCCM approuvé obligatoire (configurable) ; la liste est exposée dans `GET /references` →
`company_verification`.

## Choix retenus pour les points à arbitrer (section 13)

Valeurs par défaut prudentes, toutes modifiables :

| Point | Choix par défaut | Où le changer |
|---|---|---|
| Champs d'inscription | E-mail obligatoire, téléphone facultatif | `RegisterRequest`, paramètre `registration.phone_required` |
| Entreprise non vérifiée | Peut créer des brouillons, ne peut pas soumettre/publier | `Company::canPublish()` + dérogation admin |
| Visibilité du profil candidat | Privé par défaut (`private`, `verified_recruiters`, `public`) | `candidate_profiles.visibility` |
| Retrait de candidature | Autorisé tant que l'état n'est pas final | `ApplicationStatus::isFinal()` |
| Formules recruteurs | Voir « Formules et facturation » ci-dessous (tarifs indicatifs en XAF) | `PlanSeeder` ou `/admin/plans` |
| Sans formule active | Brouillons autorisés, soumission refusée ; un seul recruteur (le propriétaire) | `JobOfferService`, `CompanyService` |
| Justificatifs obligatoires | RCCM (autres justificatifs facultatifs : NIU, attestation fiscale, pièce d'identité) | `VERIFICATION_REQUIRED_DOCUMENTS` |
| Suspension conservatoire | Offre publiée signalée par 3 utilisateurs distincts | `AUTO_SUSPEND_REPORTS` (0 = désactivé) |
| Conservation après fermeture | 365 jours (indicatif, à valider juridiquement) | paramètre `data_retention.closed_account_days` |
| Ville de lancement | Brazzaville et Pointe-Noire actives, autres départements désactivés | `/admin/references/cities` |

## Sécurité

- Mots de passe hachés (bcrypt) ; verrouillage 15 min après 5 échecs ; limitation de débit sur l'authentification,
  les candidatures et les téléversements.
- CV et justificatifs stockés sur le disque `private` (`storage/app/private`), nom aléatoire, contrôle de l'extension **et**
  du type MIME réel ; téléchargement uniquement via contrôleur autorisé (jamais d'URL publique).
- Une copie figée du CV est conservée avec chaque candidature.
- Policies sur chaque ressource ; les opérations sensibles exigent une permission et un motif, et sont tracées dans `audit_logs`
  (sans mot de passe, jeton ni chemin de fichier).
- CORS limité à `CORS_ALLOWED_ORIGINS` ; HTTPS forcé en production ; en-têtes de sécurité (`nosniff`, `X-Frame-Options`,
  CSP stricte, HSTS en production) sur toutes les réponses.
- Jetons de connexion valables 30 jours (`SANCTUM_EXPIRATION`), révoqués à la réinitialisation du mot de passe.
- Même message pour tout échec de connexion (compte inconnu, mauvais mot de passe, compte verrouillé) : impossible de
  deviner quelles adresses sont inscrites.
- Textes saisis nettoyés à l'enregistrement contre le XSS (`app/Casts/PlainText`, `app/Casts/SafeHtml`) : HTML limité à une
  mise en forme simple pour les descriptions, texte brut partout ailleurs.
- `APP_DEBUG=false` dans `.env.example` : ne jamais activer le mode debug en production.
- Compte : modification (`PATCH /me`, nouvel e-mail = mot de passe + revérification), changement de mot de passe
  (`PUT /me/password`, autres sessions fermées, alerte e-mail), déconnexion de tous les appareils (`POST /auth/logout-all`).
- Données personnelles : export JSON (`GET /me/export`), suppression du compte (`DELETE /me`) puis anonymisation automatique
  après `ANONYMIZE_AFTER_DAYS` jours (identité effacée, CV supprimés, statistiques conservées). Durée à valider juridiquement.
- Journal d'audit étendu : modification du compte, mot de passe, export, suppression, anonymisation, paiements, sanctions.
- Sauvegarde : `php artisan zaoki:backup` (mysqldump compressé, `chmod 600`, rotation `BACKUP_KEEP_DAYS`). Sous XAMPP, définir
  `MYSQLDUMP_PATH=/opt/lampp/bin/mysqldump`. Les fichiers privés se sauvegardent à part, par exemple
  `rsync -a storage/app/private/ /sauvegardes/zaoki-fichiers/`. Tester régulièrement la restauration :
  `gunzip -c zaoki-….sql.gz | mysql -u root zaoki_restauration`.
- **Connexion** : 5 échecs → 1 minute d'attente ; échec suivant → compte bloqué (e-mail d'alerte), déblocage par
  « Mot de passe oublié » ou par l'équipe. Mêmes réponses pour une adresse inconnue (`LoginGuard`).
- **Accès simultanés** : places de candidature réservées par un UPDATE conditionnel atomique (jamais dépassées, 409 au-delà),
  postes pourvus contrôlés sous verrou, quota, demandes de formule et encaissements sérialisés (verrous `FOR UPDATE`).
  Test réel : 20 processus simultanés pour 1 place → 1 acceptée, 19 refusées.
- **Limite globale** : 120 requêtes/min par utilisateur ou IP sur toute l'API (`throttleApi`).
- **Base de données** : compte dédié `zaoki_app` limité aux bases ZAOKI (jamais root), `.env` en `chmod 600`,
  compte anonyme supprimé. Voir [docs/securite/securiser-mysql.sql](docs/securite/securiser-mysql.sql).
- **Session navigateur** : le jeton vit dans un cookie `httpOnly` posé par le proxy Next `/bff` (illisible en JavaScript) ;
  écritures protégées contre le CSRF (en-tête `X-ZAOKI-CSRF` + même origine). L'API fait confiance à `X-Forwarded-For`
  uniquement depuis la machine locale : **en production, l'API ne doit être joignable que par le frontend** (Nginx :
  `proxy_set_header X-Forwarded-For $remote_addr;` côté site, API non exposée sur Internet).
- `APP_DEBUG` forcé à `false` en production même si `.env` dit le contraire (alerte dans les logs).
- Suite dédiée `tests/Feature/SecurityTest.php` (15 tests) : injections SQL, champs protégés, XSS, élévation de privilèges,
  fuite de données, énumération de comptes, expiration des jetons, liens falsifiés, CORS, en-têtes.

## Principales routes

| Méthode | Route | Accès |
|---|---|---|
| POST | `/auth/register`, `/auth/login`, `/auth/forgot-password`, `/auth/reset-password` | Public |
| POST | `/auth/google` (connexion / inscription avec Google, jeton d'identité vérifié côté serveur) | Public |
| POST | `/auth/logout`, `/auth/logout-all` · GET `/me`, `/me/export` · PATCH `/me`, `/me/preferences` · PUT `/me/password` · DELETE `/me` | Connecté |
| GET | `/plans` (formules et tarifs) | Public |
| GET | `/jobs` (filtres : `q`, `city`, `sector`, `type`, `contract_type`, `education_level`, `company`, `published_since`, `sort`) · `/jobs/{slug}` | Public |
| GET | `/companies/{slug}` · `/references` · `/references/skills` | Public |
| GET/PATCH | `/candidate/profile` · PUT `/candidate/profile/skills` · CRUD `/candidate/profile/{educations\|experiences\|languages\|certifications}` | Candidat |
| GET/POST/DELETE | `/candidate/resumes` (+ `/download`, `/default`) | Candidat |
| GET/POST | `/candidate/applications` · GET `/{id}` · POST `/{id}/withdraw` | Candidat |
| POST | `/candidate/interviews/{id}/respond` · `/candidate/saved-jobs/{job}` | Candidat |
| POST | `/companies` · PATCH `/companies/{id}` · `/companies/{id}/members` · `/companies/{id}/documents` · GET `/my/companies` | Recruteur |
| GET/POST | `/companies/{id}/subscription` (formule + quotas) · `/subscriptions` (demander, historique, `/{id}/cancel`) · `/invoices` | Recruteur |
| CRUD | `/recruiter/jobs` (+ `/submit`, `/close`, `/applications?status=a,b&q=&city=&education_level=&has_interview=&sort=newest\|oldest\|status\|name`) | Recruteur |
| GET/PATCH | `/recruiter/applications/{id}` · `/status` · `/resume` · POST `/interviews` | Recruteur |
| GET | `/recruiter/candidates` (profils publics / recruteurs vérifiés) | Recruteur |
| GET | `/notifications` · POST `/notifications/{id}/read` · `/notifications/read-all` · POST `/reports` | Connecté |
| … | `/admin/jobs`, `/admin/companies`, `/admin/reports` (décision + `sanction`), `/admin/users`, `/admin/plans`, `/admin/subscriptions` (+ `/renew`), `/admin/invoices` (+ `/pay`, `/cancel`), `/admin/audit-logs`, `/admin/stats`, `/admin/references`, `/admin/settings` | Modérateur / Admin |

Liste complète : `php artisan route:list --path=api`.

## Reste à faire (prochaines étapes)

- **ZAOKI** : vérifier le nom auprès de l'OAPI / de la DANPI ; logo et identité visuelle ; nom de domaine, adresses
  professionnelles (`support@zaoki.cg` est provisoire, paramètre `support.email`) et comptes de communication.
- Valider les tarifs (§ 4 du rapport) et compléter `PAYMENT_INSTRUCTIONS` (numéros Mobile Money, RIB).
- Choisir un fournisseur SMS si ce canal est retenu ; brancher un paiement en ligne (Mobile Money) plus tard si besoin.
- Génération PDF des factures (les données sont fournies par `GET /companies/{id}/invoices/{invoice}`).

- Spécification OpenAPI/Swagger complète (non générée : le réseau vers GitHub était trop lent pour installer un générateur).
- Traductions françaises des messages de validation génériques de Laravel (`lang/fr`).
- Guide de déploiement (Ubuntu, Nginx, HTTPS) et procédure de sauvegarde/restauration testée.
- Valider avec l'associé métier les choix de la section « points à arbitrer » ci-dessus.

## Connexion avec Google

`POST /api/v1/auth/google` reçoit le jeton d'identité (`credential`) produit par le bouton Google du frontend.
Le backend vérifie la signature (certificats publics de Google, mis en cache 1 h), l'émetteur, le destinataire
(`GOOGLE_CLIENT_ID`), les dates et l'adresse vérifiée, sans dépendance externe (`App\Services\GoogleIdTokenVerifier`).

- Compte existant (même `google_id` ou même e-mail) → connexion ; le compte est lié et son e-mail marqué vérifié.
- Nouvelle adresse → réponse `needs_registration: true` ; le frontend renvoie alors `account_type` + `accept_terms` +
  `accept_privacy`, et le compte est créé avec les mêmes règles que l'inscription classique (mot de passe aléatoire :
  « mot de passe oublié » permet d'en définir un).
- Compte suspendu ou supprimé refusé ; limitation de débit du groupe `auth` ; actions tracées (`user.google_linked`,
  `user.registered_with_google`).

Configuration : créer un identifiant client OAuth « Application Web » dans la Google Cloud Console, ajouter les origines
JavaScript autorisées (ex. `http://localhost:3000` et le domaine de production), puis renseigner `GOOGLE_CLIENT_ID`
ici et `NEXT_PUBLIC_GOOGLE_CLIENT_ID` dans le frontend. Tests : `tests/Feature/Api/GoogleAuthTest.php`.
