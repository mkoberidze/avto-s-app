<?php

namespace App\Http\Controllers;

use App\Services\Catalog\FeedClient;
use App\Services\Catalog\FeedException;
use Illuminate\Http\JsonResponse;

/**
 * Relays the Neotech feeds from the (IP-whitelisted) production server so a
 * local install can sync. Protected by AuthenticateCatalogFeedProxy.
 */
class CatalogFeedProxyController extends Controller
{
    public function __construct(private readonly FeedClient $feeds) {}

    public function categories(): JsonResponse
    {
        return $this->relay((string) config('catalog.categories_url'), 'categories');
    }

    public function products(): JsonResponse
    {
        return $this->relay((string) config('catalog.products_url'), 'products');
    }

    private function relay(string $url, string $label): JsonResponse
    {
        try {
            return response()->json($this->feeds->fetchRemote($url));
        } catch (FeedException $e) {
            return response()->json(['message' => $this->upstreamError($e, $label)], 502);
        }
    }

    private function upstreamError(FeedException $e, string $label): string
    {
        if ($e->kind === FeedException::INVALID) {
            return "Upstream {$label} feed is empty or not a JSON array.";
        }
        if ($e->httpStatus !== null) {
            return "Upstream {$label} feed returned HTTP {$e->httpStatus}.";
        }

        report($e->getPrevious() ?? $e);

        return "Could not fetch the upstream {$label} feed.";
    }
}
