<?php

namespace App\Exports\WorkingPapers;

use App\Models\Project;
use App\Models\WorkingPaper;
use Illuminate\Support\Facades\DB;

final class ProjectPaperExport
{
    /** Selected, listed worksheets in workspace order, using the same revision as the project tab. */
    public static function sheets(Project $project, ?array $codes = null): array
    {
        return DB::transaction(function () use ($project, $codes) {
            $project->loadMissing('client:id,name');
            $query = $project->workingPapers()->where('is_listed', true);
            if ($codes !== null) {
                $query->whereIn('index_code', array_column(array_intersect_key(WorkingPaper::SHEETS, array_flip($codes)), 'index'));
            }
            $papers = $query
                ->with(['preparer:id,name', 'revisions' => fn ($q) => $q->select('id', 'working_paper_id', 'revision_number', 'submitted_at'),
                    'revisions.reviews.reviewer:id,name'])->get();
            $sheets = [];
            foreach (WorkingPaper::inWorkspaceOrder($papers) as $code => $paper) {
                $paper->setRelation('project', $project);
                $revision = $paper->visibleRevision(null);
                $data = $revision?->snapshot ?? $paper->liveContents();
                $sections = (new PaperSections($paper, $revision))->build($code, $data);
                $sheets[$code] = [
                    'definition' => WorkingPaper::SHEETS[$code], 'project' => $project->name,
                    'client' => $data['header']['client'] ?? $project->client?->name,
                    'year' => $data['header']['tax_year'] ?? $paper->tax_year,
                    'status' => WorkingPaper::STATUSES[$paper->status], 'revision' => $paper->revision_number,
                    'preparer' => $paper->preparer?->name, 'sections' => $sections,
                ];
            }

            return $sheets;
        });
    }
}
