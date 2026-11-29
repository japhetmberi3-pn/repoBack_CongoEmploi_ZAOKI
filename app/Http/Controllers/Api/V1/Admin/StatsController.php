<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\JobOffer;
use App\Models\Report;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/** Statistiques de base pour le pilotage de la plateforme. */
class StatsController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $countBy = fn ($model, $column) => $model::query()->selectRaw("$column as k, count(*) as n")->groupBy($column)->pluck('n', 'k');

        return response()->json(['data' => [
            'users' => [
                'total' => User::count(),
                'by_type' => $countBy(User::class, 'account_type'),
                'new_last_30_days' => User::where('created_at', '>=', now()->subDays(30))->count(),
            ],
            'companies' => [
                'total' => Company::count(),
                'by_verification_status' => $countBy(Company::class, 'verification_status'),
            ],
            'job_offers' => [
                'total' => JobOffer::count(),
                'by_status' => $countBy(JobOffer::class, 'status'),
                'by_type' => $countBy(JobOffer::class, 'type'),
                'published_last_30_days' => JobOffer::where('published_at', '>=', now()->subDays(30))->count(),
            ],
            'applications' => [
                'total' => Application::count(),
                'by_status' => $countBy(Application::class, 'status'),
                'last_30_days' => Application::where('created_at', '>=', now()->subDays(30))->count(),
            ],
            'billing' => [
                'active_subscriptions_by_plan' => Subscription::where('subscriptions.status', 'active')
                    ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))
                    ->join('plans', 'plans.id', '=', 'subscriptions.plan_id')
                    ->selectRaw('plans.slug as k, count(*) as n')->groupBy('plans.slug')->pluck('n', 'k'),
                'invoices_by_status' => $countBy(Invoice::class, 'status'),
                'revenue_last_30_days' => (int) Invoice::where('status', 'paid')->where('paid_at', '>=', now()->subDays(30))->sum('amount'),
                'pending_amount' => (int) Invoice::where('status', 'pending')->sum('amount'),
                'currency' => 'XAF',
            ],
            'reports' => [
                'open' => Report::whereIn('status', ['new', 'in_progress'])->count(),
                'by_status' => $countBy(Report::class, 'status'),
            ],
        ]]);
    }
}
