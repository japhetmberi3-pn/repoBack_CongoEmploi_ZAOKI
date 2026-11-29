<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\SeoService;
use Illuminate\Http\Response;

/**
 * Plan du site XML. À servir sur le domaine du site public :
 * le frontend réécrit https://<site>/sitemap.xml vers cette route.
 */
class SitemapController extends Controller
{
    public function __invoke(SeoService $seo): Response
    {
        return response($seo->sitemap(), 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=1800',
        ]);
    }
}
