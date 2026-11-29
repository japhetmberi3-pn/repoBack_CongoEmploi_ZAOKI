<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CompanyResource;
use App\Http\Resources\JobOfferResource;
use App\Models\Company;
use App\Services\SeoService;
use Illuminate\Http\JsonResponse;

/** Fiche publique d'une entreprise et ses offres ouvertes. */
class CompanyController extends Controller
{
    public function show(string $slug, SeoService $seo): JsonResponse
    {
        $company = Company::where('slug', $slug)->with(['city', 'sector'])->firstOrFail();

        $jobs = $company->jobOffers()->publiclyVisible()->with(['city', 'skills'])->latest('published_at')->limit(50)->get();

        return response()->json([
            'data' => new CompanyResource($company),
            'jobs' => JobOfferResource::collection($jobs),
            'seo' => $seo->company($company, $jobs->count()),
        ]);
    }
}
