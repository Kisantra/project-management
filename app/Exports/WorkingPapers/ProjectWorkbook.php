<?php

namespace App\Exports\WorkingPapers;

use App\Models\Project;
use App\Models\WorkingPaper;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\WithDefaultStyles;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use PhpOffice\PhpSpreadsheet\Style\Style;

final class ProjectWorkbook implements WithMultipleSheets, WithDefaultStyles
{
    private function __construct(private array $sheets) {}

    public static function forProject(Project $project): self
    {
        return DB::transaction(function () use ($project) {
            $project->loadMissing('client:id,name');
            $papers = $project->workingPapers()->where('is_listed', true)
                ->with(['preparer:id,name', 'revisions' => fn ($q) => $q->select('id', 'working_paper_id', 'revision_number', 'submitted_at'),
                    'revisions.reviews.reviewer:id,name'])->get();
            $sheets = [];
            foreach (WorkingPaper::inWorkspaceOrder($papers) as $code => $paper) {
                $paper->setRelation('project', $project);
                $revision = $paper->visibleRevision(null);
                $data = $revision?->snapshot ?? $paper->liveContents();
                $sections = (new PaperSections($paper, $revision))->build($code, $data);
                $sheets[] = new WorkbookSheet(WorkingPaper::SHEETS[$code], $project->name, $data['header']['client'] ?? $project->client?->name,
                    $data['header']['tax_year'] ?? $paper->tax_year, WorkingPaper::STATUSES[$paper->status],
                    $paper->revision_number, $paper->preparer?->name, $sections);
            }

            return new self($sheets);
        });
    }

    public function defaultStyles(Style $defaultStyle): array
    {
        return ['font' => ['name' => 'Arial', 'size' => 10, 'color' => ['rgb' => '203747']]];
    }

    public function sheets(): array
    {
        return $this->sheets;
    }
}
