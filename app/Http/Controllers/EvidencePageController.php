<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Project;
use App\Services\AI\EvidenceContext;
use App\Services\AI\EvidencePacket;
use App\Services\AI\Sp2dkPdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

final class EvidencePageController
{
    public function __invoke(Request $request, Project $project, int $evidence, int $page, Sp2dkPdf $pdf): Response
    {
        $paper = $project->workingPapers()->where('index_code', 'B')->firstOrFail(['id']);
        $context = new EvidenceContext($paper->id, $request->user());
        $file = $context->files->get($evidence);
        abort_unless($file && $context->format($file) === 'pdf' && $page >= 1 && $page <= Sp2dkPdf::MAX_PAGES, 404);

        [$disk, $path] = $file->location();
        try {
            $bytes = EvidencePacket::read($disk, $path, $file->index_code);
            // A stored object can be replaced while the reviewer is reading the findings.
            $version = $request->query('v');
            abort_unless(is_string($version) && hash_equals(hash('sha256', $bytes), $version), 409);
            abort_if($page > $pdf->pages($bytes), 404);
            $image = $pdf->page($bytes, $page);
        } catch (ValidationException) {
            abort(422);
        }

        return response($image, 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
