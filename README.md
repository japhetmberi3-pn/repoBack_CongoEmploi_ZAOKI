# Congo Emploi — Backend (API REST v1)

API Laravel de la plateforme Congo Emploi : mise en relation entre candidats, stagiaires et recruteurs au Congo-Brazzaville.
Ce dépôt couvre **uniquement le backend** (cf. cahier des charges backend v1.0).

- Laravel 13 · PHP 8.3+ · MySQL/MariaDB · Laravel Sanctum (jetons Bearer)
- Toutes les routes sont préfixées par `/api/v1` et renvoient du JSON.

## Installation locale (XAMPP)

```bash
composer install
cp .env.example .env          # puis ajuster DB_* si besoin
php artisan key:generate

# Base de données (le MySQL de XAMPP écoute sur le port 3307)
/opt/lampp/bin/mysql -h 127.0.0.1 -P 3307 -u root \
  -e "CREATE DATABASE congo_emploi CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
      CREATE DATABASE congo_emploi_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

php artisan migrate --seed    # tables + rôles, référentiels, plans, admin (+ démo en local)
php artisan serve             # http://127.0.0.1:8000/api/v1/jobs
php artisan queue:work        # e-mails et notifications (file d'attente « database »)
php artisan schedule:work     # tâches planifiées, si le cron n'est pas installé (voir plus bas)
```

Comptes créés par les seeders :

| Compte | Identifiants |
|---|---|
| Administrateur | `admin@congo-emploi.local` — mot de passe affiché lors du seed (ou `ADMIN_PASSWORD` dans `.env`) |
| Démo (local uniquement) | `recruteur@demo.cg`, `candidat@demo.cg`, `moderateur@demo.cg` — mot de passe `password` |

En local, les e-mails sont écrits dans `storage/logs/laravel.log` (`MAIL_MAILER=log`).

## Tests

```bash
php artisan test   # utilise la base congo_emploi_test (voir phpunit.xml)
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
config/congo.php            Paramètres métier (versions CGU, tailles max des fichiers…)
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
| `subscriptions:expire` | 1 h | Abonnements arrivés à échéance → expirés |
| `congo:automation interviews:remind` | 1 h | Invitation à un entretien sans réponse depuis 48 h → relance du candidat |
| `congo:automation interviews:cancel-unanswered` | 1 h | Invitation dont la date est passée sans réponse → annulée, recruteurs prévenus |
| `congo:automation jobs:remind-expiring` | 08:00 | Offre qui expire dans 3 jours → recruteur prévenu |
| `congo:automation jobs:remind-drafts` | 09:00 | Brouillon inactif depuis 30 jours → relance |
| `congo:automation profiles:remind-incomplete` | 10:00 | Candidat inscrit depuis 3 jours sans CV → relance |
| `congo:automation documents:flag-expired` | 02:00 | Justificatif dont la validité est passée → « à renouveler » |
| `congo:automation jobs:purge-drafts` | 03:00 | Brouillon inactif depuis 90 jours sans candidature → supprimé |
| `sanctum:prune-expired`, `auth:clear-resets` | minuit | Nettoyage des jetons et liens expirés |

Heures de Brazzaville. Seuils réglables dans `config/congo.php` (section `automation`). Chaque relance n'est envoyée qu'une fois.
Une tâche se lance aussi à la main : `php artisan congo:automation interviews:remind`.

## Référencement (SEO)

L'API fournit le SEO prêt à injecter par le frontend (rendu côté serveur indispensable) :

- bloc `seo` sur `GET /jobs/{slug}`, `GET /companies/{slug}` et `GET /jobs` : `title` (≤ 60 car.), `description`
  (≤ 158 car.), `canonical_url`, `robots`, Open Graph, Twitter et `json_ld` ;
- données structurées **JobPosting** (Google pour l'emploi), **Organization** et **BreadcrumbList** ;
- pages d'atterrissage indexables par ville, type et secteur ; recherche libre et filtres combinés en `noindex` ;
- offre expirée ou clôturée : **410 Gone** + offres similaires ; jamais publiée ou suspendue : 404 ;
- `GET /api/v1/sitemap.xml`, à exposer sur le domaine du site par réécriture ;
- l'API elle-même envoie `X-Robots-Tag: noindex`.

URL publiques attendues (liens canoniques, plan du site) : `config/congo.php` → `seo.paths`, à aligner sur les routes du front.
Tests : `tests/Feature/SeoTest.php`.

## Dossier de conception (Merise et UML)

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
Soumission impossible si l'entreprise n'est pas vérifiée (sauf dérogation) ou si le quota du plan est atteint.
À la publication, la date d'expiration est fixée selon le plan. Chaque transition est historisée (`job_offer_status_histories`).

**Candidature :** `received → reviewing → shortlisted → interview → accepted | rejected`, `withdrawn` par le candidat tant que
l'état n'est pas final. Unicité garantie par contrainte en base + verrou transactionnel. Historique dans
`application_status_histories`, avec étapes/notes internes masquées au candidat.

## Choix retenus pour les points à arbitrer (section 13)

Valeurs par défaut prudentes, toutes modifiables :

| Point | Choix par défaut | Où le changer |
|---|---|---|
| Champs d'inscription | E-mail obligatoire, téléphone facultatif | `RegisterRequest`, paramètre `registration.phone_required` |
| Entreprise non vérifiée | Peut créer des brouillons, ne peut pas soumettre/publier | `Company::canPublish()` + dérogation admin |
| Visibilité du profil candidat | Privé par défaut (`private`, `verified_recruiters`, `public`) | `candidate_profiles.visibility` |
| Retrait de candidature | Autorisé tant que l'état n'est pas final | `ApplicationStatus::isFinal()` |
| Limites des plans | Gratuit 2 offres / PME 10 / Business 30 / Premium illimité (tarifs indicatifs en XAF) | `PlanSeeder` ou `/admin/plans` |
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
- Suite dédiée `tests/Feature/SecurityTest.php` (15 tests) : injections SQL, champs protégés, XSS, élévation de privilèges,
  fuite de données, énumération de comptes, expiration des jetons, liens falsifiés, CORS, en-têtes.

## Principales routes

| Méthode | Route | Accès |
|---|---|---|
| POST | `/auth/register`, `/auth/login`, `/auth/forgot-password`, `/auth/reset-password` | Public |
| POST | `/auth/logout` · GET `/me` · PATCH `/me/preferences` · DELETE `/me` | Connecté |
| GET | `/jobs` (filtres : `q`, `city`, `sector`, `type`, `contract_type`, `education_level`, `company`, `published_since`, `sort`) · `/jobs/{slug}` | Public |
| GET | `/companies/{slug}` · `/references` · `/references/skills` | Public |
| GET/PATCH | `/candidate/profile` · PUT `/candidate/profile/skills` · CRUD `/candidate/profile/{educations\|experiences\|languages\|certifications}` | Candidat |
| GET/POST/DELETE | `/candidate/resumes` (+ `/download`, `/default`) | Candidat |
| GET/POST | `/candidate/applications` · GET `/{id}` · POST `/{id}/withdraw` | Candidat |
| POST | `/candidate/interviews/{id}/respond` · `/candidate/saved-jobs/{job}` | Candidat |
| POST | `/companies` · PATCH `/companies/{id}` · `/companies/{id}/members` · `/companies/{id}/documents` · GET `/my/companies` | Recruteur |
| CRUD | `/recruiter/jobs` (+ `/submit`, `/close`, `/applications`) | Recruteur |
| GET/PATCH | `/recruiter/applications/{id}` · `/status` · `/resume` · POST `/interviews` | Recruteur |
| GET | `/recruiter/candidates` (profils publics / recruteurs vérifiés) | Recruteur |
| GET | `/notifications` · POST `/notifications/{id}/read` · `/notifications/read-all` · POST `/reports` | Connecté |
| … | `/admin/jobs`, `/admin/companies`, `/admin/reports`, `/admin/users`, `/admin/plans`, `/admin/subscriptions`, `/admin/audit-logs`, `/admin/stats`, `/admin/references`, `/admin/settings` | Modérateur / Admin |

Liste complète : `php artisan route:list --path=api`.

## Reste à faire (prochaines étapes)

- Spécification OpenAPI/Swagger complète (non générée : le réseau vers GitHub était trop lent pour installer un générateur).
- Traductions françaises des messages de validation génériques de Laravel (`lang/fr`).
- Guide de déploiement (Ubuntu, Nginx, HTTPS) et procédure de sauvegarde/restauration testée.
- Valider avec l'associé métier les choix de la section « points à arbitrer » ci-dessus.
