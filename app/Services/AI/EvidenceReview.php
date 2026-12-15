<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Models\CaseIssue;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class EvidenceReview
{
    public const KINDS = [
        'support' => 'Mendukung', 'context' => 'Konteks', 'conflict' => 'Tidak sesuai', 'gap' => 'Belum cukup bukti',
    ];

    public function analyze(array $packet): array
    {
        $data = DocumentAnalysis::request('evidence', $packet['parts'], $this->schema());
        $rules = [
            'result' => 'required|array:summary,next,findings',
            'result.summary' => 'required|string|max:1000',
            'result.next' => 'required|string|max:1000',
            'result.findings' => 'required|array|min:1|max:16',
            'result.findings.*' => 'array:title,kind,description,amount,citations|required_array_keys:title,kind,description,amount,citations',
            'result.findings.*.title' => 'required|string|max:220',
            'result.findings.*.description' => 'required|string|max:1200',
            'result.findings.*.kind' => ['required', Rule::in(array_keys(self::KINDS))],
            'result.findings.*.amount' => ['nullable', 'string', 'regex:/^\d{1,16}(?:\.\d{1,2})?$/D'],
            'result.findings.*.citations' => 'required|array|min:1|max:5',
            'result.findings.*.citations.*' => 'array:ref,quote|required_array_keys:ref,quote',
            'result.findings.*.citations.*.ref' => 'required|string|max:64',
            'result.findings.*.citations.*.quote' => 'nullable|string|max:800',
        ];
        $result = Validator::make(['result' => $data], $rules)->validate()['result'];
        $covered = [];
        foreach ($result['findings'] as &$finding) {
            $eligible = false;
            $amount = $finding['amount'];
            foreach ($finding['citations'] as &$citation) {
                $source = $packet['sources'][$citation['ref']] ?? throw new RuntimeException('Rujukan di luar pilihan.');
                $code = $source['code'];
                $covered[$code] = true;
                $pageText = $source['page_text'] ?? '';
                unset($source['page_text']); // Local cross-check only. Do not retain whole pages in the response cache.
                $citation += $source;
                if (isset($source['cells'])) {
                    unset($citation['quote']); // Show actual values, never an AI transcription of the row.
                } else {
                    $normalize = static fn (string $s): string => preg_replace('/\s+/u', ' ', trim($s));
                    $citation['matched'] = $pageText === '' ? null
                        : filled($citation['quote']) && str_contains($normalize($pageText), $normalize($citation['quote']));
                }
                $values = $source['cells'] ?? [$citation['quote']];
                if ($amount !== null && $packet['manifest'][$code]['origin'] !== 'djp'
                    && self::containsAmount($values, $amount)
                    && ($pageText === '' || self::containsAmount([$pageText], $amount))) {
                    $eligible = true;
                }
            }
            unset($citation);
            if (! $eligible || $finding['kind'] !== 'support' || $packet['case']['nominal_djp'] === null) {
                $finding['amount'] = null;
            }
        }
        unset($finding);
        if (array_diff_key($packet['manifest'], $covered)) {
            throw new RuntimeException('Rujukan belum mencakup semua pilihan.');
        }

        return $result;
    }

    private static function containsAmount(array $values, string $amount): bool
    {
        if (! BigDecimal::of($amount)->isPositive()) {
            return false;
        }
        foreach ($values as $text) {
            preg_match_all('/(?<![\d.,])\d+(?:[.,]\d+)*(?!\d)/u', (string) $text, $matches);
            foreach ($matches[0] as $raw) {
                if (preg_match('/^(?:\d+|\d{1,3}(?:\.\d{3})+)(?:,\d{1,2})?$/D', $raw)) {
                    $raw = str_replace(['.', ','], ['', '.'], $raw);
                } elseif (preg_match('/^(?:\d+|\d{1,3}(?:,\d{3})+)(?:\.\d{1,2})?$/D', $raw)) {
                    $raw = str_replace(',', '', $raw);
                } else {
                    continue;
                }
                if (strlen($raw) <= 19 && BigDecimal::of($amount)->isEqualTo($raw)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** Only explicitly selected, source-backed candidates enter the arithmetic. */
    public static function totals(array $findings, array $selected, ?string $disputed): array
    {
        $sum = BigDecimal::zero()->toScale(2);
        $used = [];
        foreach ($selected as $id) {
            $finding = $findings[$id] ?? null;
            if (! isset($finding['amount']) || $disputed === null) {
                throw ValidationException::withMessages(['selected' => 'Pilih kembali nominal yang tersedia.']);
            }
            $value = BigDecimal::of($finding['amount'])->toScale(2);
            // Different excerpts from one page still describe one finding.
            foreach (array_unique(array_column($finding['citations'], 'ref')) as $ref) {
                $key = $ref.'|'.$value;
                if (isset($used[$key])) {
                    throw ValidationException::withMessages(['selected' => 'Nilai dan rujukan yang sama dipilih dua kali. Periksa duplikasi transaksi.']);
                }
                $used[$key] = true;
            }
            $sum = $sum->plus($value);
        }
        $remaining = $disputed === null ? null : BigDecimal::of($disputed)->minus($sum);

        return ['total' => (string) $sum, 'remaining' => $remaining === null ? null : (string) $remaining];
    }

    public static function notes(array $result, int $number, array $selected): array
    {
        $notes = [];
        foreach ($result['findings'] as $i => $finding) {
            foreach (collect($finding['citations'])->groupBy('code') as $code => $refs) {
                $note = 'Poin '.$number.' · '.$refs->pluck('label')->unique()->implode(', ').' · '.self::KINDS[$finding['kind']];
                if (in_array($i, $selected) && $finding['amount'] !== null) {
                    $note .= ' · '.CaseIssue::rupiah($finding['amount']).' diperhitungkan';
                }
                $notes[$code][] = $note."\n".$finding['description'];
            }
        }

        return array_map(fn ($lines) => implode("\n\n", $lines), $notes);
    }

    private function schema(): array
    {
        $object = static fn (array $fields) => [
            'type' => 'object', 'additionalProperties' => false, 'properties' => $fields, 'required' => array_keys($fields),
        ];
        $list = static fn (array $items) => ['type' => 'array', 'items' => $items];
        $text = ['type' => 'string'];

        return $object([
            'summary' => $text, 'next' => $text,
            'findings' => $list($object([
                'title' => $text, 'kind' => $text + ['enum' => array_keys(self::KINDS)], 'description' => $text,
                'amount' => ['type' => ['string', 'null']],
                'citations' => $list($object(['ref' => $text, 'quote' => $text])),
            ])),
        ]);
    }
}
