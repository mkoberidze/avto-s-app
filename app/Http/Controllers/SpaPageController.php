<?php

namespace App\Http\Controllers;

use App\Services\Seo\PageResolver;
use App\Services\Seo\SearchTopics;
use App\Services\Seo\SeoPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Throwable;

/**
 * Serves the SPA shell for every storefront URL, with the server-rendered
 * head, JSON-LD and HTML snapshot search engines read, the right status
 * (404 for unknown pages) and 301s to canonical product/category URLs.
 */
class SpaPageController extends Controller
{
    public function __invoke(Request $request, PageResolver $pages, SearchTopics $topics): Response|RedirectResponse
    {
        try {
            $page = $pages->resolve($request);
            $intros = $topics->introsByCategory();
        } catch (Throwable $e) {
            // SEO extras must never take the shop down: serve the bare SPA shell.
            report($e);
            $page = new SeoPage(title: (string) config('seo.site_name'), indexable: false);
            $intros = [];
        }

        if ($page->redirectTo !== null) {
            $query = $request->getQueryString();

            return redirect($page->redirectTo.($query ? '?'.$query : ''), 301);
        }

        return response()->view('welcome', ['seo' => $page, 'categoryIntros' => $intros], $page->status);
    }
}
