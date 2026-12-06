<?php

namespace App\Services\Projects;

use App\Models\Project;
use App\Models\WorkingPaper;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class WorkingPaperSetup
{
    /** Materialize the template once for this assignment. Existing sheets retain their state and visibility. */
    public static function applySop(Project $project, ?int $year, int $userId): void
    {
        if (! $project->sop_id) {
            return;
        }

        DB::transaction(function () use ($project, $year, $userId) {
            $project = Project::lockForUpdate()->findOrFail($project->getKey());
            $sop = $project->sop()->first();
            $codes = array_keys($sop?->workingPaperDefinitions() ?? []);
            if (! $codes) {
                return;
            }

            $year ??= $project->workingPapers()->orderBy('index_code')->value('tax_year') ?? now()->year;
            self::addSheets($project, $codes, $year, $sop->working_paper_framework ?? FinancialStatementsPaper::FRAMEWORKS[0], $userId);
        });
    }

    /** Caller holds the project lock. Summary sources must be resolved after the other selected sheets exist. */
    public static function addSheets(Project $project, array $codes, int $year, string $framework, int $userId): void
    {
        foreach (array_diff($codes, ['R']) as $code) {
            self::initialize($project, $code, $year, $userId, $code === 'L' ? ['framework' => $framework] : null);
        }
        if (in_array('R', $codes, true)) {
            self::initialize($project, 'R', $year, $userId);
        }
    }

    /** Caller holds the project lock, including creation of dependent rows. */
    public static function initialize(Project $project, string $code, int $year, int $userId, ?array $content = null): WorkingPaper
    {
        $definition = WorkingPaper::SHEETS[$code];
        $paper = $project->workingPapers()->firstOrCreate(['index_code' => $definition['index']], [
            'type' => $definition['type'], 'title' => $definition['title'], 'tax_year' => $year,
            'prepared_by' => $userId, 'content' => $content,
        ]);
        if ($paper->type !== $definition['type']) {
            throw ValidationException::withMessages(['selectedSheets' => 'Indeks '.$definition['index'].' sudah dipakai oleh lembar lain.']);
        }
        if ($paper->wasRecentlyCreated) {
            match ($code) {
                'L' => FinancialStatementsPaper::initialize($paper),
                'R' => $paper->update(['content' => ['sources' => ExecutiveSummaryPaper::sourceIds($paper)]]),
                'X' => RiskPaper::touchSummary($paper),
                'D' => DataRequestPaper::group($paper, $userId),
                default => null,
            };
        }

        return $paper;
    }
}
