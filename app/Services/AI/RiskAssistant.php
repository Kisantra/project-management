<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Models\CaseEvidence;
use App\Models\WorkingPaperIssueResponse;
use App\Services\Projects\RiskPaper;
use RuntimeException;

final class RiskAssistant
{
    public const LEVELS = RiskPaper::CHANCES + ['unknown' => 'Belum cukup data'];

    public const PARTS = ['basis' => 'Dasar penilaian', 'gap' => 'Celah bukti', 'action' => 'Langkah berikutnya'];

    public function review(array $input): array
    {
        $sources = $input['sumber'];
        $support = collect($sources)->contains(fn ($item, $key) => str_starts_with($key, 'B-')
            && in_array($item['Asal'], [CaseEvidence::ORIGINS['client'], CaseEvidence::ORIGINS['office'], CaseEvidence::ORIGINS['third_party']], true)
            && $item['Lampiran'] === 'Tertaut');
        $levels = $chances = self::LEVELS;
        $strategies = RiskPaper::RECOMMENDATIONS;
        if (! $support) {
            unset($levels['low'], $chances['high'], $strategies['defend']);
        }
        if (! in_array($sources['T-1']['Sikap kantor'] ?? null, [WorkingPaperIssueResponse::STANCES['accept'], WorkingPaperIssueResponse::STANCES['partial']], true)) {
            unset($strategies['accept_and_amend']);
        }
        $object = static fn (array $fields): array => [
            'type' => 'object', 'additionalProperties' => false, 'required' => array_keys($fields), 'properties' => $fields,
        ];
        $enum = static fn (array $options): array => ['type' => 'string', 'enum' => array_keys($options)];
        $options = ['level' => $levels, 'chance' => $chances, 'strategy' => $strategies];
        $section = $object(['text' => ['type' => 'string'], 'source' => $enum($sources), 'quote' => ['type' => 'string']]);
        $data = DocumentAnalysis::request('risk_review', [[
            'type' => 'input_text', 'text' => json_encode($input, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        ]], $object(array_map($enum, $options) + array_fill_keys(array_keys(self::PARTS), $section)));

        $result = [];
        foreach ($options as $key => $choices) {
            $value = $data[$key] ?? null;
            if (! is_string($value) || ! isset($choices[$value])) {
                throw new RuntimeException('Pilihan risiko tidak sesuai sumber.');
            }
            $result[$key] = $value;
        }
        $normalize = static fn (string $s): string => trim(preg_replace('/\s+/u', ' ', $s));
        foreach (array_keys(self::PARTS) as $key) {
            $part = $data[$key] ?? [];
            $source = $part['source'] ?? null;
            $quote = is_string($part['quote'] ?? null) ? $normalize($part['quote']) : '';
            $text = $part['text'] ?? null;
            if (! is_string($text) || blank($text) || mb_strlen($text) > 600
                || preg_match('/[\p{N}%\p{Sc}]|\b(?:Rp|rupiah|persen|juta|miliar|triliun)\b/iu', str_ireplace('SP2DK', '', $text))
                || ! is_string($source) || ! isset($sources[$source])
                || mb_strlen($quote) < 5 || mb_strlen($quote) > 180 || str_contains($quote, '[[')
                || ! collect($sources[$source])->contains(fn ($field) => str_contains($normalize($field), $quote))) {
                throw new RuntimeException('Periksa teks dan kutipan analisis risiko.');
            }
            $result[$key] = ['text' => $normalize($text), 'source' => $source, 'quote' => $quote];
        }

        return $result;
    }
}
