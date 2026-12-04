<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\WorkingPaper;
use App\Services\Projects\DataRequestPaper;
use App\Services\Projects\EvidenceIndex;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class WorkingPaperFileController extends Controller
{
    public function evidence(Request $request, Project $project, int $evidence, ?int $revision = null): BinaryFileResponse
    {
        abort_unless(WorkingPaper::canView($project, $request->user()), 403);
        $paper = $project->workingPapers()->where('type', 'evidence_index')->where('index_code', 'B')->first();
        abort_if($revision !== null && ! $paper, 404);
        return $this->file($request, ...EvidenceIndex::attachment($project, $evidence, $paper?->visibleRevision($revision)));
    }

    public function requestDocument(Request $request, Project $project, string $source, int $document, ?int $revision = null): BinaryFileResponse
    {
        abort_unless(WorkingPaper::canView($project, $request->user()), 403);
        $paper = $project->workingPapers()->where('type', 'data_request')->where('index_code', 'D-1')->firstOrFail();

        return $this->file($request, ...DataRequestPaper::attachment($paper, $source, $document, $paper->visibleRevision($revision)));
    }

    private function file(Request $request, string $disk, string $path, string $name): BinaryFileResponse
    {
        $response = response()->file(Storage::disk($disk)->path($path), [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "frame-ancestors 'self'",
            'X-Frame-Options' => 'SAMEORIGIN',
        ])->setPrivate();
        if ($request->boolean('download')) {
            $response->headers->set('Content-Type', 'application/octet-stream');

            return $response->setContentDisposition('attachment', $name);
        }

        $mime = $response->getFile()->getMimeType();
        if (in_array($mime, ['text/plain', 'text/csv'], true) && in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), ['txt', 'csv'], true)) {
            $mime = 'text/plain; charset=UTF-8';
        }
        abort_unless(in_array($mime, ['application/pdf', 'image/png', 'image/jpeg', 'image/webp', 'image/gif', 'text/plain; charset=UTF-8'], true), 415);
        $response->headers->set('Content-Type', $mime);

        return $response->setContentDisposition('inline', $name);
    }
}
