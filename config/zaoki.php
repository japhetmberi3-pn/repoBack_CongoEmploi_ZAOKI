<?php

/*
| Paramètres métier de ZAOKI (anciennement « Congo Emploi »).
| Le nom ZAOKI reste à confirmer auprès de l'OAPI / de la DANPI avant adoption juridique définitive.
*/

return [

    'legal' => [
        'terms_version' => env('TERMS_VERSION', '1.0'),
        'privacy_version' => env('PRIVACY_VERSION', '1.0'),
    ],

    'uploads' => [
        'resume_max_kb' => (int) env('RESUME_MAX_KB', 5120),      // 5 Mo
        'document_max_kb' => (int) env('DOCUMENT_MAX_KB', 8192),  // 8 Mo
    ],

    // Relances et nettoyages automatiques (tâches planifiées)
    'automation' => [
        'job_expiry_warning_days' => (int) env('JOB_EXPIRY_WARNING_DAYS', 3),        // prévenir avant la clôture
        'draft_reminder_days' => (int) env('DRAFT_REMINDER_DAYS', 30),               // brouillon inactif → relance
        'draft_purge_days' => (int) env('DRAFT_PURGE_DAYS', 90),                     // brouillon inactif → suppression
        'interview_reminder_hours' => (int) env('INTERVIEW_REMINDER_HOURS', 48),     // invitation sans réponse → relance
        'interview_no_response_cancel' => true,                                      // invitation passée sans réponse → annulée
        'profile_reminder_days' => (int) env('PROFILE_REMINDER_DAYS', 3),            // profil sans CV → relance
        'interview_upcoming_hours' => (int) env('INTERVIEW_UPCOMING_HOURS', 24),     // rappel avant un entretien confirmé
        'subscription_expiry_warning_days' => (int) env('SUBSCRIPTION_EXPIRY_WARNING_DAYS', 7), // prévenir avant l'échéance
    ],

    // Abonnements, factures et paiements (§ 3.3). Paiement constaté manuellement par l'équipe en V1 :
    // aucune donnée bancaire ni code Mobile Money n'est enregistré, seulement une référence de transaction.
    'billing' => [
        'currency' => 'XAF',
        'invoice_prefix' => env('INVOICE_PREFIX', 'ZAO'),
        'invoice_due_days' => (int) env('INVOICE_DUE_DAYS', 7),
        'payment_methods' => ['mobile_money', 'bank_transfer', 'cash', 'manual'],
        // Coordonnées affichées au recruteur pour régler une facture (à compléter avant le lancement)
        'payment_instructions' => env('PAYMENT_INSTRUCTIONS', 'Réglez la facture par Mobile Money ou virement en indiquant son numéro, puis transmettez la référence de transaction au support.'),
    ],

    // Vérification des entreprises (§ 3.1)
    'verification' => [
        // Justificatifs à faire approuver avant de pouvoir vérifier une entreprise
        'required_documents' => array_filter(explode(',', (string) env('VERIFICATION_REQUIRED_DOCUMENTS', 'rccm'))),
        // Justificatifs complémentaires pouvant être demandés par la modération
        'optional_documents' => ['niu', 'tax_certificate', 'id_card', 'other'],
    ],

    // Modération et signalements (§ 3.1)
    'moderation' => [
        // Une offre publiée signalée par N utilisateurs distincts est suspendue en attendant l'examen (0 = désactivé)
        'auto_suspend_reports' => (int) env('AUTO_SUSPEND_REPORTS', 3),
    ],

    // Protection des données (§ 3.5)
    'privacy' => [
        // Compte supprimé → anonymisé après ce délai (jours). Valeur indicative, à valider juridiquement.
        'anonymize_after_days' => (int) env('ANONYMIZE_AFTER_DAYS', 365),
    ],

    // Sauvegardes de la base (commande zaoki:backup)
    'backup' => [
        'mysqldump' => env('MYSQLDUMP_PATH', 'mysqldump'),   // XAMPP : /opt/lampp/bin/mysqldump
        'directory' => env('BACKUP_DIRECTORY', storage_path('app/backups')),
        'keep_days' => (int) env('BACKUP_KEEP_DAYS', 14),
    ],

    // Canaux de notification : plateforme (toujours) et e-mail (préférence utilisateur).
    // Le SMS sera branché ici quand un fournisseur sera retenu.
    'notifications' => [
        'sms_enabled' => (bool) env('SMS_ENABLED', false),
    ],

    // Référencement (SEO) : URL publiques du site frontend, utilisées pour les liens canoniques,
    // le plan du site et les données structurées. Les chemins doivent correspondre aux routes du front.
    'seo' => [
        'site_name' => env('SEO_SITE_NAME', 'ZAOKI'),
        'site_url' => rtrim((string) env('FRONTEND_URL', 'http://localhost:3000'), '/'),
        'default_image' => env('SEO_DEFAULT_IMAGE', '/images/og-zaoki.png'), // 1200 × 630 px
        'twitter_handle' => env('SEO_TWITTER_HANDLE'),
        'country_code' => 'CG',
        'locale' => 'fr_CG',
        'paths' => [
            'home' => '/',
            'jobs' => '/offres',
            'job' => '/offres/{slug}',
            'company' => '/entreprises/{slug}',
            'jobs_by_city' => '/emplois/{city}',
            'jobs_by_type' => '/offres/type/{type}',
            'jobs_by_sector' => '/offres/secteur/{sector}',
        ],
        'title_max' => 60,
        'description_max' => 158,
    ],

    // Quota de l'API pour le serveur Next (rendu des pages publiques, tous visiteurs confondus), par minute
    'internal_rate_per_minute' => (int) env('INTERNAL_RATE_PER_MINUTE', 3000),

    'cors_allowed_origins' => array_filter(explode(',', (string) env('CORS_ALLOWED_ORIGINS', 'http://localhost:3000'))),

];
