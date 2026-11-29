<?php

namespace App\Services;

use App\Enums\ContractType;
use App\Enums\EducationLevel;
use App\Enums\JobOfferType;
use App\Models\City;
use App\Models\Company;
use App\Models\JobOffer;
use App\Models\Sector;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Données de référencement prêtes à injecter par le frontend :
 * balises meta, Open Graph, Twitter, données structurées schema.org (JSON-LD)
 * et plan du site. Les URL pointent vers le site public (config zaoki.seo).
 */
class SeoService
{
    private const ROBOTS_INDEX = 'index, follow, max-snippet:-1, max-image-preview:large';

    private const ROBOTS_NOINDEX = 'noindex, follow';

    // ================================================================ Offres

    public function jobOffer(JobOffer $job): array
    {
        $job->loadMissing(['company.city', 'city.department', 'sector', 'skills']);

        $company = $job->company->public_name;
        $city = $job->city?->name ?? $job->company->city?->name;
        $title = $this->title([
            "{$job->title} – {$company}".($city ? " à {$city}" : ''),
            "{$job->title} – {$company}",
            $job->title,
        ]);

        // Le type de contrat n'apporte rien pour un stage, une alternance ou une mission (déjà dit par le type)
        $showContract = $job->contract_type && in_array($job->type, [JobOfferType::Job, JobOfferType::FirstJob], true);
        $intro = $job->type->label()
            .($showContract ? " en {$job->contract_type->label()}" : '')
            .($city ? " à {$city}" : '')
            ." chez {$company}. ";
        $description = $this->limit($intro.($job->summary ?: $job->description), $this->cfg('description_max'));
        $url = $this->url('job', ['slug' => $job->slug]);
        $open = $job->isOpenForApplications();

        return [
            'title' => $title,
            'description' => $description,
            'canonical_url' => $url,
            'robots' => $open ? self::ROBOTS_INDEX : self::ROBOTS_NOINDEX,
            'open_graph' => $this->openGraph($title, $description, $url, 'website'),
            'twitter' => $this->twitter($title, $description),
            'json_ld' => array_values(array_filter([
                $open ? $this->jobPostingSchema($job, $url) : null,
                $this->breadcrumbSchema(array_filter([
                    ['Accueil', $this->url('home')],
                    ['Offres', $this->url('jobs')],
                    $job->city ? [$job->city->name, $this->url('jobs_by_city', ['city' => $job->city->slug])] : null,
                    [$job->title, $url],
                ])),
            ])),
        ];
    }

    /**
     * Données structurées JobPosting (Google pour l'emploi).
     *
     * @see https://developers.google.com/search/docs/appearance/structured-data/job-posting
     */
    public function jobPostingSchema(JobOffer $job, string $url): array
    {
        $company = $job->company;
        $city = $job->city ?? $company->city;

        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'JobPosting',
            'title' => $job->title,
            'description' => $job->description, // HTML autorisé par Google, déjà nettoyé (SafeHtml)
            'datePosted' => ($job->published_at ?? $job->created_at)->toIso8601String(),
            'validThrough' => $job->expires_at?->toIso8601String(),
            'employmentType' => $this->employmentType($job),
            'hiringOrganization' => array_filter([
                '@type' => 'Organization',
                'name' => $company->public_name,
                'sameAs' => $company->website,
                'url' => $this->url('company', ['slug' => $company->slug]),
            ]),
            'identifier' => [
                '@type' => 'PropertyValue',
                'name' => $company->public_name,
                'value' => 'CE-'.$job->id,
            ],
            'directApply' => true,
            'url' => $url,
            'industry' => $job->sector?->name,
            'totalJobOpenings' => $job->positions,
            'skills' => $job->skills->isNotEmpty() ? $job->skills->pluck('name')->implode(', ') : null,
        ];

        $address = array_filter([
            '@type' => 'PostalAddress',
            'streetAddress' => $job->location,
            'addressLocality' => $city?->name,
            'addressRegion' => $city?->department?->name,
            'addressCountry' => $this->cfg('country_code'),
        ]);
        $schema['jobLocation'] = ['@type' => 'Place', 'address' => $address];

        if ($job->is_remote) {
            $schema['jobLocationType'] = 'TELECOMMUTE';
            $schema['applicantLocationRequirements'] = ['@type' => 'Country', 'name' => 'République du Congo'];
        }

        if (($job->salary_min || $job->salary_max) && ($unit = $this->salaryUnit($job->salary_period))) {
            $schema['baseSalary'] = [
                '@type' => 'MonetaryAmount',
                'currency' => $job->salary_currency,
                'value' => array_filter([
                    '@type' => 'QuantitativeValue',
                    // Fourchette → minValue/maxValue ; montant unique → value
                    'minValue' => $job->salary_min && $job->salary_max ? $job->salary_min : null,
                    'maxValue' => $job->salary_min && $job->salary_max ? $job->salary_max : null,
                    'value' => $job->salary_min && $job->salary_max ? null : ($job->salary_min ?: $job->salary_max),
                    'unitText' => $unit,
                ], fn ($v) => $v !== null),
            ];
        }

        if ($credential = $this->credentialCategory($job->education_level)) {
            $schema['educationRequirements'] = ['@type' => 'EducationalOccupationalCredential', 'credentialCategory' => $credential];
        }

        if ($job->min_experience_years !== null) {
            $schema['experienceRequirements'] = $job->min_experience_years === 0
                ? 'no requirements'
                : ['@type' => 'OccupationalExperienceRequirements', 'monthsOfExperience' => $job->min_experience_years * 12];
        }

        return array_filter($schema, fn ($v) => $v !== null);
    }

    // ============================================================ Entreprises

    public function company(Company $company, int $openJobs): array
    {
        $company->loadMissing(['city.department', 'sector']);

        $city = $company->city?->name;
        $title = $this->title([
            "{$company->public_name} : offres d'emploi".($city ? " à {$city}" : ''),
            "{$company->public_name} : offres d'emploi",
            $company->public_name,
        ]);
        $jobsText = $openJobs > 0 ? "$openJobs offre(s) d'emploi ouverte(s)" : 'Aucune offre ouverte pour le moment';
        $description = $this->limit(
            "{$jobsText} chez {$company->public_name}".($company->sector ? ", {$company->sector->name}" : '').($city ? " à {$city}" : '').'. '.($company->description ?? ''),
            $this->cfg('description_max'),
        );
        $url = $this->url('company', ['slug' => $company->slug]);

        // Une fiche sans offre ni vérification est un contenu trop mince pour être indexé
        $indexable = $openJobs > 0 || $company->isVerified();

        return [
            'title' => $title,
            'description' => $description,
            'canonical_url' => $url,
            'robots' => $indexable ? self::ROBOTS_INDEX : self::ROBOTS_NOINDEX,
            'open_graph' => $this->openGraph($title, $description, $url, 'profile'),
            'twitter' => $this->twitter($title, $description),
            'json_ld' => [
                array_filter([
                    '@context' => 'https://schema.org',
                    '@type' => 'Organization',
                    'name' => $company->public_name,
                    'legalName' => $company->isVerified() ? $company->legal_name : null,
                    'url' => $url,
                    'sameAs' => $company->website,
                    'description' => $company->description ? $this->limit($company->description, 300) : null,
                    'address' => $city ? array_filter([
                        '@type' => 'PostalAddress',
                        'streetAddress' => $company->address,
                        'addressLocality' => $city,
                        'addressRegion' => $company->city?->department?->name,
                        'addressCountry' => $this->cfg('country_code'),
                    ]) : null,
                ]),
                $this->breadcrumbSchema([
                    ['Accueil', $this->url('home')],
                    ['Entreprises', $this->url('jobs')],
                    [$company->public_name, $url],
                ]),
            ],
        ];
    }

    // ========================================================== Pages de liste

    /**
     * SEO des pages de liste. Seules les pages d'atterrissage à UN critère
     * (ville, type ou secteur) et la liste générale sont indexables ; une
     * recherche libre ou des filtres combinés ne le sont pas (contenu dupliqué).
     */
    public function listing(array $filters, LengthAwarePaginator $paginator): array
    {
        $page = max(1, (int) $paginator->currentPage());
        $landingKeys = array_values(array_intersect(array_keys(array_filter($filters, fn ($v) => $v !== null && $v !== '')), ['city', 'type', 'sector']));
        $otherFilters = array_diff(array_keys(array_filter($filters, fn ($v) => $v !== null && $v !== '')), ['city', 'type', 'sector', 'per_page', 'sort', 'page']);

        $city = isset($filters['city']) ? City::where('slug', $filters['city'])->first() : null;
        $sector = isset($filters['sector']) ? Sector::where('slug', $filters['sector'])->first() : null;
        $type = isset($filters['type']) ? JobOfferType::tryFrom($filters['type']) : null;

        $isLanding = count($landingKeys) <= 1 && $otherFilters === [];
        [$heading, $base] = match (true) {
            $landingKeys === ['city'] && $city !== null => ["Offres d'emploi à {$city->name}", $this->url('jobs_by_city', ['city' => $city->slug])],
            $landingKeys === ['type'] && $type !== null => [$this->typeHeading($type), $this->url('jobs_by_type', ['type' => $type->value])],
            $landingKeys === ['sector'] && $sector !== null => ["Offres d'emploi : {$sector->name}", $this->url('jobs_by_sector', ['sector' => $sector->slug])],
            default => ["Offres d'emploi, de stage et de premier emploi au Congo", $this->url('jobs')],
        };
        $isLanding = $isLanding && ($landingKeys === [] || $base !== $this->url('jobs'));

        $canonical = $isLanding && $page > 1 ? $base.'?page='.$page : $base;
        $title = $this->title([$heading.($page > 1 ? " – page $page" : '').' | '.$this->cfg('site_name'), $heading]);
        $description = $this->limit(
            "{$heading} : consultez les offres récentes et postulez en ligne gratuitement sur {$this->cfg('site_name')}.",
            $this->cfg('description_max'),
        );

        return [
            'title' => $title,
            'heading' => $heading,
            'description' => $description,
            'canonical_url' => $canonical,
            'robots' => $isLanding ? self::ROBOTS_INDEX : self::ROBOTS_NOINDEX,
            'open_graph' => $this->openGraph($title, $description, $canonical, 'website'),
            'twitter' => $this->twitter($title, $description),
        ];
    }

    // ============================================================= Plan du site

    /** Plan du site XML (mis en cache 30 minutes). */
    public function sitemap(): string
    {
        return Cache::remember('seo:sitemap', now()->addMinutes(30), function () {
            $urls = [
                [$this->url('home'), now(), 'daily', '1.0'],
                [$this->url('jobs'), JobOffer::publiclyVisible()->max('published_at'), 'hourly', '0.9'],
            ];

            $open = JobOffer::publiclyVisible();

            City::whereIn('id', (clone $open)->select('city_id'))->orderBy('name')->get(['slug'])
                ->each(function ($c) use (&$urls) {
                    $urls[] = [$this->url('jobs_by_city', ['city' => $c->slug]), null, 'daily', '0.8'];
                });

            (clone $open)->select('type')->distinct()->pluck('type')
                ->each(function ($t) use (&$urls) {
                    $urls[] = [$this->url('jobs_by_type', ['type' => $t instanceof JobOfferType ? $t->value : $t]), null, 'daily', '0.7'];
                });

            Sector::whereIn('id', (clone $open)->select('sector_id'))->orderBy('name')->get(['slug'])
                ->each(function ($s) use (&$urls) {
                    $urls[] = [$this->url('jobs_by_sector', ['sector' => $s->slug]), null, 'daily', '0.7'];
                });

            (clone $open)->latest('published_at')->limit(45000)->get(['slug', 'updated_at'])
                ->each(function ($j) use (&$urls) {
                    $urls[] = [$this->url('job', ['slug' => $j->slug]), $j->updated_at, 'daily', '0.8'];
                });

            Company::where(fn ($q) => $q->where('verification_status', 'verified')
                ->orWhereIn('id', JobOffer::publiclyVisible()->select('company_id')))
                ->get(['slug', 'updated_at'])
                ->each(function ($c) use (&$urls) {
                    $urls[] = [$this->url('company', ['slug' => $c->slug]), $c->updated_at, 'weekly', '0.6'];
                });

            $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";

            foreach ($urls as [$loc, $lastmod, $freq, $priority]) {
                $xml .= '  <url><loc>'.htmlspecialchars($loc, ENT_XML1).'</loc>'
                    .($lastmod ? '<lastmod>'.now()->parse($lastmod)->toAtomString().'</lastmod>' : '')
                    ."<changefreq>$freq</changefreq><priority>$priority</priority></url>\n";
            }

            return $xml.'</urlset>'."\n";
        });
    }

    public static function forgetSitemap(): void
    {
        Cache::forget('seo:sitemap');
    }

    // ================================================================= Outils

    public function url(string $key, array $params = []): string
    {
        $path = $this->cfg("paths.$key");

        foreach ($params as $name => $value) {
            $path = str_replace('{'.$name.'}', rawurlencode((string) $value), $path);
        }

        return $this->cfg('site_url').($path === '/' ? '/' : $path);
    }

    private function openGraph(string $title, string $description, string $url, string $type): array
    {
        $image = $this->absolute($this->cfg('default_image'));

        return [
            'og:type' => $type,
            'og:site_name' => $this->cfg('site_name'),
            'og:locale' => $this->cfg('locale'),
            'og:title' => $title,
            'og:description' => $description,
            'og:url' => $url,
            'og:image' => $image,
            'og:image:width' => 1200,
            'og:image:height' => 630,
        ];
    }

    private function twitter(string $title, string $description): array
    {
        return array_filter([
            'twitter:card' => 'summary_large_image',
            'twitter:site' => $this->cfg('twitter_handle'),
            'twitter:title' => $title,
            'twitter:description' => $description,
            'twitter:image' => $this->absolute($this->cfg('default_image')),
        ]);
    }

    private function breadcrumbSchema(array $items): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => array_map(fn ($item, $i) => [
                '@type' => 'ListItem',
                'position' => $i + 1,
                'name' => $item[0],
                'item' => $item[1],
            ], array_values($items), array_keys(array_values($items))),
        ];
    }

    /** Premier titre qui tient dans la limite ; sinon le dernier, tronqué. */
    private function title(array $candidates): string
    {
        $max = $this->cfg('title_max');
        $suffix = ' | '.$this->cfg('site_name');

        foreach ($candidates as $candidate) {
            if (mb_strlen($candidate.$suffix) <= $max && ! str_contains($candidate, ' | ')) {
                return $candidate.$suffix;
            }
            if (mb_strlen($candidate) <= $max) {
                return $candidate;
            }
        }

        return $this->limit(end($candidates), $max);
    }

    /** Texte brut, espaces normalisés, coupé à la fin d'un mot. */
    private function limit(string $text, int $max): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace(['</p>', '<br>', '<br/>', '</li>'], ' ', $text)), ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        if (mb_strlen($text) <= $max) {
            return $text;
        }

        $cut = mb_substr($text, 0, $max - 1);
        $space = mb_strrpos($cut, ' ');

        return rtrim($space > $max * 0.6 ? mb_substr($cut, 0, $space) : $cut, ' ,.;:–-').'…';
    }

    private function absolute(string $url): string
    {
        return Str::startsWith($url, ['http://', 'https://']) ? $url : $this->cfg('site_url').'/'.ltrim($url, '/');
    }

    private function employmentType(JobOffer $job): string
    {
        if ($job->type === JobOfferType::Internship) {
            return 'INTERN';
        }

        return match ($job->contract_type) {
            ContractType::Cdi => 'FULL_TIME',
            ContractType::Cdd, ContractType::Interim => 'TEMPORARY',
            ContractType::Internship => 'INTERN',
            ContractType::Freelance => 'CONTRACTOR',
            default => 'OTHER',
        };
    }

    private function salaryUnit(?string $period): ?string
    {
        return match ($period) {
            'hour' => 'HOUR',
            'day' => 'DAY',
            'month' => 'MONTH',
            default => null, // « mission » n'a pas d'équivalent schema.org
        };
    }

    private function credentialCategory(?EducationLevel $level): ?string
    {
        return match ($level) {
            EducationLevel::Bac, EducationLevel::Bepc, EducationLevel::Cepe => 'high school',
            EducationLevel::Bac2 => 'associate degree',
            EducationLevel::Licence => 'bachelor degree',
            EducationLevel::Master, EducationLevel::Doctorate => 'postgraduate degree',
            default => null,
        };
    }

    private function typeHeading(JobOfferType $type): string
    {
        return match ($type) {
            JobOfferType::Job => "Offres d'emploi au Congo",
            JobOfferType::Internship => 'Offres de stage au Congo',
            JobOfferType::FirstJob => 'Offres de premier emploi au Congo',
            JobOfferType::Apprenticeship => "Offres d'alternance au Congo",
            JobOfferType::Mission => 'Missions et prestations au Congo',
        };
    }

    private function cfg(string $key): mixed
    {
        return config("zaoki.seo.$key");
    }
}
