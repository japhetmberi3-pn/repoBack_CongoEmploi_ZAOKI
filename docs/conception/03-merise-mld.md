# MLD — Modèle logique des données

Généré depuis la base `zaoki` le 29/11/2026. Notation Merise : <u>clé primaire</u> soulignée, `#clé_étrangère` précédée d'un dièse (→ table référencée).

> Ne pas modifier à la main : relancer `php docs/conception/generer-schema.php` après chaque migration.

## Comptes et droits

- **users** (<u>id</u>, name, email, google_id, phone, email_verified_at, password, account_type, status, status_reason, locked_until, failed_login_attempts, last_login_at, terms_accepted_at, terms_version, privacy_accepted_at, privacy_version, notification_preferences, timezone, remember_token, created_at, updated_at, deleted_at, anonymized_at)
- **roles** (<u>id</u>, name, label, description, created_at, updated_at)
- **permissions** (<u>id</u>, name, label, group, created_at, updated_at)
- **permission_role** (<u>#permission_id</u> → permissions, <u>#role_id</u> → roles)
- **role_user** (<u>#role_id</u> → roles, <u>#user_id</u> → users, #assigned_by → users, created_at)

## Référentiels

- **departments** (<u>id</u>, name, slug, is_active, created_at, updated_at)
- **cities** (<u>id</u>, #department_id → departments, name, slug, is_active, created_at, updated_at)
- **sectors** (<u>id</u>, name, slug, is_active, created_at, updated_at)
- **skills** (<u>id</u>, name, slug, is_validated, created_at, updated_at)
- **settings** (<u>id</u>, key, value, description, created_at, updated_at)

## Candidats

- **candidate_profiles** (<u>id</u>, #user_id → users, first_name, last_name, headline, bio, phone, whatsapp, #city_id → cities, address, birth_date, availability, education_level, years_of_experience, visibility, contact_consent, portfolio_links, completion_reminded_at, created_at, updated_at, deleted_at)
- **educations** (<u>id</u>, #candidate_profile_id → candidate_profiles, institution, degree, field_of_study, level, start_date, end_date, is_current, description, created_at, updated_at)
- **experiences** (<u>id</u>, #candidate_profile_id → candidate_profiles, title, company_name, location, contract_type, start_date, end_date, is_current, description, created_at, updated_at)
- **candidate_languages** (<u>id</u>, #candidate_profile_id → candidate_profiles, language, level, created_at, updated_at)
- **certifications** (<u>id</u>, #candidate_profile_id → candidate_profiles, name, issuer, issued_at, expires_at, credential_url, created_at, updated_at)
- **candidate_skills** (<u>id</u>, #candidate_profile_id → candidate_profiles, #skill_id → skills, level, created_at, updated_at)
- **resumes** (<u>id</u>, #candidate_profile_id → candidate_profiles, title, disk, path, original_name, mime_type, size, is_default, created_at, updated_at, deleted_at)

## Entreprises

- **companies** (<u>id</u>, legal_name, public_name, slug, registration_number, #sector_id → sectors, description, address, #city_id → cities, email, phone, whatsapp, website, logo_path, size_range, verification_status, verified_at, #verified_by → users, can_publish_unverified, #created_by → users, created_at, updated_at, deleted_at)
- **company_users** (<u>id</u>, #company_id → companies, #user_id → users, role, status, job_title, #invited_by → users, created_at, updated_at)
- **company_documents** (<u>id</u>, #company_id → companies, #uploaded_by → users, type, disk, path, original_name, mime_type, size, status, #reviewed_by → users, reviewed_at, decision_reason, expires_at, created_at, updated_at, deleted_at)
- **company_verifications** (<u>id</u>, #company_id → companies, #actor_id → users, from_status, to_status, reason, created_at)

## Offres

- **job_offers** (<u>id</u>, #company_id → companies, #author_id → users, title, slug, summary, description, type, contract_type, #city_id → cities, #sector_id → sectors, location, is_remote, education_level, min_experience_years, salary_min, salary_max, salary_currency, salary_period, positions, max_applications, applications_count, status, submitted_at, published_at, expires_at, closed_at, filled_at, draft_reminded_at, expiry_reminded_at, #moderated_by → users, moderated_at, moderation_reason, is_featured, views_count, created_at, updated_at, deleted_at)
- **job_skills** (<u>id</u>, #job_offer_id → job_offers, #skill_id → skills, is_required)
- **job_offer_status_histories** (<u>id</u>, #job_offer_id → job_offers, #actor_id → users, from_status, to_status, reason, created_at)
- **saved_job_offers** (<u>id</u>, #user_id → users, #job_offer_id → job_offers, created_at)

## Candidatures et entretiens

- **applications** (<u>id</u>, #job_offer_id → job_offers, #candidate_profile_id → candidate_profiles, #resume_id → resumes, cover_message, status, status_changed_at, withdrawn_at, resume_snapshot_path, created_at, updated_at)
- **application_status_histories** (<u>id</u>, #application_id → applications, #actor_id → users, from_status, to_status, note, visible_to_candidate, created_at)
- **interviews** (<u>id</u>, #application_id → applications, #proposed_by → users, scheduled_at, duration_minutes, mode, location, meeting_url, phone, instructions, status, candidate_comment, cancellation_reason, #cancelled_by → users, responded_at, reminded_at, upcoming_reminded_at, created_at, updated_at)

## Administration

- **notifications** (<u>id</u>, type, notifiable_type, notifiable_id, data, read_at, created_at, updated_at)
- **reports** (<u>id</u>, #reporter_id → users, reportable_type, reportable_id, category, description, status, #assigned_to → users, #resolved_by → users, resolution, resolved_at, created_at, updated_at)
- **report_actions** (<u>id</u>, #report_id → reports, #actor_id → users, action, from_status, to_status, note, created_at)
- **plans** (<u>id</u>, name, slug, description, price, currency, billing_period, max_active_jobs, job_duration_days, max_recruiters, features, is_active, is_default, sort_order, created_at, updated_at)
- **subscriptions** (<u>id</u>, #company_id → companies, #plan_id → plans, status, starts_at, ends_at, #activated_by → users, #requested_by → users, is_renewal, payment_reference, payment_method, payment_status, amount, notes, expiry_reminded_at, created_at, updated_at)
- **subscription_histories** (<u>id</u>, #subscription_id → subscriptions, #actor_id → users, action, changes, note, created_at)
- **invoices** (<u>id</u>, number, #company_id → companies, #subscription_id → subscriptions, #plan_id → plans, label, amount, currency, status, payment_method, payment_reference, issued_at, due_at, paid_at, #recorded_by → users, notes, created_at, updated_at)
- **audit_logs** (<u>id</u>, #user_id → users, action, auditable_type, auditable_id, old_values, new_values, reason, ip_address, user_agent, created_at)

## Tables techniques Laravel

`cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `migrations`, `sessions`, `password_reset_tokens`, `personal_access_tokens`. Elles servent au framework (cache, file d'attente, sessions, jetons) et ne portent pas de règle métier.
