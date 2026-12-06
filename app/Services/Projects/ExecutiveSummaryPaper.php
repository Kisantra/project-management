<?php

namespace App\Services\Projects;

use App\Models\WorkingPaper;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final class ExecutiveSummaryPaper
{
    public const TITLE = 'Ringkasan Eksekutif Kasus';

    public const SOURCES = [
        'explanation' => ['index' => 'A-1', 'label' => 'Penjelasan kasus'],
        'response' => ['index' => 'T-1', 'label' => 'Tanggapan'],
        'risk' => ['index' => 'X-1', 'label' => 'Peta risiko'],
    ];

    public static function candidates(WorkingPaper $paper): Collection
    {
        return WorkingPaper::where('project_id', $paper->project_id)->where('tax_year', $paper->tax_year)
            ->whereIn('type', array_keys(self::SOURCES))->orderBy('index_code')
            ->get(['id', 'project_id', 'type', 'index_code', 'title', 'status', 'revision_number'])->groupBy('type');
    }

    /** A saved choice stays pinned. A later canonical source can fill a previously empty slot. */
    private static function resolveSources(Collection $candidates, array $selection): array
    {
        $sources = [];
        foreach (self::SOURCES as $type => $definition) {
            $available = $candidates->get($type, collect());
            $id = $selection[$type] ?? null;
            $sources[$type] = filled($id)
                ? $available->firstWhere('id', $id)
                : ($available->firstWhere('index_code', $definition['index']) ?? ($available->count() === 1 ? $available->first() : null));
        }

        return $sources;
    }

    public static function sourceIds(WorkingPaper $paper, array $selection = []): array
    {
        $sources = self::resolveSources(self::candidates($paper), $selection + ($paper->content['sources'] ?? []));
        foreach ($sources as $type => $source) {
            if (filled($selection[$type] ?? null) && ! $source) {
                throw ValidationException::withMessages(["form.sources.$type" => 'Pilih lembar dari proyek dan tahun pajak yang sama.']);
            }
        }

        return array_map(fn (?WorkingPaper $source) => $source?->id, $sources);
    }

    public static function contents(WorkingPaper $paper): array
    {
        $sources = self::resolveSources(self::candidates($paper), $paper->content['sources'] ?? []);
        $sourceInfo = $data = [];
        foreach ($sources as $type => $source) {
            $revision = $source?->visibleRevision(null);
            $sourceInfo[$type] = $source?->only(['id', 'index_code', 'status', 'revision_number']);
            if (! $source) {
                $data[$type] = [];
            } elseif ($revision) {
                $section = match ($type) {
                    'explanation' => 'points', 'response' => 'responses', 'risk' => 'items',
                };
                $data[$type] = $revision->snapshot[$section] ?? [];
            } else {
                $data[$type] = match ($type) {
                    'explanation' => self::explanationPoints($source),
                    'response' => ResponsePaper::rows($source),
                    'risk' => $source->riskItems()->get(['potential_principal', 'potential_penalty'])->toArray(),
                };
            }
        }

        $responses = collect($data['response'])->keyBy('case_issue_id');
        $points = [];
        foreach (collect($data['explanation'])->sortBy('number') as $point) {
            $response = $responses->get($point['id']);
            $points[] = Arr::only($point, ['id', 'number', 'title', 'amount_type', 'disputed_amount']) + [
                'complete' => blank($point['assumptions'] ?? null) && blank($point['client_needs'] ?? null),
                'stance' => $response['stance'] ?? null,
                'accepted_amount' => ($response['stance'] ?? 'under_review') === 'under_review' ? null : ($response['accepted_amount'] ?? null),
            ];
        }

        $risk = RiskPaper::totals($data['risk']);

        return [
            'header' => ['tax_year' => $paper->tax_year], 'sources' => $sourceInfo, 'points' => $points,
            'disputed' => CoretaxPaper::sum(array_column($points, 'disputed_amount')),
            'accepted' => CoretaxPaper::sum(array_column($points, 'accepted_amount')),
            'exposure' => $risk['exposure'], 'risk_count' => $risk['risk_count'], 'assessed_risks' => $risk['assessed_risks'],
            'leadership_note' => $paper->content['leadership_note'] ?? null, 'decision' => $paper->content['decision'] ?? null,
        ];
    }

    private static function explanationPoints(WorkingPaper $source): array
    {
        return $source->explanations()->whereHas('issue', fn ($q) => $q->where('project_id', $source->project_id))
            ->with('issue:id,number,title,amount_type,disputed_amount')->get(['case_issue_id', 'assumptions', 'client_needs'])
            ->map(fn ($row) => $row->issue->toArray() + $row->only(['assumptions', 'client_needs']))->all();
    }
}
