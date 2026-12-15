<?php

namespace App\Services\Projects;

use App\Models\CaseIssue;
use App\Models\WorkingPaper;
use Illuminate\Support\Collection;

final class RiskPaper
{
    public const TITLE = 'Peta Risiko & Eksposur';

    public const CHANCES = ['high' => 'Tinggi', 'medium' => 'Sedang', 'low' => 'Rendah'];

    public const RECOMMENDATIONS = [
        'defend' => 'Pertahankan', 'negotiate' => 'Negosiasi', 'accept_and_amend' => 'Terima & betulkan', 'escalate' => 'Eskalasi',
    ];

    public static function points(WorkingPaper $paper): Collection
    {
        $source = ResponsePaper::source($paper);
        if (! $source) {
            return collect();
        }
        $issues = CaseIssue::where('project_id', $paper->project_id);
        $revision = $source->visibleRevision(null);
        if ($revision) {
            $points = collect($revision->snapshot['points'])->keyBy('id');

            return $points->only($issues->whereIn('id', $points->keys())->pluck('id')->all())->sortBy('number');
        }

        return $issues->whereIn('id', $source->explanations()->select('case_issue_id'))->orderBy('number')
            ->get(['id', 'number', 'title'])->map->toArray()->keyBy('id');
    }

    public static function exposure(array $item): ?string
    {
        return isset($item['potential_principal'], $item['potential_penalty'])
            ? CoretaxPaper::sum([$item['potential_principal'], $item['potential_penalty']]) : null;
    }

    /** Both sheets report the same set of risks, including a zero entered explicitly. */
    public static function totals(array $items): array
    {
        $assessed = array_filter($items, fn ($item) => isset($item['potential_principal'], $item['potential_penalty']));
        $totals = [
            'potential_principal' => CoretaxPaper::sum(array_column($assessed, 'potential_principal')),
            'potential_penalty' => CoretaxPaper::sum(array_column($assessed, 'potential_penalty')),
        ];

        return $totals + ['exposure' => self::exposure($totals), 'assessed_risks' => count($assessed), 'risk_count' => count($items)];
    }

    public static function contents(WorkingPaper $paper): array
    {
        $points = self::points($paper);
        $items = [];
        $reviews = $paper->content['risk_reviews'] ?? [];
        foreach ($paper->riskItems()->orderBy('id')->get() as $record) {
            $point = $points->get($record->case_issue_id);
            $item = $record->only(['id', 'case_issue_id', 'title', 'potential_principal', 'potential_penalty', 'survival_chance', 'recommendation']);
            $item['title'] = $point['title'] ?? $record->title;
            $item['number'] = $point['number'] ?? null;
            $item['exposure'] = self::exposure($item);
            $review = $reviews[$record->id] ?? null;
            if ($review && $review['issue_id'] === $record->case_issue_id) {
                $item['review'] = $review;
            }
            $items[] = $item;
        }

        return ['header' => ['tax_year' => $paper->tax_year], 'items' => $items, 'totals' => self::totals($items)];
    }

    public static function touchSummary(WorkingPaper $paper): void
    {
        $summary = $paper->project->workingPapers()->where('type', 'summary')->where('index_code', 'R-1')
            ->where('tax_year', $paper->tax_year)->whereIn('status', ['draft', 'returned'])->first();
        if ($summary && (int) ($summary->content['sources']['risk'] ?? $paper->id) === $paper->id) {
            $summary->increment('lock_version');
        }
    }
}
