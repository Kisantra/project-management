<?php

namespace App\Services\Projects;

use App\Models\CaseIssue;
use App\Models\WorkingPaper;
use App\Models\WorkingPaperIssueResponse;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

final class ResponsePaper
{
    public const TITLE = 'Kertas Kerja Tanggapan';

    public static function source(WorkingPaper $paper): ?WorkingPaper
    {
        return WorkingPaper::where('project_id', $paper->project_id)->where('tax_year', $paper->tax_year)
            ->where('type', 'explanation')->where('index_code', 'A-1')->first();
    }

    private static function missing(WorkingPaper $paper, WorkingPaper $source): Builder
    {
        $revision = $source->visibleRevision(null);
        $ids = $revision ? array_column($revision->snapshot['points'], 'id') : $source->explanations()->select('case_issue_id');

        return CaseIssue::where('project_id', $paper->project_id)->whereIn('id', $ids)
            ->whereNotIn('id', $paper->responses()->select('case_issue_id'));
    }

    public static function pull(WorkingPaper $paper): int
    {
        $source = self::source($paper);
        if (! $source) {
            throw ValidationException::withMessages(['paper' => 'Lembar A-1 untuk tahun pajak ini belum tersedia.']);
        }
        $ids = self::missing($paper, $source)->orderBy('number')->pluck('id');
        foreach ($ids as $id) {
            $paper->responses()->firstOrCreate(['case_issue_id' => $id], ['stance' => 'under_review']);
        }

        return $ids->count();
    }

    public static function responses(WorkingPaper $paper): HasMany
    {
        return $paper->responses()->whereHas('issue', fn ($q) => $q->where('project_id', $paper->project_id))
            ->with('issue:id,number,title,amount_type,disputed_amount');
    }

    public static function acceptedAmount(string $stance, ?string $disputed, ?string $partial): ?string
    {
        return match ($stance) {
            'under_review' => null,
            'reject' => '0.00',
            'accept' => $disputed,
            'partial' => self::validPartial($partial, $disputed) ? $partial : throw ValidationException::withMessages([
                'form.accepted_amount' => $disputed === null ? 'Isi nilai DJP di A-1 sebelum menetapkan nilai sebagian.'
                    : 'Nilai yang diakui sebagian harus lebih dari nol dan lebih kecil dari nilai DJP.',
            ]),
            default => throw ValidationException::withMessages(['form.stance' => 'Pilih sikap kantor yang tersedia.']),
        };
    }

    private static function validPartial(?string $amount, ?string $disputed): bool
    {
        return $amount !== null && $disputed !== null && BigDecimal::of($amount)->isPositive()
            && BigDecimal::of($amount)->isLessThan($disputed);
    }

    /** A change to the source must not silently increase the amount the office agreed to. */
    public static function rows(WorkingPaper $paper): array
    {
        return self::responses($paper)->get()->sortBy('issue.number')->values()->map(function (WorkingPaperIssueResponse $record) {
            $issue = $record->issue;
            $disputed = $issue->disputed_amount;
            $accepted = $record->accepted_amount;
            $recheck = match ($record->stance) {
                'partial' => ! self::validPartial($accepted, $disputed),
                'accept' => $accepted !== $disputed,
                default => false,
            };
            $stance = $recheck ? 'under_review' : $record->stance;
            $amount = match ($stance) {
                'under_review' => null, 'reject' => '0.00', default => $accepted,
            };
            $row = $record->only(['id', 'case_issue_id', 'legal_basis', 'argument', 'internal_note'])
                + $issue->only(['number', 'title', 'amount_type', 'disputed_amount'])
                + ['stance' => $stance, 'accepted_amount' => $amount, 'needs_confirmation' => $recheck];

            return $row + ['denied_amount' => CoretaxPaper::difference($row, ['disputed_amount', 'accepted_amount'])];
        })->all();
    }

    public static function contents(WorkingPaper $paper): array
    {
        $rows = self::rows($paper);
        $source = self::source($paper);

        return [
            'header' => ['tax_year' => $paper->tax_year], 'opening' => $paper->content['opening'] ?? null,
            'source_id' => $source?->id, 'missing' => $source ? self::missing($paper, $source)->count() : 0,
            'responses' => $rows, 'disputed' => CoretaxPaper::sum(array_column($rows, 'disputed_amount')),
            'accepted' => CoretaxPaper::sum(array_column($rows, 'accepted_amount')),
            'denied' => CoretaxPaper::sum(array_column($rows, 'denied_amount')),
        ];
    }
}
