<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Catalog\CatalogSynchronizer;
use Illuminate\Http\JsonResponse;

class CatalogSyncController extends Controller
{
    /**
     * Runs a catalog sync now: 200 on success, 409 when a sync is already
     * running, 502 when the feed could not be synced.
     */
    public function __invoke(CatalogSynchronizer $synchronizer): JsonResponse
    {
        @set_time_limit(300);

        $result = $synchronizer->run();

        [$message, $status] = match (true) {
            $result->succeeded() => ['Catalog sync completed.', 200],
            $result->alreadyRunning() => ['Catalog sync is already running.', 409],
            default => ['Catalog sync failed.', 502],
        };

        return response()->json(['message' => $message, 'output' => $result->output()], $status);
    }
}
