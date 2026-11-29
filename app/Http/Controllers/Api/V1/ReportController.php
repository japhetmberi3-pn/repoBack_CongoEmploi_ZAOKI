<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreReportRequest;
use App\Services\ReportService;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\JsonResponse;

class ReportController extends Controller
{
    public function __construct(private ReportService $service) {}

    /** Signaler une offre, une entreprise ou un utilisateur (candidat, recruteur…). */
    public function store(StoreReportRequest $request): JsonResponse
    {
        $data = $request->validated();
        $modelClass = Relation::getMorphedModel($data['reportable_type']);
        $reportable = $modelClass::findOrFail($data['reportable_id']);

        $report = $this->service->create($request->user(), $reportable, $data['category'], $data['description']);

        return response()->json(['message' => 'Signalement transmis à la modération. Merci.', 'id' => $report->id], 201);
    }
}
