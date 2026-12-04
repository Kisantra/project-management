<?php

namespace App\Services\Projects;

use App\Models\CaseEvidence;
use App\Models\CaseIssue;
use App\Models\Project;
use App\Models\WorkingPaper;
use App\Models\WorkingPaperIssueExplanation;
use App\Models\WorkingPaperRevision;
use Illuminate\Support\Facades\Storage;

final class EvidenceIndex
{
    public const TITLE = 'Daftar Bukti & Indeks Lampiran';

    /** @return array{string, string, string} Disk, storage path and display filename. */
    public static function attachment(Project $project, int $id, ?WorkingPaperRevision $revision): array
    {
        if ($revision) {
            $snapshot = $revision->snapshot;
            $items = $snapshot['items'] ?? collect($snapshot['points'])->pluck('evidence')->collapse();
            $item = collect($items)->firstWhere('id', $id);
            abort_unless($item && filled($item['archive']['path'] ?? null), 404);
            $disk = 'local';
            $path = $item['archive']['path'];
            $extension = $item['archive']['extension'];
            $name = $item['name'];
        } else {
            $file = CaseEvidence::where('project_id', $project->id)->findOrFail($id);
            [$disk, $path] = $file->location();
            $extension = pathinfo($path ?? '', PATHINFO_EXTENSION);
            $name = $file->name;
        }
        abort_unless($path && Storage::disk($disk)->exists($path), 404);
        $filename = basename(str_replace('\\', '/', $name));
        if ($extension && ! str_ends_with(strtolower($filename), '.'.strtolower($extension))) {
            $filename .= '.'.$extension;
        }

        return [$disk, $path, $filename];
    }

    public static function contents(Project $project, ?WorkingPaper $archiveFor = null): array
    {
        $needs = WorkingPaperIssueExplanation::whereIn('working_paper_id', $project->workingPapers()
            ->where('index_code', 'A-1')->where('type', 'explanation')->select('id'))
            ->get(['case_issue_id', 'client_needs', 'analysis_markup'])->keyBy('case_issue_id');
        $issues = CaseIssue::where('project_id', $project->id)->orderBy('number')->get(['id', 'number', 'title'])
            ->map(function ($issue) use ($needs) {
                $note = $needs->get($issue->id);

                return $issue->toArray() + [
                    'client_needs' => $note?->client_needs,
                    'analysis_markup' => ['client_needs' => $note?->analysis_markup['client_needs'] ?? null],
                ];
            })->all();

        $items = [];
        $evidence = CaseEvidence::where('project_id', $project->id)
            ->with(['issues:id', 'clientDocument:id,file_path', 'submittedDocument:id,file_path'])
            ->get()->sortBy('index_code', SORT_NATURAL);
        foreach ($evidence as $file) {
            $item = $file->only(['id', 'index_code', 'name', 'origin', 'pages', 'proves'])
                + ['issue_ids' => $file->issues->modelKeys(), 'has_file' => filled($file->location()[1])];
            if ($archiveFor) {
                $item['archive'] = ExplanationPaper::archive($archiveFor, $file);
            }
            $items[] = $item;
        }

        return ['issues' => $issues, 'items' => $items];
    }
}
