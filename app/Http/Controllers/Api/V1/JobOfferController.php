<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ContractType;
use App\Enums\EducationLevel;
use App\Enums\JobOfferStatus;
use App\Enums\JobOfferType;
use App\Http\Controllers\Controller;
use App\Http\Resources\JobOfferResource;
use App\Models\JobOffer;
use App\Services\SeoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Recherche et consultation publiques des offres. */
class JobOfferController extends Controller
{
    public function __construct(private SeoService $seo) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],         // slug de ville
            'sector' => ['nullable', 'string', 'max:100'],       // slug de secteur
            'type' => ['nullable', Rule::enum(JobOfferType::class)],
            'contract_type' => ['nullable', Rule::enum(ContractType::class)],
            'education_level' => ['nullable', Rule::enum(EducationLevel::class)],
            'company' => ['nullable', 'string', 'max:150'],      // slug d'entreprise
            'published_since' => ['nullable', 'integer', 'in:1,7,30'], // jours
            'is_remote' => ['nullable', 'boolean'],
            'sort' => ['nullable', Rule::in(['recent', 'relevance'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $query = JobOffer::query()
            ->publiclyVisible()
            ->with(['company.city', 'city', 'sector', 'skills']);

        if ($term = $filters['q'] ?? null) {
            if (DB::getDriverName() === 'mysql' && mb_strlen($term) >= 3) {
                // Pertinence simple via l'index FULLTEXT (pas de classement « intelligent » en V1)
                $query->whereFullText(['title', 'description'], $term);
            } else {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
                $query->where(fn ($q) => $q->where('title', 'like', $like)->orWhere('description', 'like', $like));
            }
        }

        $query
            ->when($filters['city'] ?? null, fn ($q, $v) => $q->whereHas('city', fn ($c) => $c->where('slug', $v)))
            ->when($filters['sector'] ?? null, fn ($q, $v) => $q->whereHas('sector', fn ($c) => $c->where('slug', $v)))
            ->when($filters['company'] ?? null, fn ($q, $v) => $q->whereHas('company', fn ($c) => $c->where('slug', $v)))
            ->when($filters['type'] ?? null, fn ($q, $v) => $q->where('type', $v))
            ->when($filters['contract_type'] ?? null, fn ($q, $v) => $q->where('contract_type', $v))
            ->when($filters['education_level'] ?? null, fn ($q, $v) => $q->where('education_level', $v))
            ->when($filters['published_since'] ?? null, fn ($q, $v) => $q->where('published_at', '>=', now()->subDays($v)))
            ->when(isset($filters['is_remote']), fn ($q) => $q->where('is_remote', (bool) $filters['is_remote']));

        if (($filters['sort'] ?? 'recent') === 'recent' || empty($filters['q'])) {
            $query->orderByDesc('is_featured')->orderByDesc('published_at');
        }

        $page = $query->paginate($filters['per_page'] ?? 20)->withQueryString();

        return JobOfferResource::collection($page)->additional([
            'seo' => $this->seo->listing([...$filters, 'page' => $request->input('page')], $page),
        ]);
    }

    /**
     * Détail public d'une offre.
     * - ouverte : 200 + bloc `seo` (meta, Open Graph, JSON-LD JobPosting) ;
     * - publiée par le passé puis expirée ou clôturée : 410 Gone + offres similaires,
     *   pour que Google la retire de l'index tout en gardant le visiteur ;
     * - jamais publiée, suspendue ou supprimée : 404.
     */
    public function show(string $slug): JsonResponse|JobOfferResource
    {
        $job = JobOffer::where('slug', $slug)
            ->with(['company.city', 'company.sector', 'city.department', 'sector', 'skills'])
            ->firstOrFail();

        if ($job->status === JobOfferStatus::Published && $job->isOpenForApplications()) {
            JobOffer::whereKey($job->id)->increment('views_count');

            return (new JobOfferResource($job))->additional(['seo' => $this->seo->jobOffer($job)]);
        }

        $wasPublic = $job->published_at !== null
            && in_array($job->status, [JobOfferStatus::Expired, JobOfferStatus::Closed, JobOfferStatus::Published], true);

        abort_unless($wasPublic, 404);

        $similar = JobOffer::publiclyVisible()
            ->whereKeyNot($job->id)
            ->where(fn ($q) => $q->where('city_id', $job->city_id)->orWhere('type', $job->type->value))
            ->with(['company', 'city'])
            ->latest('published_at')
            ->limit(6)
            ->get();

        return response()->json([
            'message' => 'Cette offre n’est plus disponible.',
            'data' => [
                'slug' => $job->slug,
                'title' => $job->title,
                'company' => ['public_name' => $job->company->public_name, 'slug' => $job->company->slug],
                'city' => $job->city?->only(['id', 'name', 'slug']),
                'closed_at' => $job->closed_at ?? $job->expires_at,
            ],
            'similar' => JobOfferResource::collection($similar),
            'seo' => [...$this->seo->jobOffer($job), 'robots' => 'noindex, follow'],
        ], 410);
    }
}
