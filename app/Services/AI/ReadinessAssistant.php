<?php

declare(strict_types=1);

namespace App\Services\AI;

use RuntimeException;

final class ReadinessAssistant
{
    public const TYPES = ['conflict' => 'Keterangan berbeda', 'support' => 'Dukungan perlu diuji', 'unanswered' => 'Pertanyaan belum terjawab'];

    public function review(array $input): array
    {
        $object = static fn (array $fields): array => [
            'type' => 'object', 'additionalProperties' => false, 'required' => array_keys($fields), 'properties' => $fields,
        ];
        $text = ['type' => 'string'];
        $schema = [];
        foreach ($input as $point => $sources) {
            $cite = $object(['source' => $text + ['enum' => array_keys($sources)], 'quote' => $text]);
            $schema[$point] = ['type' => 'array', 'items' => $object([
                'kind' => $text + ['enum' => array_keys(self::TYPES)], 'observation' => $text, 'action' => $text,
                'citations' => ['type' => 'array', 'items' => $cite],
            ])];
        }
        $data = DocumentAnalysis::request('readiness', [[
            'type' => 'input_text', 'text' => json_encode($input, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        ]], $object($schema));
        if (array_diff_key($data, $input) || array_diff_key($input, $data)) {
            throw new RuntimeException('Poin tidak sesuai dengan pilihan.');
        }
        $result = [];
        foreach ($input as $point => $sources) {
            $rows = $data[$point];
            if (! is_array($rows) || ! array_is_list($rows) || count($rows) > 2) {
                throw new RuntimeException('Jumlah temuan tidak sesuai.');
            }
            $result[$point] = [];
            foreach ($rows as $row) {
                $kind = $row['kind'] ?? null;
                $citations = $row['citations'] ?? null;
                if (! is_string($kind) || ! isset(self::TYPES[$kind]) || ! is_array($citations)
                    || ! array_is_list($citations) || ! $citations || count($citations) > 3) {
                    throw new RuntimeException('Tinjauan tanpa rujukan yang valid.');
                }
                $checked = [];
                foreach ($citations as $cite) {
                    $code = $cite['source'] ?? null;
                    $quote = self::text($cite['quote'] ?? null, 180);
                    if (! is_string($code) || ! isset($sources[$code]) || mb_strlen($quote) < 5
                        || ! collect($sources[$code])->contains(fn ($field) => str_contains(self::clean($field), $quote))) {
                        throw new RuntimeException('Kutipan tidak dapat ditemukan pada sumber poin.');
                    }
                    $checked[] = ['source' => $code, 'quote' => $quote];
                }
                if ($kind === 'conflict' && count(array_unique(array_column($checked, 'source'))) < 2) {
                    throw new RuntimeException('Perbedaan memerlukan dua sumber.');
                }
                $result[$point][] = [
                    'kind' => $kind, 'observation' => self::text($row['observation'] ?? null, 600),
                    'action' => self::text($row['action'] ?? null, 400), 'citations' => $checked,
                ];
            }
        }

        return $result;
    }

    private static function clean(string $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', $value));
    }

    private static function text(mixed $text, int $max): string
    {
        if (! is_string($text) || blank($text) || mb_strlen($text) > $max) {
            throw new RuntimeException('Teks pemeriksaan tidak valid.');
        }

        return self::clean($text);
    }
}
