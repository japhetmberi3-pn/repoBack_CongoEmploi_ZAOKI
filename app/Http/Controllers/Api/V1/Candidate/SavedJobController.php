<?php

namespace App\Http\Controllers\Api\V1\Candidate;

use App\Http\Controllers\Controller;
use App\Http\Resources\JobOfferResource;
use App\Models\JobOffer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SavedJobController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return JobOfferResource::collection(
            $request->user()->savedJobOffers()->with(['company', 'city'])->latest('saved_job_offers.created_at')->paginate(20)
        );
    }

    public function store(Request $request, JobOffer $jobOffer): JsonResponse
    {
        abort_unless($jobOffer->isOpenForApplications(), 404);
        $request->user()->savedJobOffers()->syncWithoutDetaching([$jobOffer->id => ['created_at' => now()]]);

        return response()->json(['message' => 'Offre sauvegardée.'], 201);
    }

    public function destroy(Request $request, JobOffer $jobOffer): JsonResponse
    {
        $request->user()->savedJobOffers()->detach($jobOffer->id);

        return response()->json(null, 204);
    }
}
