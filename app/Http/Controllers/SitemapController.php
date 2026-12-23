<?php

namespace App\Http\Controllers;

use App\Services\Seo\Sitemap;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    public function index(Sitemap $sitemap): Response
    {
        return $this->xml($sitemap->index());
    }

    public function section(Sitemap $sitemap, string $section): Response
    {
        return $this->xml($sitemap->section($section));
    }

    private function xml(string $body): Response
    {
        return response($body, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
