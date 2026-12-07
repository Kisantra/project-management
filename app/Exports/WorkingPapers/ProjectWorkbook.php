<?php

namespace App\Exports\WorkingPapers;

use App\Models\Project;
use Maatwebsite\Excel\Concerns\WithDefaultStyles;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use PhpOffice\PhpSpreadsheet\Style\Style;

final class ProjectWorkbook implements WithMultipleSheets, WithDefaultStyles
{
    private function __construct(private array $sheets) {}

    public static function forProject(Project $project): self
    {
        $sheets = array_map(fn ($sheet) => new WorkbookSheet(...$sheet), ProjectPaperExport::sheets($project));

        return new self(array_values($sheets));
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
