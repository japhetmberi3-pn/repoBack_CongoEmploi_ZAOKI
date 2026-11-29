<?php

namespace App\Http\Controllers\Api\V1\Recruiter;

use App\Enums\ProfileVisibility;
use App\Http\Controllers\Controller;
use App\Http\Resources\CandidateProfileResource;
use App\Models\CandidateProfile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Recherche de profils par les recruteurs, en respectant la visibilité choisie :
 * « public » pour tout recruteur, « verified_recruiters » si le recruteur
 * appartient à une entreprise vérifiée. Les profils privés n'apparaissent jamais.
 */
class CandidateSearchController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'city_id' => ['nullable', 'integer'],
            'skill' => ['nullable', 'string', 'max:60'],
        ]);

        $isVerifiedRecruiter = $request->user()->activeCompanies()->where('verification_status', 'verified')->exists();
        $visibilities = [ProfileVisibility::Public->value];

        if ($isVerifiedRecruiter) {
            $visibilities[] = ProfileVisibility::VerifiedRecruiters->value;
        }

        $profiles = CandidateProfile::whereIn('visibility', $visibilities)
            ->whereHas('user', fn ($q) => $q->where('status', 'active'))
            ->when($request->q, function ($q, $term) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
                $q->where(fn ($w) => $w->where('headline', 'like', $like)->orWhere('bio', 'like', $like));
            })
            ->when($request->city_id, fn ($q, $id) => $q->where('city_id', $id))
            ->when($request->skill, fn ($q, $s) => $q->whereHas('skills', fn ($k) => $k->where('slug', str($s)->slug())))
            ->with(['user', 'city', 'skills'])
            ->latest('updated_at')
            ->paginate(20);

        return CandidateProfileResource::collection($profiles);
    }
}
