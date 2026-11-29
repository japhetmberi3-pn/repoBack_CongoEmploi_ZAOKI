<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PlanController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['data' => Plan::orderBy('sort_order')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        $plan = Plan::create($this->validated($request));
        AuditLogger::log('plan.created', $plan, [], $plan->toArray());

        return response()->json(['data' => $plan], 201);
    }

    public function update(Request $request, Plan $plan): JsonResponse
    {
        $old = $plan->toArray();
        $plan->update($this->validated($request, $plan));
        AuditLogger::log('plan.updated', $plan, $old, $plan->fresh()->toArray());

        return response()->json(['data' => $plan]);
    }

    private function validated(Request $request, ?Plan $plan = null): array
    {
        $req = $plan ? 'sometimes' : 'required';

        return $request->validate([
            'name' => [$req, 'string', 'max:100'],
            'slug' => [$req, 'alpha_dash', 'max:50', Rule::unique('plans')->ignore($plan)],
            'description' => ['nullable', 'string', 'max:2000'],
            'price' => [$req, 'integer', 'min:0'],
            'currency' => ['sometimes', Rule::in(['XAF', 'EUR', 'USD'])],
            'billing_period' => ['sometimes', Rule::in(['monthly', 'yearly', 'one_time'])],
            'max_active_jobs' => ['nullable', 'integer', 'min:0'],
            'job_duration_days' => ['sometimes', 'integer', 'min:1', 'max:365'],
            'max_recruiters' => ['nullable', 'integer', 'min:1'],
            'features' => ['nullable', 'array'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
        ]);
    }
}
