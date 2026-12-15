<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Services\Projects\ReconciliationInput;
use App\Services\Projects\TransactionMatcher;
use Brick\Math\BigDecimal;
use RuntimeException;

final class ReconciliationAssistant
{
    public static function headers(array $tables, array $maps): array
    {
        $input = [];
        foreach ($tables as $id => $table) {
            $map = $maps[$id] ?? [];
            $header = $map['header'] ?? null;
            $columns = is_int($header) ? ($table['rows'][$header]['cells'] ?? []) : [];
            if (($map['enabled'] ?? false) && $columns) {
                $input['S'.$id] = [
                    'side' => $table['side'],
                    'columns' => array_map(fn ($v) => mb_substr($v, 0, 100), $columns),
                ];
            }
        }

        return $input;
    }

    /** No row values, personal names, identifiers or filenames are needed for advice. */
    public static function patterns(array $report): array
    {
        $patterns = [];
        foreach ($report['results'] as $result) {
            foreach (array_diff($result['flags'], ['match', 'excluded']) as $flag) {
                $patterns[$flag] ??= ['jenis' => TransactionMatcher::LABELS[$flag], 'jumlah' => 0, 'contoh' => []];
                $patterns[$flag]['jumlah']++;
                if (count($patterns[$flag]['contoh']) < 3) {
                    $patterns[$flag]['contoh'][] = [
                        'masa_a' => $result['lines']['a'][0]['month'] ?? null,
                        'masa_b' => $result['lines']['b'][0]['month'] ?? null,
                        'baris_a' => count($result['lines']['a']), 'baris_b' => count($result['lines']['b']),
                        'arah_a_minus_b' => $result['difference'] === null ? null : BigDecimal::of($result['difference'])->getSign(),
                    ];
                }
            }
        }

        return $patterns;
    }

    public function suggest(string $sheet, string $mode, array $input): array
    {
        $object = static fn (array $fields) => [
            'type' => 'object', 'additionalProperties' => false, 'required' => array_keys($fields), 'properties' => $fields,
        ];
        $properties = [];
        foreach ($input as $id => $row) {
            if ($mode === 'mapping') {
                $nullable = ['type' => ['string', 'null'], 'enum' => [...array_keys($row['columns']), null]];
                $properties[$id] = $object(array_fill_keys(array_keys(ReconciliationInput::fields($sheet === 'K-1')), $nullable));
            } else {
                $properties[$id] = $object(['hypothesis' => ['type' => 'string'], 'check' => ['type' => 'string']]);
            }
        }
        $message = json_encode(compact('sheet', 'mode', 'input'), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $suggestions = DocumentAnalysis::request('reconciliation', [['type' => 'input_text', 'text' => $message]], $object($properties));
        if (array_diff_key($suggestions, $input) || array_diff_key($input, $suggestions)) {
            throw new RuntimeException('Sumber tidak sesuai.');
        }
        foreach ($properties as $id => $obj) {
            $fields = $suggestions[$id];
            if (! is_array($fields) || array_diff_key($fields, $obj['properties']) || array_diff_key($obj['properties'], $fields)) {
                throw new RuntimeException('Struktur jawaban tidak sesuai.');
            }
            if ($mode === 'mapping') {
                $chosen = array_filter($fields, fn ($v) => $v !== null);
                if (array_diff($chosen, array_keys($input[$id]['columns'])) || count(array_unique($chosen)) !== count($chosen)) {
                    throw new RuntimeException('Kolom tidak sesuai.');
                }
                $suggestions[$id] = array_map(fn ($v) => $v ?? '', $fields);
            } else {
                foreach ($fields as $text) {
                    if (! is_string($text) || blank($text) || mb_strlen($text) > 700) {
                        throw new RuntimeException('Periksa hasil analisis.');
                    }
                }
            }
        }

        return $suggestions;
    }
}
