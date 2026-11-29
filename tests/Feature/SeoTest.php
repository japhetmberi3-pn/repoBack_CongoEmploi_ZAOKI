<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Company;
use App\Models\JobOffer;
use App\Models\Skill;
use Tests\TestCase;

class SeoTest extends TestCase
{
    private function openJob(array $attributes = []): JobOffer
    {
        $company = Company::factory()->verified()->create([
            'public_name' => 'Congo Tech Solutions',
            'city_id' => City::where('slug', 'brazzaville')->value('id'),
            'website' => 'https://congotech.example',
        ]);

        $job = JobOffer::factory()->published()->for($company)->create([
            'title' => 'Comptable confirmé',
            'type' => 'job',
            'contract_type' => 'cdi',
            'city_id' => $company->city_id,
            'salary_min' => 250000,
            'salary_max' => 400000,
            'salary_period' => 'month',
            'education_level' => 'licence',
            'min_experience_years' => 3,
            'description' => '<p>Tenue de la comptabilité générale et des déclarations fiscales.</p><ul><li>Bilan</li></ul>',
            ...$attributes,
        ]);
        $job->skills()->attach(Skill::where('slug', 'comptabilite')->value('id'));

        return $job;
    }

    public function test_open_job_has_complete_seo_and_valid_job_posting(): void
    {
        $job = $this->openJob();

        $seo = $this->getJson("/api/v1/jobs/{$job->slug}")->assertOk()->json('seo');

        $this->assertLessThanOrEqual(60, mb_strlen($seo['title']));
        $this->assertStringContainsString('Comptable confirmé', $seo['title']);
        $this->assertLessThanOrEqual(158, mb_strlen($seo['description']));
        $this->assertStringContainsString('Brazzaville', $seo['description']);
        $this->assertStringNotContainsString('<', $seo['description']);
        $this->assertSame(config('zaoki.seo.site_url')."/offres/{$job->slug}", $seo['canonical_url']);
        $this->assertStringStartsWith('index', $seo['robots']);
        $this->assertSame($seo['canonical_url'], $seo['open_graph']['og:url']);
        $this->assertStringStartsWith('http', $seo['open_graph']['og:image']);

        $posting = collect($seo['json_ld'])->firstWhere('@type', 'JobPosting');
        $this->assertNotNull($posting, 'JSON-LD JobPosting absent');

        // Propriétés exigées par Google pour l'emploi
        foreach (['title', 'description', 'datePosted', 'hiringOrganization', 'jobLocation', 'validThrough'] as $required) {
            $this->assertArrayHasKey($required, $posting, "Propriété requise manquante : $required");
        }

        $this->assertSame('FULL_TIME', $posting['employmentType']);
        $this->assertSame('Congo Tech Solutions', $posting['hiringOrganization']['name']);
        $this->assertSame('Brazzaville', $posting['jobLocation']['address']['addressLocality']);
        $this->assertSame('CG', $posting['jobLocation']['address']['addressCountry']);
        $this->assertSame(['@type' => 'QuantitativeValue', 'minValue' => 250000, 'maxValue' => 400000, 'unitText' => 'MONTH'], $posting['baseSalary']['value']);
        $this->assertSame('XAF', $posting['baseSalary']['currency']);
        $this->assertSame('bachelor degree', $posting['educationRequirements']['credentialCategory']);
        $this->assertSame(36, $posting['experienceRequirements']['monthsOfExperience']);
        $this->assertTrue($posting['directApply']);

        $breadcrumb = collect($seo['json_ld'])->firstWhere('@type', 'BreadcrumbList');
        $this->assertSame(['Accueil', 'Offres', 'Brazzaville', 'Comptable confirmé'], array_column($breadcrumb['itemListElement'], 'name'));

        // Le JSON-LD doit pouvoir être injecté tel quel dans <script type="application/ld+json">
        $this->assertNotFalse(json_encode($seo['json_ld'], JSON_THROW_ON_ERROR));
    }

    public function test_internship_and_remote_job_mapping(): void
    {
        $job = $this->openJob(['type' => 'internship', 'contract_type' => 'internship', 'is_remote' => true, 'salary_min' => null, 'salary_max' => null]);

        $posting = collect($this->getJson("/api/v1/jobs/{$job->slug}")->json('seo.json_ld'))->firstWhere('@type', 'JobPosting');

        $this->assertSame('INTERN', $posting['employmentType']);
        $this->assertSame('TELECOMMUTE', $posting['jobLocationType']);
        $this->assertArrayHasKey('applicantLocationRequirements', $posting);
        $this->assertArrayNotHasKey('baseSalary', $posting);
    }

    public function test_expired_or_closed_job_returns_410_with_similar_offers(): void
    {
        $job = $this->openJob();
        $other = $this->openJob(['title' => 'Assistant comptable']);
        $job->forceFill(['status' => 'expired'])->save();

        $response = $this->getJson("/api/v1/jobs/{$job->slug}")->assertStatus(410);

        $response->assertJsonPath('data.slug', $job->slug);
        $this->assertSame('noindex, follow', $response->json('seo.robots'));
        $this->assertNull(collect($response->json('seo.json_ld'))->firstWhere('@type', 'JobPosting'), 'Pas de JobPosting pour une offre expirée');
        $this->assertContains($other->slug, array_column($response->json('similar'), 'slug'));

        $job->forceFill(['status' => 'closed'])->save();
        $this->getJson("/api/v1/jobs/{$job->slug}")->assertStatus(410);
    }

    public function test_never_published_or_suspended_job_returns_404(): void
    {
        $draft = JobOffer::factory()->for(Company::factory()->verified())->create();
        $suspended = $this->openJob();
        $suspended->forceFill(['status' => 'suspended'])->save();

        $this->getJson("/api/v1/jobs/{$draft->slug}")->assertNotFound();
        $this->getJson("/api/v1/jobs/{$suspended->slug}")->assertNotFound();
    }

    public function test_listing_pages_index_only_single_criterion_landings(): void
    {
        $this->openJob();
        $site = config('zaoki.seo.site_url');

        $city = $this->getJson('/api/v1/jobs?city=brazzaville')->assertOk()->json('seo');
        $this->assertSame("Offres d'emploi à Brazzaville", $city['heading']);
        $this->assertSame("$site/emplois/brazzaville", $city['canonical_url']);
        $this->assertStringStartsWith('index', $city['robots']);

        $type = $this->getJson('/api/v1/jobs?type=internship')->json('seo');
        $this->assertSame("$site/offres/type/internship", $type['canonical_url']);
        $this->assertStringStartsWith('index', $type['robots']);

        // Recherche libre ou filtres combinés : pas d'indexation, canonique vers la liste générale
        $search = $this->getJson('/api/v1/jobs?q=comptable')->json('seo');
        $this->assertSame('noindex, follow', $search['robots']);
        $this->assertSame("$site/offres", $search['canonical_url']);
        $this->assertSame('noindex, follow', $this->getJson('/api/v1/jobs?city=brazzaville&type=job')->json('seo.robots'));

        // Pagination : chaque page est sa propre URL canonique
        $this->assertSame("$site/emplois/brazzaville?page=2", $this->getJson('/api/v1/jobs?city=brazzaville&page=2')->json('seo.canonical_url'));
    }

    public function test_company_page_seo_and_thin_content_is_not_indexed(): void
    {
        $job = $this->openJob();

        $seo = $this->getJson("/api/v1/companies/{$job->company->slug}")->assertOk()->json('seo');
        $this->assertStringStartsWith('index', $seo['robots']);
        $this->assertSame('Organization', $seo['json_ld'][0]['@type']);
        $this->assertStringContainsString('1 offre', $seo['description']);

        $empty = Company::factory()->create(['verification_status' => 'unverified']);
        $this->assertSame('noindex, follow', $this->getJson("/api/v1/companies/{$empty->slug}")->json('seo.robots'));
    }

    public function test_sitemap_lists_open_jobs_landings_and_companies_only(): void
    {
        $open = $this->openJob();
        $expired = $this->openJob(['title' => 'Ancienne offre']);
        $expired->forceFill(['status' => 'expired'])->save();
        $draft = JobOffer::factory()->for($open->company)->create();
        $site = config('zaoki.seo.site_url');

        $response = $this->get('/api/v1/sitemap.xml')->assertOk();
        $this->assertStringContainsString('application/xml', $response->headers->get('Content-Type'));

        $xml = simplexml_load_string($response->getContent());
        $this->assertNotFalse($xml, 'XML invalide');
        $locs = [];
        foreach ($xml->url as $url) {
            $locs[] = (string) $url->loc;
        }

        $this->assertContains("$site/offres/{$open->slug}", $locs);
        $this->assertContains("$site/emplois/brazzaville", $locs);
        $this->assertContains("$site/entreprises/{$open->company->slug}", $locs);
        $this->assertNotContains("$site/offres/{$expired->slug}", $locs);
        $this->assertNotContains("$site/offres/{$draft->slug}", $locs);
    }

    public function test_api_itself_is_excluded_from_search_engines(): void
    {
        $this->getJson('/api/v1/jobs')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }
}
