# MPD — Modèle physique des données (MySQL / MariaDB)

Généré depuis la base `zaoki` le 29/11/2026. Moteur InnoDB, jeu de caractères `utf8mb4_unicode_ci`, dates en UTC.

> Ne pas modifier à la main : relancer `php docs/conception/generer-schema.php` après chaque migration.

## Comptes et droits

### `users`

| Colonne | Type | NULL | Défaut | Clé |
| --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | non | auto | PK |
| `name` | `varchar(255)` | non |  |  |
| `email` | `varchar(255)` | non |  |  |
| `google_id` | `varchar(64)` | oui |  |  |
| `phone` | `varchar(30)` | oui |  |  |
| `email_verified_at` | `timestamp` | oui |  |  |
| `password` | `varchar(255)` | non |  |  |
| `account_type` | `varchar(20)` | non | `candidate` |  |
| `status` | `varchar(20)` | non | `active` |  |
| `status_reason` | `varchar(255)` | oui |  |  |
| `locked_until` | `timestamp` | oui |  |  |
| `failed_login_attempts` | `tinyint(3) unsigned` | non | `0` |  |
| `last_login_at` | `timestamp` | oui |  |  |
| `terms_accepted_at` | `timestamp` | oui |  |  |
| `terms_version` | `varchar(20)` | oui |  |  |
| `privacy_accepted_at` | `timestamp` | oui |  |  |
| `privacy_version` | `varchar(20)` | oui |  |  |
| `notification_preferences` | `longtext` | oui |  |  |
| `timezone` | `varchar(64)` | non | `Africa/Brazzaville` |  |
| `remember_token` | `varchar(100)` | oui |  |  |
| `created_at` | `timestamp` | oui |  |  |
| `updated_at` | `timestamp` | oui |  |  |
| `deleted_at` | `timestamp` | oui |  |  |
| `anonymized_at` | `timestamp` | oui |  |  |

Index et contraintes : INDEX (account_type) · UNIQUE (email) · UNIQUE (google_id) · UNIQUE (phone) · INDEX (status).

### `roles`

| Colonne | Type | NULL | Défaut | Clé |
| --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | non | auto | PK |
| `name` | `varchar(50)` | non |  |  |
| `label` | `varchar(255)` | non |  |  |
| `description` | `varchar(255)` | oui |  |  |
| `created_at` | `timestamp` | oui |  |  |
| `updated_at` | `timestamp` | oui |  |  |

Index et contraintes : UNIQUE (name).

### `permissions`

| Colonne | Type | NULL | Défaut | Clé |
| --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | non | auto | PK |
| `name` | `varchar(100)` | non |  |  |
| `label` | `varchar(255)` | non |  |  |
| `group` | `varchar(50)` | non |  |  |
| `created_at` | `timestamp` | oui |  |  |
| `updated_at` | `timestamp` | oui |  |  |

Index et contraintes : INDEX (group) · UNIQUE (name).

### `permission_role`

| Colonne | Type | NULL | Défaut | Clé |
| --- | --- | --- | --- | --- |
| `permission_id` | `bigint(20) unsigned` | non |  | PK, FK → permissions.id |
| `role_id` | `bigint(20) unsigned` | non |  | PK, FK → roles.id |

Index et contraintes : INDEX (role_id) · FK `permission_id` → `permissions` : suppression en cascade · FK `role_id` → `roles` : suppression en cascade.

### `role_user`

| Colonne | Type | NULL | Défaut | Clé |
| --- | --- | --- | --- | --- |
| `role_id` | `bigint(20) unsigned` | non |  | PK, FK → roles.id |
| `user_id` | `bigint(20) unsigned` | non |  | PK, FK → users.id |
| `assigned_by` | `bigint(20) unsigned` | oui |  | FK → users.id |
| `created_at` | `timestamp` | oui |  |  |

Index et contraintes : INDEX (assigned_by) · INDEX (user_id) · FK `assigned_by` → `users` : mise à NULL · FK `role_id` → `roles` : suppression en cascade · FK `user_id` → `users` : suppression en cascade.

## Référentiels

### `departments`

| Colonne | Type | NULL | Défaut | Clé |
| --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | non | auto | PK |
| `name` | `varchar(255)` | non |  |  |
| `slug` | `varchar(255)` | non |  |  |
| `is_active` | `tinyint(1)` | non | `0` |  |
| `created_at` | `timestamp` | oui |  |  |
| `updated_at` | `timestamp` | oui |  |  |

Index et contraintes : UNIQUE (name) · UNIQUE (slug).

### `cities`

| Colonne | Type | NULL | Défaut | Clé |
| --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | non | auto | PK |
| `department_id` | `bigint(20) unsigned` | oui |  | FK → departments.id |
| `name` | `varchar(255)` | non |  |  |
| `slug` | `varchar(255)` | non |  |  |
| `is_active` | `tinyint(1)` | non | `1` |  |
| `created_at` | `timestamp` | oui |  |  |
| `updated_at` | `timestamp` | oui |  |  |

Index et contraintes : INDEX (department_id) · INDEX (is_active) · UNIQUE (slug) · FK `department_id` → `departments` : mise à NULL.

### `sectors`

| Colonne | Type | NULL | Défaut | Clé |
| --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | non | auto | PK |
| `name` | `varchar(255)` | non |  |  |
| `slug` | `varchar(255)` | non |  |  |
| `is_active` | `tinyint(1)` | non | `1` |  |
| `created_at` | `timestamp` | oui |  |  |
| `updated_at` | `timestamp` | oui |  |  |

Index et contraintes : UNIQUE (name) · UNIQUE (slug).

### `skills`

| Colonne | Type | NULL | Défaut | Clé |
| --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | non | auto | PK |
| `name` | `varchar(255)` | non |  |  |
| `slug` | `varchar(255)` | non |  |  |
| `is_validated` | `tinyint(1)` | non | `1` |  |
| `created_at` | `timestamp` | oui |  |  |
| `updated_at` | `timestamp` | oui |  |  |

Index et contraintes : UNIQUE (name) · UNIQUE (slug).

### `settings`

| Colonne | Type | NULL | Défaut | Clé |
| --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | non | auto | PK |
| `key` | `varchar(255)` | non |  |  |
| `value` | `longtext` | oui |  |  |
| `description` | `varchar(255)` | oui |  |  |
| `created_at` | `timestamp` | oui |  |  |
| `updated_at` | `timestamp` | oui |  |  |

Index et contraintes : UNIQUE (key).

## Candidats

### `candidate_profiles`

| Colonne | Type | NULL | Défaut | Clé |
| --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | non | auto | PK |
| `user_id` | `bigint(20) unsigned` | non |  | FK → users.id |
| `first_name` | `varchar(255)` | non |  |  |
| `last_name` | `varchar(255)` | non |  |  |
| `headline` | `varchar(255)` | oui |  |  |
| `bio` | `text` | oui |  |  |
| `phone` | `varchar(30)` | oui |  |  |
| `whatsapp` | `varchar(30)` | oui |  |  |
| `city_id` | `bigint(20) unsigned` | oui |  | FK → cities.id |
| `address` | `varchar(255)` | oui |  |  |
| `birth_date` | `date` | oui |  |  |
| `availability` | `varchar(30)` | oui |  |  |
| `education_level` | `varchar(30)` | oui |  |  |
| `years_of_experience` | `tinyint(3) unsigned` | oui |  |  |
| `visibility` | `varchar(30)` | non | `private` |  |
| `contact_consent` | `tinyint(1)` | non | `0` |  |
| `portfolio_links` | `longtext` | oui |  |  |
| `completion_reminded_at` | `timestamp` | oui |  |  |
| `created_at` | `timestamp` | oui |  |  |
| `updated_at` | `timestamp` | oui |  |  |
| `deleted_at` | `timestamp` | oui |  |  |

Index et contraintes : INDEX (city_id) · UNIQUE (user_id) · INDEX (visibility) · FK `city_id` → `cities` : mise à NULL · FK `user_id` → `users` : suppression en cascade.

### `educations`

| Colonne | Type | NULL | Défaut | Clé |
| --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | non | auto | PK |
| `candidate_profile_id` | `bigint(20) unsigned` | non |  | FK → candidate_profiles.id |
| `institution` | `varchar(255)` | non |  |  |
| `degree` | `varchar(255)` | non |  |  |
| `field_of_study` | `varchar(255)` | oui |  |  |
| `level` | `varchar(30)` | oui |  |  |
| `start_date` | `date` | oui |  |  |
| `end_date` | `date` | oui |  |  |
| `is_current` | `tinyint(1)` | non | `0` |  |
| `description` | `text` | oui |  |  |
| `created_at` | `timestamp` | oui |  |  |
| `updated_at` | `timestamp` | oui |  |  |

Index et contraintes : INDEX (candidate_profile_id) · FK `candidate_profile_id` → `candidate_profiles` : suppression en cascade.

### `experiences`

| Colonne | Type | NULL | Défaut | Clé |
| --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | non | auto | PK |
| `candidate_profile_id` | `bigint(20) unsigned` | non |  | FK → candidate_profiles.id |
| `title` | `varchar(255)` | non |  |  |
| `company_name` | `varchar(255)` | non |  |  |
| `location` | `varchar(255)` | oui |  |  |
| `contract_type` | `varchar(30)` | oui |  |  |
| `start_date` | `date` | non |  |  |
| `end_date` | `date` | oui |  |  |
| `is_current` | `tinyint(1)` | non | `0` |  |
| `description` | `text` | oui |  |  |
| `created_at` | `timestamp` | oui |  |  |
| `updated_at` | `timestamp` | oui |  |  |

Index et contraintes : INDEX (candidate_profile_id) · FK `candidate_profile_id` → `candidate_profiles` : suppression en cascade.

### `candidate_languages`

| Colonne | Type | NULL | Défaut | Clé |
| --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | non | auto | PK |
| `candidate_profile_id` | `bigint(20) unsigned` | non |  | FK → candidate_profiles.id |
| `language` | `varchar(50)` | non |  |  |
| `level` | `varchar(20)` | non |  |  |
| `created_at` | `timestamp` | oui |  |  |
| `updated_at` | `timestamp` | oui |  |  |

Index et contraintes : UNIQUE (candidate_profile_id, language) · FK `candidate_profile_id` → `candidate_profiles` : suppression en cascade.

### `certifications`

| Colonne | Type | NULL | Défaut | Clé |
| --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | non | auto | PK |
| `candidate_profile_id` | `bigint(20) unsigned` | non |  | FK → candidate_profiles.id |
| `name` | `varchar(255)` | non |  |  |
| `issuer` | `varchar(255)` | oui |  |  |
| `issued_at` | `date` | oui |  |  |
| `expires_at` | `date` | oui |  |  |
| `credential_url` | `varchar(255)` | oui |  |  |
| `created_at` | `timestamp` | oui |  |  |
| `updated_at` | `timestamp` | oui |  |  |

Index et contraintes : INDEX (candidate_profile_id) · FK `candidate_profile_id` → `candidate_profiles` : suppression en cascade.

### `candidate_skills`

| Colonne | Type | NULL | Défaut | Clé |
| --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | non | auto | PK |
| `candidate_profile_id` | `bigint(20) unsigned` | non |  | FK → candidate_profiles.id |
| `skill_id` | `bigint(20) unsigned` | non |  | FK → skills.id |
| `level` | `varchar(20)` | oui |  |  |
| `created_at` | `timestamp` | oui |  |  |
| `updated_at` | `timestamp` | oui |  |  |

Index et contraintes : UNIQUE (candidate_profile_id, skill_id) · INDEX (skill_id) · FK `candidate_profile_id` → `candidate_profiles` : suppression en cascade · FK `skill_id` → `skills` : suppression en cascade.

### `resumes`

| Colonne | Type | NULL | Défaut | Clé |
| --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | non | auto | PK |
| `candidate_profile_id` | `bigint(20) unsigned` | non |  | FK → candidate_profiles.id |
| `title` | `varchar(255)` | non |  |  |
| `disk` | `varchar(30)` | non | `private` |  |
| `path` | `varchar(255)` | non |  |  |
| `original_name` | `varchar(255)` | non |  |  |
| `mime_type` | `varchar(100)` | non |  |  |
| `size` | `int(10) unsigned` | non |  |  |
| `is_default` | `tinyint(1)` | non | `0` |  |
| `created_at` | `timestamp` | oui |  |  |
| `updated_at` | `timestamp` | oui |  |  |
| `deleted_at` | `timestamp` | oui |  |  |

Index et contraintes : INDEX (candidate_profile_id) · FK `candidate_profile_id` → `candidate_profiles` : suppression en cascade.

## Entreprises

### `companies`

| Colonne | Type | NULL | Défaut | Clé |
| --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | non | auto | PK |
| `legal_name` | `varchar(255)` | non |  |  |
| `public_name` | `varchar(255)` | non |  |  |
| `slug` | `varchar(255)` | non |  |  |
| `registration_number` | `varchar(255)` | oui |  |  |
| `sector_id` | `bigint(20) unsigned` | oui |  | FK → sectors.id |
| `description` | `text` | oui |  |  |
| `address` | `varchar(255)` | oui |  |  |
| `city_id` | `bigint(20) unsigned` | oui |  | FK → cities.id |
| `email` | `varchar(255)` | oui |  |  |
| `phone` | `varchar(30)` | oui |  |  |
| `whatsapp` | `varchar(30)` | oui |  |  |
| `website` | `varchar(255)` | oui |  |  |
| `logo_path` | `varchar(255)` | oui |  |  |
| `size_range` | `varchar(20)` | oui |  |  |
| `verification_status` | `varchar(20)` | non | `unverified` |  |
| `verified_at` | `timestamp` | oui |  |  |
| `verified_by` | `bigint(20) unsigned` | oui |  | FK → users.id |
| `can_publish_unverified` | `tinyint(1)` | non | `0` |  |
| `created_by` | `bigint(20) unsigned` | oui |  | FK → users.id |
| `created_at` | `timestamp` | oui |  |  |
| `updated_at` | `timestamp` | oui |  |  |
| `deleted_at` | `timestamp` | oui |  |  |

Index et contraintes : INDEX (city_id) · INDEX (created_by) · INDEX (sector_id) · UNIQUE (slug) · INDEX (verification_status) · INDEX (verified_by) · FK `city_id` → `cities` : mise à NULL · FK `created_by` → `users` : mise à NULL · FK `sector_id` → `sectors` : mise à NULL · FK `verified_by` → `users` : mise à NULL.

### `company_users`

| Colonne | Type | NULL | Défaut | Clé |
| --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | non | auto | PK |
| `company_id` | `bigint(20) unsigned` | non |  | FK → companies.id |
| `user_id` | `bigint(20) unsigned` | non |  | FK → users.id |
| `role` | `varchar(20)` | non | `recruiter` |  |
| `status` | `varchar(20)` | non | `active` |  |
| `job_title` | `varchar(255)` | oui |  |  |
| `invited_by` | `bigint(20) unsigned` | oui |  | FK → users.id |
| `created_at` | `timestamp` | oui |  |  |
| `updated_at` | `timestamp` | oui |  |  |

Index et contraintes : UNIQUE (company_id, user_id) · INDEX (invited_by) · INDEX (status) · INDEX (user_id) · FK `company_id` → `companies` : suppression en cascade · FK `invited_by` → `users` : mise à NULL · FK `user_id` → `users` : suppression en cascade.

### `company_documents`

| Colonne | Type | NULL | Défaut | Clé |
| --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | non | auto | PK |
| `company_id` | `bigint(20) unsigned` | non |  | FK → companies.id |
| `uploaded_by` | `bigint(20) unsigned` | oui |  | FK → users.id |
| `type` | `varchar(30)` | non |  |  |
| `disk` | `varchar(30)` | non | `private` |  |
| `path` | `varchar(255)` | non |  |  |
| `original_name` | `varchar(255)` | non |  |  |
| `mime_type` | `varchar(100)` | non |  |  |
| `size` | `int(10) unsigned` | non |  |  |
| `status` | `varchar(20)` | non | `pending` |  |
| `reviewed_by` | `bigint(20) unsigned` | oui |  | FK → users.id |
| `reviewed_at` | `timestamp` | oui |  |  |
| `decision_reason` | `varchar(255)` | oui |  |  |
| `expires_at` | `date` | oui |  |  |
| `created_at` | `timestamp` | oui |  |  |
| `updated_at` | `timestamp` | oui |  |  |
| `deleted_at` | `timestamp` | oui |  |  |

Index et contraintes : INDEX (company_id) · INDEX (reviewed_by) · INDEX (status, expires_at) · INDEX (status) · INDEX (uploaded_by) · FK `company_id` → `companies` : suppression en cascade · FK `reviewed_by` → `users` : mise à NULL · FK `uploaded_by` → `users` : mise à NULL.

### `company_verifications`

| Colonne | Type | NULL | Défaut | Clé |
| --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | non | auto | PK |
| `company_id` | `bigint(20) unsigned` | non |  | FK → companies.id |
| `actor_id` | `bigint(20) unsigned` | oui |  | FK → users.id |
| `from_status` | `varchar(20)` | oui |  |  |
| `to_status` | `varchar(20)` | non |  |  |
| `reason` | `text` | oui |  |  |
| `created_at` | `timestamp` | non | `current_timestamp()` |  |

Index et contraintes : INDEX (actor_id) · INDEX (company_id) · FK `actor_id` → `users` : mise à NULL · FK `company_id` → `companies` : suppression en cascade.

## Offres

### `job_offers`

| Colonne | Type | NULL | Défaut | Clé |
| --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | non | auto | PK |
| `company_id` | `bigint(20) unsigned` | non |  | FK → companies.id |
| `author_id` | `bigint(20) unsigned` | oui |  | FK → users.id |
| `title` | `varchar(255)` | non |  |  |
| `slug` | `varchar(255)` | non |  |  |
| `summary` | `varchar(500)` | oui |  |  |
| `description` | `longtext` | non |  |  |
| `type` | `varchar(30)` | non |  |  |
| `contract_type` | `varchar(30)` | oui |  |  |
| `city_id` | `bigint(20) unsigned` | oui |  | FK → cities.id |
| `sector_id` | `bigint(20) unsigned` | oui |  | FK → sectors.id |
| `location` | `varchar(255)` | oui |  |  |
| `is_remote` | `tinyint(1)` | non | `0` |  |
| `education_level` | `varchar(30)` | oui |  |  |
| `min_experience_years` | `tinyint(3) unsigned` | oui |  |  |
| `salary_min` | `int(10) unsigned` | oui |  |  |
| `salary_max` | `int(10) unsigned` | oui |  |  |
| `salary_currency` | `varchar(3)` | non | `XAF` |  |
| `salary_period` | `varchar(10)` | oui |  |  |
| `positions` | `smallint(5) unsigned` | non | `1` |  |
| `max_applications` | `int(10) unsigned` | oui |  |  |
| `applications_count` | `int(10) unsigned` | non | `0` |  |
| `status` | `varchar(20)` | non | `draft` |  |
| `submitted_at` | `timestamp` | oui |  |  |
| `published_at` | `timestamp` | oui |  |  |
| `expires_at` | `timestamp` | oui |  |  |
| `closed_at` | `timestamp` | oui |  |  |
| `filled_at` | `timestamp` | oui |  |  |
| `draft_reminded_at` | `timestamp` | oui |  |  |
| `expiry_reminded_at` | `timestamp` | oui |  |  |
| `moderated_by` | `bigint(20) unsigned` | oui |  | FK → users.id |
| `moderated_at` | `timestamp` | oui |  |  |
| `moderation_reason` | `text` | oui |  |  |
| `is_featured` | `tinyint(1)` | non | `0` |  |
| `views_count` | `int(10) unsigned` | non | `0` |  |
| `created_at` | `timestamp` | oui |  |  |
| `updated_at` | `timestamp` | oui |  |  |
| `deleted_at` | `timestamp` | oui |  |  |

Index et contraintes : INDEX (author_id) · INDEX (city_id) · INDEX (company_id) · INDEX (contract_type) · INDEX (education_level) · INDEX (moderated_by) · INDEX (sector_id) · UNIQUE (slug) · INDEX (status, expires_at) · INDEX (status, published_at) · FULLTEXT (title, description) · INDEX (type) · FK `author_id` → `users` : mise à NULL · FK `city_id` → `cities` : mise à NULL · FK `company_id` → `companies` : suppression en cascade · FK `moderated_by` → `users` : mise à NULL · FK `sector_id` → `sectors` : mise à NULL.

### `job_skills`

| Colonne | Type | NULL | Défaut | Clé |
| --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | non | auto | PK |
| `job_offer_id` | `bigint(20) unsigned` | non |  | FK → job_offers.id |
| `skill_id` | `bigint(20) unsigned` | non |  | FK → skills.id |
| `is_required` | `tinyint(1)` | non | `1` |  |

Index et contraintes : UNIQUE (job_offer_id, skill_id) · INDEX (skill_id) · FK `job_offer_id` → `job_offers` : suppression en cascade · FK `skill_id` → `skills` : suppression en cascade.

### `job_offer_status_histories`

| Colonne | Type | NULL | Défaut | Clé |
| --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | non | auto | PK |
| `job_offer_id` | `bigint(20) unsigned` | non |  | FK → job_offers.id |
| `actor_id` | `bigint(20) unsigned` | oui |  | FK → users.id |
| `from_status` | `varchar(20)` | oui |  |  |
| `to_status` | `varchar(20)` | non |  |  |
| `reason` | `text` | oui |  |  |
| `created_at` | `timestamp` | non | `current_timestamp()` |  |

Index et contraintes : INDEX (actor_id) · INDEX (job_offer_id) · FK `actor_id` → `users` : mise à NULL · FK `job_offer_id` → `job_offers` : suppression en cascade.

### `saved_job_offers`

| Colonne | Type | NULL | Défaut | Clé |
| --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | non | auto | PK |
| `user_id` | `bigint(20) unsigned` | non |  | FK → users.id |
| `job_offer_id` | `bigint(20) unsigned` | non |  | FK → job_offers.id |
| `created_at` | `timestamp` | non | `current_timestamp()` |  |

Index et contraintes : INDEX (job_offer_id) · UNIQUE (user_id, job_offer_id) · FK `job_offer_id` → `job_offers` : suppression en cascade · FK `user_id` → `users` : suppression en cascade.

## Candidatures et entretiens

### `applications`

| Colonne | Type | NULL | Défaut | Clé |
| --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | non | auto | PK |
| `job_offer_id` | `bigint(20) unsigned` | non |  | FK → job_offers.id |
| `candidate_profile_id` | `bigint(20) unsigned` | non |  | FK → candidate_profiles.id |
| `resume_id` | `bigint(20) unsigned` | oui |  | FK → resumes.id |
| `cover_message` | `text` | oui |  |  |
| `status` | `varchar(20)` | non | `received` |  |
| `status_changed_at` | `timestamp` | oui |  |  |
| `withdrawn_at` | `timestamp` | oui |  |  |
| `resume_snapshot_path` | `varchar(255)` | oui |  |  |
| `created_at` | `timestamp` | oui |  |  |
| `updated_at` | `timestamp` | oui |  |  |

Index et contraintes : INDEX (candidate_profile_id) · UNIQUE (job_offer_id, candidate_profile_id) · INDEX (resume_id) · INDEX (status) · FK `candidate_profile_id` → `candidate_profiles` : suppression en cascade · FK `job_offer_id` → `job_offers` : suppression en cascade · FK `resume_id` → `resumes` : mise à NULL.

### `application_status_histories`

| Colonne | Type | NULL | Défaut | Clé |
| --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | non | auto | PK |
| `application_id` | `bigint(20) unsigned` | non |  | FK → applications.id |
| `actor_id` | `bigint(20) unsigned` | oui |  | FK → users.id |
| `from_status` | `varchar(20)` | oui |  |  |
| `to_status` | `varchar(20)` | non |  |  |
| `note` | `text` | oui |  |  |
| `visible_to_candidate` | `tinyint(1)` | non | `1` |  |
| `created_at` | `timestamp` | non | `current_timestamp()` |  |

Index et contraintes : INDEX (actor_id) · INDEX (application_id) · FK `actor_id` → `users` : mise à NULL · FK `application_id` → `applications` : suppression en cascade.

### `interviews`

| Colonne | Type | NULL | Défaut | Clé |
| --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | non | auto | PK |
| `application_id` | `bigint(20) unsigned` | non |  | FK → applications.id |
| `proposed_by` | `bigint(20) unsigned` | oui |  | FK → users.id |
| `scheduled_at` | `timestamp` | non | `current_timestamp()` |  |
| `duration_minutes` | `smallint(5) unsigned` | non | `30` |  |
| `mode` | `varchar(20)` | non |  |  |
| `location` | `varchar(255)` | oui |  |  |
| `meeting_url` | `varchar(255)` | oui |  |  |
| `phone` | `varchar(30)` | oui |  |  |
| `instructions` | `text` | oui |  |  |
| `status` | `varchar(30)` | non | `proposed` |  |
| `candidate_comment` | `text` | oui |  |  |
| `cancellation_reason` | `text` | oui |  |  |
| `cancelled_by` | `bigint(20) unsigned` | oui |  | FK → users.id |
| `responded_at` | `timestamp` | oui |  |  |
| `reminded_at` | `timestamp` | oui |  |  |
| `upcoming_reminded_at` | `timestamp` | oui |  |  |
| `created_at` | `timestamp` | oui |  |  |
| `updated_at` | `timestamp` | oui |  |  |

Index et contraintes : INDEX (application_id) · INDEX (cancelled_by) · INDEX (proposed_by) · INDEX (status) · FK `application_id` → `applications` : suppression en cascade · FK `cancelled_by` → `users` : mise à NULL · FK `proposed_by` → `users` : mise à NULL.

## Administration

### `notifications`

| Colonne | Type | NULL | Défaut | Clé |
| --- | --- | --- | --- | --- |
| `id` | `char(36)` | non |  | PK |
| `type` | `varchar(255)` | non |  |  |
| `notifiable_type` | `varchar(255)` | non |  |  |
| `notifiable_id` | `bigint(20) unsigned` | non |  |  |
| `data` | `text` | non |  |  |
| `read_at` | `timestamp` | oui |  |  |
| `created_at` | `timestamp` | oui |  |  |
| `updated_at` | `timestamp` | oui |  |  |

Index et contraintes : INDEX (notifiable_type, notifiable_id).

### `reports`

| Colonne | Type | NULL | Défaut | Clé |
| --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | non | auto | PK |
| `reporter_id` | `bigint(20) unsigned` | oui |  | FK → users.id |
| `reportable_type` | `varchar(255)` | non |  |  |
| `reportable_id` | `bigint(20) unsigned` | non |  |  |
| `category` | `varchar(30)` | non |  |  |
| `description` | `text` | non |  |  |
| `status` | `varchar(20)` | non | `new` |  |
| `assigned_to` | `bigint(20) unsigned` | oui |  | FK → users.id |
| `resolved_by` | `bigint(20) unsigned` | oui |  | FK → users.id |
| `resolution` | `text` | oui |  |  |
| `resolved_at` | `timestamp` | oui |  |  |
| `created_at` | `timestamp` | oui |  |  |
| `updated_at` | `timestamp` | oui |  |  |

Index et contraintes : INDEX (assigned_to) · INDEX (reportable_type, reportable_id) · INDEX (reporter_id) · INDEX (resolved_by) · INDEX (status) · FK `assigned_to` → `users` : mise à NULL · FK `reporter_id` → `users` : mise à NULL · FK `resolved_by` → `users` : mise à NULL.

### `report_actions`

| Colonne | Type | NULL | Défaut | Clé |
| --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | non | auto | PK |
| `report_id` | `bigint(20) unsigned` | non |  | FK → reports.id |
| `actor_id` | `bigint(20) unsigned` | oui |  | FK → users.id |
| `action` | `varchar(50)` | non |  |  |
| `from_status` | `varchar(20)` | oui |  |  |
| `to_status` | `varchar(20)` | oui |  |  |
| `note` | `text` | oui |  |  |
| `created_at` | `timestamp` | non | `current_timestamp()` |  |

Index et contraintes : INDEX (actor_id) · INDEX (report_id) · FK `actor_id` → `users` : mise à NULL · FK `report_id` → `reports` : suppression en cascade.

### `plans`

| Colonne | Type | NULL | Défaut | Clé |
| --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | non | auto | PK |
| `name` | `varchar(255)` | non |  |  |
| `slug` | `varchar(255)` | non |  |  |
| `description` | `text` | oui |  |  |
| `price` | `int(10) unsigned` | non | `0` |  |
| `currency` | `varchar(3)` | non | `XAF` |  |
| `billing_period` | `varchar(20)` | non | `monthly` |  |
| `max_active_jobs` | `smallint(5) unsigned` | oui |  |  |
| `job_duration_days` | `smallint(5) unsigned` | non | `30` |  |
| `max_recruiters` | `smallint(5) unsigned` | oui |  |  |
| `features` | `longtext` | oui |  |  |
| `is_active` | `tinyint(1)` | non | `1` |  |
| `is_default` | `tinyint(1)` | non | `0` |  |
| `sort_order` | `smallint(5) unsigned` | non | `0` |  |
| `created_at` | `timestamp` | oui |  |  |
| `updated_at` | `timestamp` | oui |  |  |

Index et contraintes : UNIQUE (slug).

### `subscriptions`

| Colonne | Type | NULL | Défaut | Clé |
| --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | non | auto | PK |
| `company_id` | `bigint(20) unsigned` | non |  | FK → companies.id |
| `plan_id` | `bigint(20) unsigned` | non |  | FK → plans.id |
| `status` | `varchar(20)` | non | `pending` |  |
| `starts_at` | `timestamp` | oui |  |  |
| `ends_at` | `timestamp` | oui |  |  |
| `activated_by` | `bigint(20) unsigned` | oui |  | FK → users.id |
| `requested_by` | `bigint(20) unsigned` | oui |  | FK → users.id |
| `is_renewal` | `tinyint(1)` | non | `0` |  |
| `payment_reference` | `varchar(255)` | oui |  |  |
| `payment_method` | `varchar(30)` | oui |  |  |
| `payment_status` | `varchar(20)` | oui |  |  |
| `amount` | `int(10) unsigned` | oui |  |  |
| `notes` | `text` | oui |  |  |
| `expiry_reminded_at` | `timestamp` | oui |  |  |
| `created_at` | `timestamp` | oui |  |  |
| `updated_at` | `timestamp` | oui |  |  |

Index et contraintes : INDEX (activated_by) · INDEX (company_id, status, ends_at) · INDEX (plan_id) · INDEX (requested_by) · INDEX (status) · FK `activated_by` → `users` : mise à NULL · FK `company_id` → `companies` : suppression en cascade · FK `plan_id` → `plans` : suppression interdite · FK `requested_by` → `users` : mise à NULL.

### `subscription_histories`

| Colonne | Type | NULL | Défaut | Clé |
| --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | non | auto | PK |
| `subscription_id` | `bigint(20) unsigned` | non |  | FK → subscriptions.id |
| `actor_id` | `bigint(20) unsigned` | oui |  | FK → users.id |
| `action` | `varchar(30)` | non |  |  |
| `changes` | `longtext` | oui |  |  |
| `note` | `text` | oui |  |  |
| `created_at` | `timestamp` | non | `current_timestamp()` |  |

Index et contraintes : INDEX (actor_id) · INDEX (subscription_id) · FK `actor_id` → `users` : mise à NULL · FK `subscription_id` → `subscriptions` : suppression en cascade.

### `invoices`

| Colonne | Type | NULL | Défaut | Clé |
| --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | non | auto | PK |
| `number` | `varchar(30)` | non |  |  |
| `company_id` | `bigint(20) unsigned` | non |  | FK → companies.id |
| `subscription_id` | `bigint(20) unsigned` | oui |  | FK → subscriptions.id |
| `plan_id` | `bigint(20) unsigned` | oui |  | FK → plans.id |
| `label` | `varchar(255)` | non |  |  |
| `amount` | `int(10) unsigned` | non |  |  |
| `currency` | `varchar(3)` | non | `XAF` |  |
| `status` | `varchar(20)` | non | `pending` |  |
| `payment_method` | `varchar(30)` | oui |  |  |
| `payment_reference` | `varchar(100)` | oui |  |  |
| `issued_at` | `timestamp` | non | `current_timestamp()` |  |
| `due_at` | `timestamp` | oui |  |  |
| `paid_at` | `timestamp` | oui |  |  |
| `recorded_by` | `bigint(20) unsigned` | oui |  | FK → users.id |
| `notes` | `text` | oui |  |  |
| `created_at` | `timestamp` | oui |  |  |
| `updated_at` | `timestamp` | oui |  |  |

Index et contraintes : INDEX (company_id, status) · UNIQUE (number) · INDEX (plan_id) · INDEX (recorded_by) · INDEX (status) · INDEX (subscription_id) · FK `company_id` → `companies` : suppression interdite · FK `plan_id` → `plans` : mise à NULL · FK `recorded_by` → `users` : mise à NULL · FK `subscription_id` → `subscriptions` : mise à NULL.

### `audit_logs`

| Colonne | Type | NULL | Défaut | Clé |
| --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | non | auto | PK |
| `user_id` | `bigint(20) unsigned` | oui |  | FK → users.id |
| `action` | `varchar(100)` | non |  |  |
| `auditable_type` | `varchar(255)` | oui |  |  |
| `auditable_id` | `bigint(20) unsigned` | oui |  |  |
| `old_values` | `longtext` | oui |  |  |
| `new_values` | `longtext` | oui |  |  |
| `reason` | `text` | oui |  |  |
| `ip_address` | `varchar(45)` | oui |  |  |
| `user_agent` | `varchar(255)` | oui |  |  |
| `created_at` | `timestamp` | non | `current_timestamp()` |  |

Index et contraintes : INDEX (action) · INDEX (auditable_type, auditable_id) · INDEX (created_at) · INDEX (user_id) · FK `user_id` → `users` : mise à NULL.

