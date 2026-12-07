<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use TomatoPHP\FilamentPWA\Http\Controllers\PWAController;
use TomatoPHP\FilamentPWA\Services\ManifestService;

class PwaManifestController extends PWAController
{
    public static function uploadedIcon(array $icon): bool
    {
        return str_starts_with($icon['src'], '/storage/') && is_file(public_path($icon['src']));
    }

    public function index(): JsonResponse
    {
        $manifest = ManifestService::generate();
        $icons = [];
        foreach ($manifest['icons'] as $icon) {
            if (self::uploadedIcon($icon)) {
                $icons[] = $icon;
                continue;
            }

            $size = (int) $icon['sizes'];
            if (in_array($size, [192, 512], true)) {
                $icons[] = ['src' => "/images/pwa/project-blue/icon-{$size}.png", 'sizes' => $icon['sizes'], 'type' => 'image/png', 'purpose' => 'any'];
                $icons[] = ['src' => "/images/pwa/project-blue/icon-maskable-{$size}.png", 'sizes' => $icon['sizes'], 'type' => 'image/png', 'purpose' => 'maskable'];
            }
        }
        $manifest['icons'] = $icons;
        $manifest['scope'] = '/';
        foreach (['name', 'short_name'] as $field) {
            $name = trim((string) $manifest[$field]);
            $manifest[$field] = in_array($name, ['TomatoPHP', 'Tomato', ''], true) ? 'Project' : $name;
        }

        return response()->json($manifest)->header('Content-Type', 'application/manifest+json');
    }
}
