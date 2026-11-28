<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Support\PwaManifest;

class ManifestController extends Controller
{
    public function show(): \Illuminate\Http\JsonResponse
    {
        $payload = PwaManifest::payload();
        // Keep a static copy for nginx/Apache so future hits skip PHP entirely.
        PwaManifest::writeStaticFile();

        return response()->json($payload, 200, [
            'Content-Type' => 'application/manifest+json',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
