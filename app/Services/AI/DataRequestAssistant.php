<?php

declare(strict_types=1);

namespace App\Services\AI;

use RuntimeException;

final class DataRequestAssistant
{
    public const PRIORITIES = ['high' => 'Tinggi', 'medium' => 'Sedang', 'low' => 'Rendah'];

    public function suggest(array $input): array
    {
        $object = static fn (array $fields): array => ['type' => 'object', 'additionalProperties' => false,
            'required' => array_keys($fields), 'properties' => $fields];
        $text = ['type' => 'string'];
        $ids = array_keys($input['inventory']);
        $pointKeys = array_keys($input['points']);
        $fields = [
            'name' => $text, 'existing' => ['type' => ['string', 'null'], 'enum' => [...$ids, null]],
            'points' => ['type' => 'array', 'items' => $text + ['enum' => $pointKeys]],
            'priority' => $text + ['enum' => array_keys(self::PRIORITIES)],
            'period' => $text, 'reason' => $text, 'description' => $text,
        ];
        $schema = $object(['items' => ['type' => 'array', 'items' => $object($fields)]]);
        $answer = DocumentAnalysis::request('data_requests', [[
            'type' => 'input_text', 'text' => json_encode($input, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
        ]], $schema);
        $items = $answer['items'] ?? null;
        if (! is_array($items) || ! array_is_list($items) || count($items) > 18) {
            throw new RuntimeException('Jumlah usulan tidak sesuai.');
        }
        foreach ($items as &$item) {
            if (! is_array($item) || array_diff_key($fields, $item) || array_diff_key($item, $fields)
                || ! in_array($item['existing'], [null, ...$ids], true)
                || ! in_array($item['priority'], array_keys(self::PRIORITIES), true)
                || ! is_array($item['points']) || ! array_is_list($item['points']) || ! $item['points']
                || count(array_filter($item['points'], 'is_string')) !== count($item['points'])
                || count($item['points']) !== count(array_unique($item['points']))
                || array_diff($item['points'], $pointKeys)) {
                throw new RuntimeException('Rujukan usulan tidak tersedia.');
            }
            foreach (['name' => 255, 'reason' => 900, 'period' => 120, 'description' => 1200] as $field => $limit) {
                if (! is_string($item[$field]) || blank($item[$field]) || mb_strlen($item[$field]) > $limit) {
                    throw new RuntimeException('Teks usulan tidak sesuai.');
                }
                $item[$field] = trim(preg_replace('/\s+/u', ' ', $item[$field]));
            }
        }
        unset($item);
        usort($items, fn ($a, $b) => array_search($a['priority'], array_keys(self::PRIORITIES), true) <=> array_search($b['priority'], array_keys(self::PRIORITIES), true));

        return $items;
    }
}
