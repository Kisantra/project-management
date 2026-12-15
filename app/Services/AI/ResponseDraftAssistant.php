<?php

declare(strict_types=1);

namespace App\Services\AI;

use RuntimeException;

final class ResponseDraftAssistant
{
    public const SECTIONS = [
        'draft' => 'Argumentasi ke DJP', 'analysis' => 'Analisis dan dukungan bukti',
        'gaps' => 'Kekurangan bukti', 'internal' => 'Catatan internal',
    ];

    public function compose(array $input): array
    {
        $codes = array_keys($input['sumber']);
        $object = static fn (array $properties): array => [
            'type' => 'object', 'properties' => $properties,
            'required' => array_keys($properties), 'additionalProperties' => false,
        ];
        $section = $object([
            'text' => ['type' => 'string'],
            'sources' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => $codes]],
        ]);
        $schema = $object(array_fill_keys(['analysis', 'draft', 'gaps', 'internal'], $section));
        $result = DocumentAnalysis::request('response_draft', [[
            'type' => 'input_text', 'text' => json_encode($input, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
        ]], $schema);
        if (array_diff_key($result, self::SECTIONS) || array_diff_key(self::SECTIONS, $result)) {
            throw new RuntimeException('Struktur draf tidak sesuai.');
        }
        foreach (self::SECTIONS as $key => $label) {
            $item = $result[$key];
            $text = $item['text'] ?? null;
            $refs = $item['sources'] ?? null;
            if (! is_string($text) || blank($text) || mb_strlen($text) > 4500
                || ! is_array($refs) || ! array_is_list($refs) || ! $refs
                || count(array_filter($refs, 'is_string')) !== count($refs) || array_diff($refs, $codes)
                || ($key === 'draft' && array_diff(['A-1', 'T-1'], $refs))) {
                throw new RuntimeException('Teks atau sumber draf tidak sesuai.');
            }
            // Only server-rendered amounts may enter the proposed text. Check before substituting.
            $plain = str_replace(array_keys($input['angka']), '', $text);
            if (preg_match('/\[\[|\]\]|\b(?:rp|idr)(?:\b|\d)|\d{3,}|\d[.,]\d|\d\s*%|\b(?:rupiah|ribu|juta|miliar|triliun)\b/iu', $plain)
                || ($key === 'draft' && preg_match('/\b(?:[ABTEK]-\d+|catatan internal|pasal\s+\d)|\[(?:klien|disamarkan)\]/iu', $plain))) {
                throw new RuntimeException('Nominal atau redaksi tidak dapat divalidasi.');
            }
            preg_match_all('/\[\[(B-\d+)\]\]/', $text, $evidence);
            if (array_diff($evidence[1], $refs)) {
                throw new RuntimeException('Rujukan nominal bukti tidak lengkap.');
            }
            $result[$key] = ['text' => strtr(trim($text), $input['angka']), 'sources' => array_values(array_unique($refs))];
        }

        return $result;
    }

    public static function notes(array $result): string
    {
        $notes = [];
        foreach (['analysis', 'gaps', 'internal'] as $key) {
            $notes[] = self::SECTIONS[$key].' · '.implode(', ', $result[$key]['sources'])."\n".$result[$key]['text'];
        }

        return implode("\n\n", $notes);
    }
}
