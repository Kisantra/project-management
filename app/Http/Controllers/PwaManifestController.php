<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use TomatoPHP\FilamentPWA\Http\Controllers\PWAController;
use TomatoPHP\FilamentPWA\Services\ManifestService;

class PwaManifestController extends PWAController
{
    public static function installIcon(array $icon): array
    {
        if (str_starts_with($icon['src'], '/storage/') && ! is_file(public_path($icon['src']))) {
            $icon['src'] = '/images/icons/icon-'.$icon['sizes'].'.png';
            $icon['type'] = 'image/png';
        }

        return $icon;
    }

    public function index(): JsonResponse
    {
        $manifest = ManifestService::generate();
        $manifest['icons'] = array_map(self::installIcon(...), $manifest['icons']);
        $manifest['scope'] = '/';
        foreach (['name', 'short_name'] as $field) {
            $manifest[$field] = in_array(trim($manifest[$field]), ['TomatoPHP', 'Tomato', ''], true)
                ? 'Kisantra' : trim($manifest[$field]);
        }

        return response()->json($manifest)->header('Content-Type', 'application/manifest+json');
    }
}
