<?php

namespace Tests\Feature\Api;

use App\Models\Resume;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FileUploadTest extends TestCase
{
    public function test_resume_is_stored_privately_with_random_name(): void
    {
        $candidate = $this->candidate();
        $id = $this->uploadResume($candidate);
        $resume = Resume::find($id);

        Storage::disk('private')->assertExists($resume->path);
        $this->assertStringNotContainsString('cv.pdf', $resume->path);
        $this->assertTrue($resume->is_default);
    }

    public function test_forbidden_formats_and_oversized_files_are_rejected(): void
    {
        $this->actingAs($this->candidate());

        $this->postJson('/api/v1/candidate/resumes', ['file' => UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload')])
            ->assertUnprocessable()->assertJsonValidationErrors('file');
        // Extension .pdf mais contenu non PDF
        $this->postJson('/api/v1/candidate/resumes', ['file' => UploadedFile::fake()->create('faux.pdf', 10, 'text/html')])
            ->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->postJson('/api/v1/candidate/resumes', ['file' => $this->pdf('gros.pdf', 6000)])
            ->assertUnprocessable()->assertJsonValidationErrors('file');
    }

    public function test_resume_download_is_restricted_to_its_owner(): void
    {
        $owner = $this->candidate();
        $id = $this->uploadResume($owner);

        $this->actingAs($owner)->get("/api/v1/candidate/resumes/$id/download")->assertOk();
        $this->actingAs($this->candidate())->getJson("/api/v1/candidate/resumes/$id/download")->assertForbidden();
    }

    public function test_deleting_resume_removes_file_but_keeps_application_snapshot(): void
    {
        $job = $this->publishedJob();
        $candidate = $this->candidate();
        $id = $this->uploadResume($candidate);
        $this->actingAs($candidate)->postJson('/api/v1/candidate/applications', ['job_offer_id' => $job->id])->assertCreated();
        $path = Resume::find($id)->path;

        $this->deleteJson("/api/v1/candidate/resumes/$id")->assertNoContent();

        Storage::disk('private')->assertMissing($path);
        Storage::disk('private')->assertExists($job->applications()->first()->resume_snapshot_path);
    }

    public function test_company_document_upload_triggers_pending_verification(): void
    {
        [$recruiter, $company] = $this->recruiterWithCompany(verified: false);

        $this->actingAs($recruiter)->postJson("/api/v1/companies/{$company->id}/documents", [
            'type' => 'rccm',
            'file' => $this->pdf('rccm.pdf'),
        ])->assertCreated()->assertJsonPath('data.status', 'pending');

        $this->assertSame('pending', $company->fresh()->verification_status->value);
        $this->assertDatabaseHas('company_verifications', ['company_id' => $company->id, 'to_status' => 'pending']);
    }
}
