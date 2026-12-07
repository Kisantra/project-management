<?php

namespace App\Exports\WorkingPapers;

use Carbon\CarbonImmutable;
use Dompdf\FontMetrics;

final class PdfPaperLayout
{
    // A4 portrait, with an 18 mm margin on either side.
    private const TABLE_WIDTH_PT = 493;
    public const FONT_FAMILY = 'Arial';
    public const TABLE_FONT_PT = 10;

    public function __construct(private FontMetrics $metrics) {}

    /** Dompdf keeps table rows together. Let long narrative entries flow across pages as paragraphs. */
    public function blocks(array $section, string $type): iterable
    {
        $columns = $section['columns'];
        $rows = [];
        foreach ($section['rows'] as $offset => $row) {
            $fields = [];
            $long = false;
            foreach ($columns as $key => $label) {
                $cell = self::cell($key, $row[$key] ?? null, $type);
                $fields[$key] = $cell + ['label' => $label];
                $long = $long || mb_strlen($cell['text']) > 220 || substr_count($cell['text'], "\n") > 4;
            }

            if ($section['layout'] === 'details' || $long) {
                yield from $this->tables($columns, $rows);
                $rows = [];
                $filled = array_filter($fields, fn ($field) => $field['text'] !== '');
                $narrative = array_filter($filled, fn ($field) => mb_strlen($field['text']) > 60 || str_contains($field['text'], "\n"));
                yield ['kind' => 'details', 'label' => $section['layout'] === 'table' ? 'Baris '.($offset + 1) : null,
                    'fields' => $filled, 'compact' => ! $narrative];
            } else {
                $rows[$offset] = $fields;
            }
        }
        yield from $this->tables($columns, $rows);
    }

    private function tables(array $columns, array $rows): iterable
    {
        if (! $rows || ! $columns) {
            return;
        }

        $regular = $this->metrics->getFont(self::FONT_FAMILY);
        $bold = $this->metrics->getFont(self::FONT_FAMILY, 'bold');
        $minimums = [];
        foreach ($columns as $key => $label) {
            $width = $this->wordWidth($label, $bold);
            foreach ($rows as $row) {
                $cell = $row[$key];
                $width = max($width, $cell['numeric']
                    ? $this->metrics->getTextWidth($cell['text'], $regular, self::TABLE_FONT_PT)
                    : $this->wordWidth($cell['text'], $regular));
            }
            $minimums[$key] = ceil($width) + 12; // Cell padding and rounding in the PDF renderer.
        }

        $first = array_key_first($columns);
        $others = array_slice($minimums, 1, null, true);
        if ($minimums[$first] + ($others ? max($others) : 0) > self::TABLE_WIDTH_PT) {
            // A long identifier or custom heading cannot share a line with the identifying column.
            foreach ($rows as $offset => $fields) {
                yield ['kind' => 'details', 'label' => 'Baris '.($offset + 1), 'compact' => false,
                    'fields' => array_filter($fields, fn ($field) => $field['text'] !== '')];
            }
            return;
        }

        $identity = [$first => $columns[$first]];
        $group = $identity;
        $used = $minimums[$first];
        foreach ($others as $key => $width) {
            if (count($group) >= 5 || $used + $width > self::TABLE_WIDTH_PT) {
                yield ['kind' => 'table', 'columns' => $group, 'rows' => array_values($rows)];
                $group = $identity;
                $used = $minimums[$first];
            }
            $group[$key] = $columns[$key];
            $used += $width;
        }
        yield ['kind' => 'table', 'columns' => $group, 'rows' => array_values($rows)];
    }

    private function wordWidth(string $text, string $font): float
    {
        $width = 0.0;
        foreach (preg_split('/[ \t\r\n]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $width = max($width, $this->metrics->getTextWidth($word, $font, self::TABLE_FONT_PT));
        }

        return $width;
    }

    private static function cell(int|string $key, mixed $raw, string $type): array
    {
        $value = PaperSections::displayValue($key, $raw);
        $format = PaperSections::valueType($type, $key);
        $url = null;
        if (is_array($value)) {
            $url = $value['url'];
            $value = $value['text'];
        }
        $text = (string) $value;
        $numeric = in_array($format, ['money', 'quantity', 'count', 'percent'], true);
        if ($numeric && preg_match('/^(-?)(\d+)(?:\.(\d+))?$/D', $text, $match)) {
            $integer = preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $match[2]);
            $fraction = rtrim($match[3] ?? '', '0');
            if ($format === 'money' && $fraction !== '') {
                $fraction = str_pad($fraction, 2, '0');
            }
            $text = ($format === 'money' ? 'Rp ' : '').$match[1].$integer
                .($fraction !== '' ? ','.$fraction : '').($format === 'percent' ? '%' : '');
        } elseif ($text !== '' && in_array($format, ['date', 'datetime'], true)) {
            $text = CarbonImmutable::parse($value)->format($format === 'date' ? 'd/m/Y' : 'd/m/Y H:i');
        }

        return ['text' => $text, 'url' => $url, 'numeric' => $numeric];
    }
}
