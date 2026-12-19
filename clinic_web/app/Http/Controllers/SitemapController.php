<?php

namespace App\Http\Controllers;

use App\Models\CmsPage;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    /**
     * Public sitemap of the marketing home page and published CMS pages.
     */
    public function __invoke(): Response
    {
        $urls = [
            [
                'loc' => url('/'),
                'lastmod' => now()->toAtomString(),
            ],
        ];

        $pages = CmsPage::query()
            ->where('is_published', true)
            ->where('slug', '!=', 'home')
            ->orderBy('slug')
            ->get(['slug', 'updated_at']);

        foreach ($pages as $page) {
            $urls[] = [
                'loc' => $page->publicUrl(),
                'lastmod' => optional($page->updated_at)->toAtomString() ?? now()->toAtomString(),
            ];
        }

        $lines = [
            '<?xml version="1.0" encoding="UTF-8"?>',
            '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">',
        ];

        foreach ($urls as $url) {
            $lines[] = '    <url>';
            $lines[] = '        <loc>'.e($url['loc']).'</loc>';
            $lines[] = '        <lastmod>'.e($url['lastmod']).'</lastmod>';
            $lines[] = '    </url>';
        }

        $lines[] = '</urlset>';

        return response(implode("\n", $lines)."\n", 200)
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }
}
