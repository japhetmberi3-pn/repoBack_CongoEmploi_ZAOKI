<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use Illuminate\Http\JsonResponse;

/** Formules ZAOKI proposées aux recruteurs (réservé aux recruteurs connectés et à l'équipe). Gratuit pour les candidats. */
class PlanController extends Controller
{
    public function index(): JsonResponse
    {
        $plans = Plan::where('is_active', true)->orderBy('sort_order')
            ->get(['id', 'slug', 'name', 'description', 'price', 'currency', 'billing_period', 'max_active_jobs', 'job_duration_days', 'max_recruiters', 'features']);

        return response()->json([
            'data' => $plans,
            'meta' => [
                'candidates_free' => true,
                'payment_methods' => config('zaoki.billing.payment_methods'),
                'payment_instructions' => config('zaoki.billing.payment_instructions'),
                'note' => 'Tarifs indicatifs en FCFA (XAF), susceptibles d’évoluer avant le lancement commercial.',
            ],
        ]);
    }
}
