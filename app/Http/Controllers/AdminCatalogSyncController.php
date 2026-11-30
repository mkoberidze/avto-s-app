<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Artisan;

class AdminCatalogSyncController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $exitCode = Artisan::call('catalog:sync');
        $output = trim(Artisan::output());

        if ($exitCode !== 0) {
            return response()->json([
                'message' => 'Catalog sync failed.',
                'output' => $output,
            ], 502);
        }

        return response()->json([
            'message' => 'Catalog sync completed.',
            'output' => $output,
        ]);
    }
}
