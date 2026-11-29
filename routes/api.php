<?php

use App\Http\Controllers\Api\V1;
use App\Http\Controllers\Api\V1\Admin;
use App\Http\Controllers\Api\V1\Auth;
use App\Http\Controllers\Api\V1\Candidate;
use App\Http\Controllers\Api\V1\Recruiter;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API ZAOKI — v1
|--------------------------------------------------------------------------
| Toutes les routes sont préfixées par /api/v1.
*/

Route::prefix('v1')->name('api.v1.')->group(function () {

    // ------------------------------------------------------------ Public
    Route::get('references', [V1\ReferenceController::class, 'index'])->name('references');
    Route::get('references/skills', [V1\ReferenceController::class, 'skills'])->name('references.skills');
    Route::get('jobs', [V1\JobOfferController::class, 'index'])->name('jobs.index');
    Route::get('jobs/{slug}', [V1\JobOfferController::class, 'show'])->name('jobs.show');
    Route::get('companies/{slug}', [V1\CompanyController::class, 'show'])->name('companies.show');
    Route::get('sitemap.xml', V1\SitemapController::class)->name('sitemap');

    // ------------------------------------------------------------ Authentification
    Route::prefix('auth')->name('auth.')->middleware('throttle:auth')->group(function () {
        Route::post('register', [Auth\AuthController::class, 'register'])->name('register');
        Route::post('login', [Auth\AuthController::class, 'login'])->name('login');
        Route::post('forgot-password', [Auth\PasswordResetController::class, 'forgot'])->name('password.forgot');
        Route::post('reset-password', [Auth\PasswordResetController::class, 'reset'])->name('password.reset');
        Route::post('google', Auth\GoogleAuthController::class)->name('google');
    });

    Route::get('auth/email/verify/{id}/{hash}', [Auth\EmailVerificationController::class, 'verify'])
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');

    // ------------------------------------------------------------ Authentifié
    Route::middleware(['auth:sanctum', 'active'])->group(function () {
        Route::post('auth/logout', [Auth\AuthController::class, 'logout'])->name('auth.logout');
        Route::post('auth/logout-all', [Auth\AuthController::class, 'logoutAll'])->name('auth.logout-all');
        Route::post('auth/email/resend', [Auth\EmailVerificationController::class, 'resend'])
            ->middleware('throttle:3,1')->name('verification.send');

        Route::get('me', [Auth\AuthController::class, 'me'])->name('me');
        Route::patch('me', [Auth\AuthController::class, 'update'])->middleware('throttle:10,1')->name('me.update');
        Route::put('me/password', [Auth\AuthController::class, 'updatePassword'])->middleware('throttle:5,1')->name('me.password');
        Route::get('me/export', [Auth\AuthController::class, 'export'])->middleware('throttle:5,60')->name('me.export');
        Route::patch('me/preferences', [Auth\AuthController::class, 'updatePreferences'])->name('me.preferences');
        Route::delete('me', [Auth\AuthController::class, 'destroy'])->name('me.destroy');

        Route::get('notifications', [V1\NotificationController::class, 'index'])->name('notifications.index');
        Route::post('notifications/read-all', [V1\NotificationController::class, 'markAllAsRead'])->name('notifications.read-all');
        Route::post('notifications/{id}/read', [V1\NotificationController::class, 'markAsRead'])->name('notifications.read');

        // Tarifs : réservés aux recruteurs (et à l'équipe), pas au grand public ni aux candidats
        Route::get('plans', [V1\PlanController::class, 'index'])->middleware('role:recruiter,moderator,admin')->name('plans.index');

        Route::post('reports', [V1\ReportController::class, 'store'])->middleware('throttle:10,60')->name('reports.store');

        // -------------------------------------------------------- Candidat
        Route::prefix('candidate')->name('candidate.')->middleware('role:candidate')->group(function () {
            Route::get('profile', [Candidate\ProfileController::class, 'show'])->name('profile.show');
            Route::patch('profile', [Candidate\ProfileController::class, 'update'])->name('profile.update');
            Route::put('profile/skills', [Candidate\SkillController::class, 'sync'])->name('profile.skills');

            Route::get('profile/{section}', [Candidate\ProfileSectionController::class, 'index'])
                ->whereIn('section', ['educations', 'experiences', 'languages', 'certifications'])->name('profile.section.index');
            Route::post('profile/{section}', [Candidate\ProfileSectionController::class, 'store'])
                ->whereIn('section', ['educations', 'experiences', 'languages', 'certifications'])->name('profile.section.store');
            Route::patch('profile/{section}/{id}', [Candidate\ProfileSectionController::class, 'update'])
                ->whereIn('section', ['educations', 'experiences', 'languages', 'certifications'])->name('profile.section.update');
            Route::delete('profile/{section}/{id}', [Candidate\ProfileSectionController::class, 'destroy'])
                ->whereIn('section', ['educations', 'experiences', 'languages', 'certifications'])->name('profile.section.destroy');

            Route::get('resumes', [Candidate\ResumeController::class, 'index'])->name('resumes.index');
            Route::post('resumes', [Candidate\ResumeController::class, 'store'])->middleware('throttle:uploads')->name('resumes.store');
            Route::get('resumes/{resume}/download', [Candidate\ResumeController::class, 'download'])->name('resumes.download');
            Route::post('resumes/{resume}/default', [Candidate\ResumeController::class, 'setDefault'])->name('resumes.default');
            Route::delete('resumes/{resume}', [Candidate\ResumeController::class, 'destroy'])->name('resumes.destroy');

            Route::get('applications', [Candidate\ApplicationController::class, 'index'])->name('applications.index');
            Route::post('applications', [Candidate\ApplicationController::class, 'store'])->middleware('throttle:applications')->name('applications.store');
            Route::get('applications/{application}', [Candidate\ApplicationController::class, 'show'])->name('applications.show');
            Route::post('applications/{application}/withdraw', [Candidate\ApplicationController::class, 'withdraw'])->name('applications.withdraw');

            Route::post('interviews/{interview}/respond', [Candidate\InterviewController::class, 'respond'])->name('interviews.respond');

            Route::get('saved-jobs', [Candidate\SavedJobController::class, 'index'])->name('saved-jobs.index');
            Route::post('saved-jobs/{jobOffer}', [Candidate\SavedJobController::class, 'store'])->name('saved-jobs.store');
            Route::delete('saved-jobs/{jobOffer}', [Candidate\SavedJobController::class, 'destroy'])->name('saved-jobs.destroy');
        });

        // -------------------------------------------------------- Entreprises
        // Tout utilisateur connecté peut créer une entreprise (il devient recruteur propriétaire)
        Route::post('companies', [Recruiter\CompanyController::class, 'store'])->name('companies.store');

        Route::middleware('role:recruiter')->group(function () {
            Route::get('my/companies', [Recruiter\CompanyController::class, 'index'])->name('companies.mine');
            Route::get('my/companies/{company}', [Recruiter\CompanyController::class, 'show'])->name('companies.manage');
            Route::patch('companies/{company}', [Recruiter\CompanyController::class, 'update'])->name('companies.update');
            Route::post('companies/{company}/members', [Recruiter\CompanyController::class, 'addMember'])->name('companies.members.store');
            Route::delete('companies/{company}/members/{user}', [Recruiter\CompanyController::class, 'removeMember'])->name('companies.members.destroy');
            Route::get('companies/{company}/documents', [Recruiter\CompanyDocumentController::class, 'index'])->name('companies.documents.index');
            Route::post('companies/{company}/documents', [Recruiter\CompanyDocumentController::class, 'store'])->middleware('throttle:uploads')->name('companies.documents.store');

            // Formule, quotas et factures de l'entreprise
            Route::get('companies/{company}/subscription', [Recruiter\SubscriptionController::class, 'show'])->name('companies.subscription.show');
            Route::get('companies/{company}/subscriptions', [Recruiter\SubscriptionController::class, 'history'])->name('companies.subscriptions.index');
            Route::post('companies/{company}/subscriptions', [Recruiter\SubscriptionController::class, 'store'])->middleware('throttle:10,60')->name('companies.subscriptions.store');
            Route::post('companies/{company}/subscriptions/{subscription}/cancel', [Recruiter\SubscriptionController::class, 'cancel'])->name('companies.subscriptions.cancel');
            Route::get('companies/{company}/invoices', [Recruiter\SubscriptionController::class, 'invoices'])->name('companies.invoices.index');
            Route::get('companies/{company}/invoices/{invoice}', [Recruiter\SubscriptionController::class, 'invoice'])->name('companies.invoices.show');
        });

        // Téléchargement d'un justificatif : membres de l'entreprise ou modérateurs (contrôlé par policy)
        Route::get('company-documents/{document}/download', [Recruiter\CompanyDocumentController::class, 'download'])->name('company-documents.download');

        // -------------------------------------------------------- Recruteur
        Route::prefix('recruiter')->name('recruiter.')->middleware('role:recruiter')->group(function () {
            Route::get('jobs', [Recruiter\JobOfferController::class, 'index'])->name('jobs.index');
            Route::post('jobs', [Recruiter\JobOfferController::class, 'store'])->name('jobs.store');
            Route::get('jobs/{jobOffer}', [Recruiter\JobOfferController::class, 'show'])->name('jobs.show');
            Route::patch('jobs/{jobOffer}', [Recruiter\JobOfferController::class, 'update'])->name('jobs.update');
            Route::delete('jobs/{jobOffer}', [Recruiter\JobOfferController::class, 'destroy'])->name('jobs.destroy');
            Route::post('jobs/{jobOffer}/submit', [Recruiter\JobOfferController::class, 'submit'])->name('jobs.submit');
            Route::post('jobs/{jobOffer}/close', [Recruiter\JobOfferController::class, 'close'])->name('jobs.close');

            Route::get('jobs/{jobOffer}/applications', [Recruiter\ApplicationController::class, 'index'])->name('jobs.applications');
            Route::get('applications/{application}', [Recruiter\ApplicationController::class, 'show'])->name('applications.show');
            Route::patch('applications/{application}/status', [Recruiter\ApplicationController::class, 'updateStatus'])->name('applications.status');
            Route::get('applications/{application}/resume', [Recruiter\ApplicationController::class, 'downloadResume'])->name('applications.resume');

            Route::post('applications/{application}/interviews', [Recruiter\InterviewController::class, 'store'])->name('interviews.store');
            Route::patch('interviews/{interview}', [Recruiter\InterviewController::class, 'update'])->name('interviews.update');

            Route::get('candidates', [Recruiter\CandidateSearchController::class, 'index'])->name('candidates.index');
        });

        // -------------------------------------------------------- Administration
        Route::prefix('admin')->name('admin.')->middleware('role:moderator,admin')->group(function () {
            Route::get('stats', Admin\StatsController::class)->middleware('permission:stats.view')->name('stats');

            Route::middleware('permission:jobs.moderate')->group(function () {
                Route::get('jobs', [Admin\JobModerationController::class, 'index'])->name('jobs.index');
                Route::get('jobs/{jobOffer}', [Admin\JobModerationController::class, 'show'])->name('jobs.show');
                Route::patch('jobs/{jobOffer}/moderation', [Admin\JobModerationController::class, 'moderate'])->name('jobs.moderate');
            });

            Route::middleware('permission:companies.verify')->group(function () {
                Route::get('companies', [Admin\CompanyController::class, 'index'])->name('companies.index');
                Route::get('companies/{company}', [Admin\CompanyController::class, 'show'])->name('companies.show');
                Route::patch('companies/{company}/verification', [Admin\CompanyController::class, 'verify'])->name('companies.verify');
                Route::patch('company-documents/{document}', [Admin\CompanyController::class, 'reviewDocument'])->name('company-documents.review');
            });
            Route::patch('companies/{company}/publishing-exception', [Admin\CompanyController::class, 'togglePublishingException'])
                ->middleware('permission:companies.exception')->name('companies.exception');

            Route::middleware('permission:reports.manage')->group(function () {
                Route::get('reports', [Admin\ReportController::class, 'index'])->name('reports.index');
                Route::get('reports/{report}', [Admin\ReportController::class, 'show'])->name('reports.show');
                Route::patch('reports/{report}', [Admin\ReportController::class, 'update'])->name('reports.update');
            });

            Route::middleware('permission:users.manage')->group(function () {
                Route::get('users', [Admin\UserController::class, 'index'])->name('users.index');
                Route::get('users/{user}', [Admin\UserController::class, 'show'])->name('users.show');
                Route::patch('users/{user}/status', [Admin\UserController::class, 'updateStatus'])->name('users.status');
                Route::delete('users/{user}', [Admin\UserController::class, 'destroy'])->name('users.destroy');
            });
            Route::patch('users/{user}/roles', [Admin\UserController::class, 'updateRoles'])
                ->middleware('permission:roles.manage')->name('users.roles');

            Route::middleware('permission:plans.manage')->group(function () {
                Route::get('plans', [Admin\PlanController::class, 'index'])->name('plans.index');
                Route::post('plans', [Admin\PlanController::class, 'store'])->name('plans.store');
                Route::patch('plans/{plan}', [Admin\PlanController::class, 'update'])->name('plans.update');
                Route::get('subscriptions', [Admin\SubscriptionController::class, 'index'])->name('subscriptions.index');
                Route::post('subscriptions', [Admin\SubscriptionController::class, 'store'])->name('subscriptions.store');
                Route::post('subscriptions/{subscription}/cancel', [Admin\SubscriptionController::class, 'cancel'])->name('subscriptions.cancel');
                Route::post('subscriptions/{subscription}/renew', [Admin\SubscriptionController::class, 'renew'])->name('subscriptions.renew');
                Route::get('invoices', [Admin\InvoiceController::class, 'index'])->name('invoices.index');
                Route::get('invoices/{invoice}', [Admin\InvoiceController::class, 'show'])->name('invoices.show');
                Route::post('invoices/{invoice}/pay', [Admin\InvoiceController::class, 'pay'])->name('invoices.pay');
                Route::post('invoices/{invoice}/cancel', [Admin\InvoiceController::class, 'cancel'])->name('invoices.cancel');
            });

            Route::get('audit-logs', [Admin\AuditLogController::class, 'index'])->middleware('permission:audit.view')->name('audit-logs');

            Route::middleware('permission:references.manage')->group(function () {
                Route::get('references/{type}', [Admin\ReferenceController::class, 'index'])->name('references.index');
                Route::post('references/{type}', [Admin\ReferenceController::class, 'store'])->name('references.store');
                Route::patch('references/{type}/{id}', [Admin\ReferenceController::class, 'update'])->name('references.update');
            });

            Route::middleware('permission:settings.manage')->group(function () {
                Route::get('settings', [Admin\ReferenceController::class, 'settings'])->name('settings.index');
                Route::patch('settings/{key}', [Admin\ReferenceController::class, 'updateSetting'])->name('settings.update');
            });
        });
    });
});
