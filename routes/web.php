<?php

use App\Http\Controllers\SitemapController;
use App\Http\Controllers\SpaPageController;
use App\Services\Seo\Sitemap;
use Illuminate\Support\Facades\Route;

Route::get('sitemap.xml', [SitemapController::class, 'index'])->name('sitemap.index');
Route::get('sitemaps/{section}.xml', [SitemapController::class, 'section'])
    ->whereIn('section', Sitemap::SECTIONS)
    ->name('sitemap.section');

// Every other path is a client route (resources/js/app/router.jsx). Excluded:
// the API, public storage, built assets (a missing chunk must be a real 404,
// not this page) and the static files.
Route::get('/{any?}', SpaPageController::class)
    ->where('any', '^(?!api(/|$))(?!storage/)(?!build/)(?!favicon\.ico$)(?!robots\.txt$).*$')
    ->name('spa');
