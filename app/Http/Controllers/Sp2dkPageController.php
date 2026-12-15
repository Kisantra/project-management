<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Sp2dkImport;
use App\Services\AI\Sp2dkPdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class Sp2dkPageController
{
    public function __invoke(Request $request, Project $project, string $draft, int $page, Sp2dkPdf $pdf): Response
    {
        abort_unless(Sp2dkImport::allowed($project, $request->user()), 403);
        $import = Sp2dkImport::where('project_id', $project->id)->where('user_id', $request->user()->id)
            ->where('expires_at', '>', now())->findOrFail($draft);
        abort_unless($page >= 1 && $page <= $import->pages, 404);

        return response($pdf->page($import->bytes(), $page), 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
