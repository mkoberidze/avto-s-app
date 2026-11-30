<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

class CatalogFeedProxyController extends Controller
{
    public function categories(): JsonResponse
    {
        return $this->feed((string) config('catalog.categories_url'), 'categories');
    }

    public function products(): JsonResponse
    {
        return $this->feed((string) config('catalog.products_url'), 'products');
    }

    private function feed(string $url, string $label): JsonResponse
    {
        try {
            $response = Http::timeout((int) config('catalog.timeout', 60))
                ->retry(2, 200)
                ->get($url);
        } catch (RequestException $exception) {
            return response()->json([
                'message' => "Upstream {$label} feed returned HTTP {$exception->response->status()}.",
            ], 502);
        } catch (\Throwable $exception) {
            report($exception);

            return response()->json([
                'message' => "Could not fetch the upstream {$label} feed.",
            ], 502);
        }

        if (! $response->successful()) {
            return response()->json([
                'message' => "Upstream {$label} feed returned HTTP {$response->status()}.",
            ], 502);
        }

        $data = json_decode($response->body(), true);
        if (! is_array($data) || $data === [] || ! array_is_list($data)) {
            return response()->json([
                'message' => "Upstream {$label} feed is empty or not a JSON array.",
            ], 502);
        }

        return response()->json($data);
    }
}
