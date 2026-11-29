# Règles de gestion et dictionnaire des données

Point de départ de la démarche Merise : les règles de gestion (RG) fixent les cardinalités du MCD et les contraintes du MPD. Chaque règle renvoie à la section du cahier des charges backend v1.0 et à l'endroit où elle est appliquée dans le code. Les règles RG23 à RG32 et les règles marquées « MàJ » viennent du **rapport de mise à jour Congo Emploi → ZAOKI** (colonne « Rapport »).

## Règles de gestion

| N° | Règle | Cahier des charges | Appliquée par |
| --- | --- | --- | --- |
| RG1 | Un utilisateur possède un ou plusieurs rôles (candidat, recruteur, modérateur, administrateur) ; un rôle regroupe des permissions. | §2 | `role_user`, `permission_role` |
| RG2 | Un utilisateur a au plus un profil candidat ; un profil appartient à un seul utilisateur. | §3.2 | `candidate_profiles.user_id` UNIQUE |
| RG3 | Un profil candidat peut avoir plusieurs formations, expériences, langues (une fois chacune), certifications, compétences et CV (5 au maximum). | §3.2 | Contraintes UNIQUE, `ResumeController` |
| RG4 | Un compte est actif, suspendu ou verrouillé ; il est verrouillé 15 min après 5 échecs de connexion. | §3.1 | `users.status`, `AuthController` |
| RG5 | L'acceptation des CGU et de la politique de confidentialité est enregistrée avec sa date et sa version. | §3.1 | `users.terms_*`, `users.privacy_*` |
| RG6 | Une entreprise a au moins un membre (son propriétaire) ; un utilisateur peut être membre de plusieurs entreprises, avec un rôle interne (propriétaire, admin, recruteur). | §3.3 | `company_users`, `CompanyService::create` |
| RG7 | Un recruteur n'agit que sur les entreprises dont il est membre actif, et sur leurs offres et candidatures. | §3.3, §7 | Policies |
| RG8 | Une entreprise dépose des justificatifs (en attente, approuvé, rejeté, à renouveler) ; un justificatif dont la date de validité est passée devient « à renouveler ». | §3.3 | `company_documents`, tâche `documents:flag-expired` |
| RG9 | Une entreprise n'est vérifiée qu'avec au moins un justificatif approuvé, dont tous les justificatifs obligatoires (RCCM par défaut) ; chaque décision est historisée avec son auteur, sa date et son motif. (MàJ, rapport §3.1) | §3.3 | `company_verifications`, `CompanyService`, `zaoki.verification.required_documents` |
| RG10 | Une offre appartient à une seule entreprise ; elle n'est publiée que si l'entreprise est vérifiée ou bénéficie d'une dérogation de l'administration. | §3.4 | `Company::canPublish()` |
| RG11 | Une offre suit le workflow brouillon → en attente → publiée → (suspendue, expirée, clôturée) ; chaque transition est historisée. | §3.4, §7 | `JobOfferStatus`, `job_offer_status_histories` |
| RG12 | Le nombre d'offres actives et la durée de publication dépendent de la formule de l'entreprise ; sans formule active, l'entreprise garde ses brouillons mais ne peut rien soumettre. (MàJ, rapport §3.3) | §3.10 | `plans`, `JobOfferService::ensureQuotaAvailable` |
| RG13 | Seules les offres publiées et non expirées sont visibles publiquement. | §3.5 | Scope `publiclyVisible` |
| RG14 | Un candidat postule au plus une fois à une offre, uniquement si elle est publiée et non expirée, avec un CV. | §3.6, §7 | UNIQUE (`job_offer_id`, `candidate_profile_id`), verrou transactionnel |
| RG15 | Une candidature suit un workflow contrôlé ; chaque changement est historisé ; le candidat ne voit que les étapes qui lui sont destinées. | §3.6 | `ApplicationStatus`, `application_status_histories.visible_to_candidate` |
| RG16 | Le candidat peut retirer sa candidature tant qu'elle n'est pas dans un état final (retenue, refusée, retirée). | §3.6 | `ApplicationService::withdraw` |
| RG17 | Une candidature peut donner lieu à plusieurs entretiens ; une invitation sans réponse est relancée, puis annulée si sa date passe. Le candidat confirme, demande un autre créneau ou décline (avec un commentaire) ; le recruteur reporte ou annule (avec un motif) ; un entretien annulé, décliné ou terminé n'est plus modifiable. (MàJ, rapport §3.2) | §3.7 | `interviews`, `InterviewStatus::isOpen()`, tâches `interviews:*` |
| RG18 | Un signalement vise une offre, une entreprise ou un utilisateur ; un même utilisateur ne peut avoir qu'un signalement ouvert par élément ; il est traité par un modérateur et chaque action est historisée. (MàJ, rapport §3.1) | §3.9 | `reports` (polymorphe), `report_actions`, `ReportService` |
| RG19 | Une entreprise a au plus un abonnement en cours à la fois ; un abonnement n'est actif qu'après paiement constaté par l'équipe (ou activation manuelle), sans donnée bancaire. (MàJ, rapport §3.3) | §3.10 | `subscriptions`, `subscription_histories`, `SubscriptionService` |
| RG20 | Toute opération sensible (modération, vérification, suspension, changement de rôle) exige une permission et un motif, et est inscrite au journal d'audit. | §7, §8 | `audit_logs`, `AuditLogger` |
| RG21 | Les CV et justificatifs sont stockés en privé ; une candidature conserve une copie figée du CV envoyé. | §3.2, §7 | Disque `private`, `applications.resume_snapshot_path` |
| RG22 | Un brouillon d'offre inactif 30 jours est relancé, puis supprimé à 90 jours s'il n'a reçu aucune candidature. | — (ajout) | Tâches `jobs:remind-drafts`, `jobs:purge-drafts` |
| RG23 | La plateforme est gratuite pour les candidats ; les recruteurs choisissent une formule : publication ponctuelle (5 000 FCFA, 1 offre, 30 jours), Starter (15 000 FCFA/mois, 3 offres), Business (35 000 FCFA/mois, 10 offres), Enterprise (à partir de 75 000 FCFA/mois, sur mesure). Tarifs indicatifs. | Rapport §4 | `PlanSeeder`, `GET /plans` |
| RG24 | La publication ponctuelle couvre une seule offre soumise pendant sa période, même si cette offre est ensuite clôturée. | Rapport §3.3 | `plans.features.jobs_per_subscription` |
| RG25 | Une demande de formule par le recruteur crée un abonnement « en attente » et une facture ; une seule demande en attente à la fois ; le paiement constaté active la formule. | Rapport §3.3 | `SubscriptionService::request`, `markInvoicePaid` |
| RG26 | Renouveler la même formule démarre à la fin de la période en cours ; changer de formule remplace immédiatement l'abonnement actif. Une formule qui expire est signalée 7 jours avant puis à l'échéance ; les offres déjà publiées restent en ligne jusqu'à leur date de clôture. | Rapport §3.3, §3.4 | `SubscriptionService::activate`, tâches `subscriptions:*` |
| RG27 | Toute facture a un numéro unique séquentiel par année (`ZAO-AAAA-NNNNNN`), un montant figé et un statut (en attente, payée, annulée, remboursée). | Rapport §3.3 | `invoices.number` UNIQUE, `Invoice::nextNumber()` |
| RG28 | Une offre publiée signalée par 3 utilisateurs distincts est suspendue à titre conservatoire jusqu'à l'examen ; elle est rétablie si les signalements sont rejetés. | Rapport §3.1 | `ReportService`, `zaoki.moderation.auto_suspend_reports` |
| RG29 | Un signalement fondé peut entraîner une sanction : suspension ou clôture de l'offre, suspension de l'entreprise (et retrait de ses offres), suspension du compte (permission `users.manage`). L'auteur est informé de l'issue sans détail. | Rapport §3.1 | `ReportService::decide` |
| RG30 | Les événements clés sont notifiés sur la plateforme et, selon les préférences, par e-mail : inscription, décision sur l'entreprise ou l'offre, candidature reçue, changement de statut, entretien (invitation, report, annulation, rappel la veille), expiration d'offre ou de formule, paiement reçu. Les alertes de sécurité partent toujours par e-mail. | Rapport §3.4 | `app/Notifications`, `BaseNotification::via()` |
| RG31 | L'utilisateur peut modifier son compte (un nouvel e-mail exige le mot de passe et une nouvelle vérification), changer son mot de passe (les autres sessions sont fermées), fermer toutes ses sessions, exporter ses données et supprimer son compte. | Rapport §3.5 | `AuthController`, `AccountDataExporter` |
| RG32 | Un compte supprimé est anonymisé après la durée de conservation (365 jours, à valider juridiquement) : identité effacée, CV supprimés. La base est sauvegardée chaque nuit, copies conservées 14 jours. | Rapport §3.5 | Tâche `accounts:anonymize`, commande `zaoki:backup` |

## Dictionnaire des données (extrait des attributs métier)

Les types physiques complets sont dans le [MPD](04-merise-mpd.md).

| Entité | Attribut | Signification | Valeurs / format |
| --- | --- | --- | --- |
| Utilisateur | `account_type` | Parcours choisi à l'inscription | candidate, recruiter, staff |
| Utilisateur | `status` | État du compte | active, suspended, locked |
| Profil candidat | `visibility` | Qui peut voir le profil | private (défaut), verified_recruiters, public |
| Profil candidat | `contact_consent` | Accord pour être contacté par les recruteurs | booléen |
| Entreprise | `verification_status` | État de la vérification | unverified, pending, verified, rejected, suspended |
| Entreprise | `can_publish_unverified` | Dérogation administrateur à RG10 | booléen |
| Justificatif | `status` | Examen par un modérateur | pending, approved, rejected, to_renew |
| Offre | `type` | Nature de l'offre | job, internship, first_job, apprenticeship, mission |
| Offre | `status` | Étape du cycle de vie (RG11) | draft, pending, published, rejected, suspended, expired, closed |
| Offre | `salary_min`, `salary_max` | Rémunération facultative | entiers en XAF |
| Candidature | `status` | Étape du suivi (RG15) | received, reviewing, shortlisted, interview, accepted, rejected, withdrawn |
| Entretien | `mode` | Modalité | in_person, phone, video (lien externe) |
| Entretien | `status` | Réponse et déroulement | proposed, confirmed, reschedule_requested, declined, cancelled, completed |
| Entretien | `cancellation_reason` | Motif d'annulation par le recruteur | texte (obligatoire en cas d'annulation) |
| Signalement | `category` | Motif | fraud, scam, inappropriate, discrimination, spam, abusive_behavior, other |
| Signalement | `status` | Traitement | new, in_progress, resolved, rejected |
| Abonnement | `status` | État | pending (demande à payer), active, expired, cancelled |
| Abonnement | `is_renewal` | Renouvellement de la même formule (démarre à la fin de la période en cours) | booléen |
| Formule | `billing_period` | Périodicité | one_time (ponctuelle), monthly, yearly |
| Facture | `number` | Numéro unique | ZAO-AAAA-NNNNNN |
| Facture | `status` | Paiement | pending, paid, cancelled, refunded |
| Facture | `payment_method` | Moyen de paiement constaté | mobile_money, bank_transfer, cash, manual |
| Utilisateur | `anonymized_at` | Date d'anonymisation après suppression (RG32) | date ou NULL |
