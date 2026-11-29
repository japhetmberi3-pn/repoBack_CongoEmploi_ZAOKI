<?php

namespace App\Http\Controllers\Api\V1\Candidate;

use App\Http\Requests\StoreResumeRequest;
use App\Http\Resources\ResumeResource;
use App\Models\Resume;
use App\Services\PrivateFileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ResumeController extends CandidateController
{
    private const MAX_RESUMES = 5;

    public function __construct(private PrivateFileService $files) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return ResumeResource::collection($this->profile($request)->resumes()->latest()->get());
    }

    public function store(StoreResumeRequest $request): JsonResponse
    {
        $profile = $this->profile($request);

        if ($profile->resumes()->count() >= self::MAX_RESUMES) {
            throw ValidationException::withMessages(['file' => 'Vous pouvez conserver au maximum '.self::MAX_RESUMES.' CV. Supprimez-en un.']);
        }

        $stored = $this->files->store($request->file('file'), "resumes/{$profile->id}");
        $isDefault = $request->boolean('is_default') || ! $profile->resumes()->exists();

        $resume = DB::transaction(function () use ($profile, $stored, $request, $isDefault) {
            if ($isDefault) {
                $profile->resumes()->update(['is_default' => false]);
            }

            return $profile->resumes()->create([
                ...$stored,
                'title' => $request->input('title') ?: pathinfo($stored['original_name'], PATHINFO_FILENAME),
                'is_default' => $isDefault,
            ]);
        });

        return (new ResumeResource($resume))->response()->setStatusCode(201);
    }

    public function setDefault(Request $request, Resume $resume): ResumeResource
    {
        Gate::authorize('manage', $resume);

        DB::transaction(function () use ($resume) {
            Resume::where('candidate_profile_id', $resume->candidate_profile_id)->update(['is_default' => false]);
            $resume->update(['is_default' => true]);
        });

        return new ResumeResource($resume);
    }

    /** Téléchargement contrôlé : aucune URL publique permanente. */
    public function download(Request $request, Resume $resume): StreamedResponse
    {
        Gate::authorize('manage', $resume);

        return $this->files->download($resume->disk, $resume->path, $resume->original_name);
    }

    /**
     * Suppression contrôlée : le fichier est supprimé, mais les candidatures déjà
     * envoyées conservent leur copie figée (resume_snapshot_path).
     */
    public function destroy(Request $request, Resume $resume): JsonResponse
    {
        Gate::authorize('manage', $resume);

        DB::transaction(function () use ($resume) {
            $this->files->delete($resume->disk, $resume->path);
            $resume->delete();

            if ($resume->is_default) {
                Resume::where('candidate_profile_id', $resume->candidate_profile_id)->latest()->first()?->update(['is_default' => true]);
            }
        });

        return response()->json(null, 204);
    }
}
