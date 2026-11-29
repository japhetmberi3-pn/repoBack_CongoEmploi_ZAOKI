<?php

namespace App\Http\Controllers\Api\V1\Recruiter;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCompanyDocumentRequest;
use App\Http\Resources\CompanyDocumentResource;
use App\Models\Company;
use App\Models\CompanyDocument;
use App\Services\CompanyService;
use App\Services\PrivateFileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CompanyDocumentController extends Controller
{
    public function __construct(private CompanyService $service, private PrivateFileService $files) {}

    public function index(Request $request, Company $company): AnonymousResourceCollection
    {
        Gate::authorize('manage', $company);

        return CompanyDocumentResource::collection($company->documents()->latest()->get());
    }

    public function store(StoreCompanyDocumentRequest $request, Company $company): JsonResponse
    {
        Gate::authorize('manage', $company);

        $document = $this->service->uploadDocument(
            $company,
            $request->user(),
            $request->file('file'),
            $request->input('type'),
            $request->input('expires_at'),
        );

        return (new CompanyDocumentResource($document))->response()->setStatusCode(201);
    }

    public function download(Request $request, CompanyDocument $document): StreamedResponse
    {
        Gate::authorize('download', $document);

        return $this->files->download($document->disk, $document->path, $document->original_name);
    }
}
