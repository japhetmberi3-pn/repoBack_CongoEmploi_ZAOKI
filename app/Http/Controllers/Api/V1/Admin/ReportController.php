<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\ReportStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\ReportResource;
use App\Models\Report;
use App\Services\ReportService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class ReportController extends Controller
{
    public function __construct(private ReportService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'status' => ['nullable', Rule::enum(ReportStatus::class)],
            'reportable_type' => ['nullable', Rule::in(['job_offer', 'company', 'user'])],
        ]);

        $reports = Report::query()
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->when($request->reportable_type, fn ($q, $t) => $q->where('reportable_type', $t))
            ->with(['reporter', 'assignee', 'reportable'])
            ->latest()
            ->paginate(30);

        return ReportResource::collection($reports);
    }

    public function show(Report $report): ReportResource
    {
        return new ReportResource($report->load(['reporter', 'assignee', 'reportable', 'actions.actor']));
    }

    /**
     * Traitement : nouveau → en cours → résolu / rejeté, avec motif.
     * Un signalement résolu peut appliquer une sanction : suspendre ou clôturer l'offre, suspendre
     * l'entreprise (et retirer ses offres) ou suspendre le compte (permission users.manage).
     */
    public function update(Request $request, Report $report): ReportResource
    {
        $data = $request->validate([
            'status' => ['required', Rule::enum(ReportStatus::class)],
            'note' => ['required_if:status,resolved,rejected', 'nullable', 'string', 'max:2000'],
            'sanction' => ['sometimes', 'nullable', Rule::in(ReportService::SANCTIONS)],
            'assign_to_me' => ['sometimes', 'boolean'],
        ]);

        $this->service->decide(
            $report->load('reportable'),
            $request->user(),
            ReportStatus::from($data['status']),
            $data['note'] ?? null,
            $data['sanction'] ?? 'none',
            $request->boolean('assign_to_me'),
        );

        return new ReportResource($report->load(['actions', 'reporter', 'assignee']));
    }
}
