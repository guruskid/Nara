<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use Illuminate\Http\Response;

class SeoController extends Controller
{
    public function sitemap(): Response
    {
        $pages = [
            ['route' => 'home', 'priority' => '1.0', 'changefreq' => 'weekly'],
            ['route' => 'how-it-works', 'priority' => '0.9', 'changefreq' => 'monthly'],
            ['route' => 'pricing', 'priority' => '0.9', 'changefreq' => 'weekly'],
            ['route' => 'ngn', 'priority' => '0.8', 'changefreq' => 'monthly'],
            ['route' => 'usd', 'priority' => '0.8', 'changefreq' => 'monthly'],
            ['route' => 'developers', 'priority' => '0.8', 'changefreq' => 'monthly'],
            ['route' => 'track', 'priority' => '0.7', 'changefreq' => 'monthly'],
            ['route' => 'faq', 'priority' => '0.7', 'changefreq' => 'monthly'],
            ['route' => 'security', 'priority' => '0.6', 'changefreq' => 'monthly'],
            ['route' => 'status', 'priority' => '0.4', 'changefreq' => 'daily'],
            ['route' => 'contact', 'priority' => '0.6', 'changefreq' => 'yearly'],
            ['route' => 'coming-soon', 'priority' => '0.4', 'changefreq' => 'monthly'],
            ['route' => 'terms', 'priority' => '0.3', 'changefreq' => 'yearly'],
            ['route' => 'privacy', 'priority' => '0.3', 'changefreq' => 'yearly'],
            ['route' => 'refunds', 'priority' => '0.3', 'changefreq' => 'yearly'],
        ];

        $urls = collect($pages)->map(fn (array $page): array => [
            'loc' => route($page['route']),
            'lastmod' => now()->toDateString(),
            'changefreq' => $page['changefreq'],
            'priority' => $page['priority'],
        ])->all();

        return response()->view('seo.sitemap', ['urls' => $urls])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }
}
