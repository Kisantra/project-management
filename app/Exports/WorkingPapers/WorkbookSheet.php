<?php

namespace App\Exports\WorkingPapers;

use DateTimeImmutable;
use DateTimeInterface;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

final class WorkbookSheet implements WithTitle, WithEvents
{
    private const INK = '203747';
    private const TEAL = '12657B';
    private const MUTED = '506776';

    private const MONEY = [
        'amount', 'amount_a', 'amount_b', 'total_a', 'total_b', 'correction', 'difference', 'remaining', 'net',
        'base_amount', 'tax_amount', 'reported_base', 'reported_tax', 'creditable_amount', 'permanent_difference', 'temporary_difference',
        'disputed', 'accepted', 'denied', 'disputed_amount', 'accepted_amount', 'denied_amount', 'potential_principal',
        'potential_penalty', 'exposure', 'principal', 'interest', 'total', 'inflow', 'non_revenue', 'turnover', 'revenue',
    ];

    private const COUNTS = [
        'number', 'revision', 'revision_number', 'pages', 'documents', 'uncovered', 'count', 'doc_count', 'compared', 'open', 'different',
        'complete', 'days_left', 'required_open', 'pending', 'mismatch', 'missing', 'assessed', 'finished', 'assessed_risks', 'risk_count', 'months',
    ];

    private const DATES = ['as_of_date', 'requested_at', 'due_date', 'kpp_due_date', 'received_at', 'letter_date', 'done_on', 'basis_date', 'start_date', 'assumed_end_date'];

    public function __construct(
        private array $definition, private string $project, private ?string $client, private ?int $year,
        private string $status, private int $revision, private ?string $preparer, private array $sections
    ) {}

    public function title(): string
    {
        return $this->definition['index'].' '.$this->definition['label'];
    }

    public function registerEvents(): array
    {
        return [AfterSheet::class => fn (AfterSheet $event) => $this->write($event->sheet->getDelegate())];
    }

    private function widths(): array
    {
        $widths = [27, 22, 22, 20];
        foreach ($this->sections as $section) {
            if ($section['layout'] !== 'table') {
                continue;
            }
            foreach (array_keys($section['columns']) as $i => $key) {
                $width = min(30, mb_strwidth($section['columns'][$key]) + 3);
                foreach ($section['rows'] as $row) {
                    $value = PaperSections::displayValue($key, $row[$key] ?? '');
                    $text = (string) (is_array($value) ? $value['text'] : $value);
                    $width = max($width, min(40, mb_strwidth($text) + 3));
                    if ($width >= 40) {
                        break;
                    }
                }
                $widths[$i] = max($widths[$i] ?? 14, $width, $this->format($key) === 'money' ? 22 : 0);
            }
        }

        return $widths;
    }

    private function write(Worksheet $sheet): void
    {
        $widths = $this->widths();
        $end = Coordinate::stringFromColumnIndex(count($widths) + 1);
        $sheet->getColumnDimension('A')->setWidth(3);
        foreach ($widths as $i => $width) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($i + 2))->setWidth($width);
        }
        $sheet->setShowGridlines(false);
        $sheet->getTabColor()->setRGB(self::TEAL);
        $sheet->getRowDimension(1)->setRowHeight(9);
        $this->band($sheet, 2, $end, $this->definition['index'].'   /   '.$this->definition['title'], self::TEAL, 'FFFFFF', 16, 36);
        $projectLabel = $this->project;
        if ($this->client && ! str_contains($projectLabel, $this->client)) {
            $projectLabel .= '   ·   '.$this->client;
        }
        $this->band($sheet, 3, $end, $projectLabel, 'E8F2F4', self::INK, 11, 26);
        $meta = array_filter([$this->year ? 'Tahun pajak '.$this->year : null, 'Revisi '.$this->revision, $this->status,
            $this->preparer ? 'Disusun oleh '.$this->preparer : null]);
        $this->band($sheet, 4, $end, implode('   ·   ', $meta), 'F5F8F9', self::MUTED, 10, 23);
        $sheet->freezePane('A5');

        $line = 5;
        foreach ($this->sections as $section) {
            $sheet->getRowDimension($line++)->setRowHeight(9);
            $this->band($sheet, $line++, $end, $section['title'], 'DCEBF0', self::INK, 11, 26);
            if ($section['layout'] === 'details') {
                foreach ($section['columns'] as $key => $label) {
                    $values = $section['rows'][0];
                    $value = PaperSections::displayValue($key, $values[$key] ?? null);
                    // Keep narrative lines readable even on wide, multi-table sheets.
                    $mergedEnd = min(4, count($widths));
                    $span = array_sum(array_slice($widths, 1, $mergedEnd - 1));
                    $cells = $this->chunks($value, $span);
                    foreach ($cells as $i => $chunk) {
                        $last = Coordinate::stringFromColumnIndex($mergedEnd + 1);
                        $sheet->mergeCells("C{$line}:{$last}{$line}");
                        $this->cell($sheet, "B{$line}", $i === 0 ? $label : null, 'text');
                        $this->cell($sheet, "C{$line}", $chunk, $this->format($key));
                        $sheet->getStyle("B{$line}")->getFont()->setBold(true)->getColor()->setRGB(self::MUTED);
                        $sheet->getRowDimension($line++)->setRowHeight($this->height($label, $widths[0], $chunk, $span));
                    }
                }
                continue;
            }
            $columns = $section['columns'];
            $tableEnd = Coordinate::stringFromColumnIndex(count($columns) + 1);
            $range = "B{$line}:{$tableEnd}{$line}";
            $this->fill($sheet, $range, 'F0F4F6');
            $sheet->getStyle($range)->getFont()->setBold(true)->getColor()->setRGB(self::MUTED);
            $headerHeight = 25;
            foreach (array_values($columns) as $i => $label) {
                $this->cell($sheet, Coordinate::stringFromColumnIndex($i + 2).$line, $label, 'text');
                $headerHeight = max($headerHeight, $this->height($label, $widths[$i]));
            }
            $sheet->getRowDimension($line++)->setRowHeight($headerHeight);
            if (! $section['rows']) {
                $sheet->mergeCells("B{$line}:{$end}{$line}");
                $this->cell($sheet, "B{$line}", 'Belum ada data.', 'text');
                $sheet->getStyle("B{$line}")->getFont()->setItalic(true)->getColor()->setRGB(self::MUTED);
                $sheet->getRowDimension($line++)->setRowHeight(22);
            }
            foreach ($section['rows'] as $index => $row) {
                $parts = [];
                foreach (array_keys($columns) as $i => $key) {
                    $parts[$i] = $this->chunks(PaperSections::displayValue($key, $row[$key] ?? null), $widths[$i]);
                }
                $lines = max(array_map('count', $parts));
                for ($part = 0; $part < $lines; $part++) {
                    $height = 23;
                    if (($row['month'] ?? null) === 'Total') {
                        $this->fill($sheet, "B{$line}:{$tableEnd}{$line}", 'E8F2F4');
                        $sheet->getStyle("B{$line}:{$tableEnd}{$line}")->getFont()->setBold(true);
                    } elseif ($index % 2 === 1) {
                        $this->fill($sheet, "B{$line}:{$tableEnd}{$line}", 'F7FAFB');
                    }
                    foreach (array_keys($columns) as $i => $key) {
                        $value = $parts[$i][$part] ?? null;
                        $this->cell($sheet, Coordinate::stringFromColumnIndex($i + 2).$line, $value, $this->format($key));
                        $height = max($height, $this->height($value, $widths[$i]));
                    }
                    $sheet->getRowDimension($line++)->setRowHeight($height);
                }
            }
        }
        $lastRow = $line - 1;
        $sheet->getStyle("B2:{$end}{$lastRow}")->getAlignment()->setVertical('center')->setWrapText(true);
        $sheet->getSheetView()->setZoomScale(90);
        $sheet->setSelectedCell('B2');
        $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setPaperSize(PageSetup::PAPERSIZE_A3)
            ->setFitToWidth(1)->setFitToHeight(0)->setRowsToRepeatAtTopByStartAndEnd(2, 4)->setPrintArea("B2:{$end}{$lastRow}");
        $sheet->getHeaderFooter()->setOddFooter('&L&A&RHalaman &P / &N');
    }

    private function band(Worksheet $sheet, int $row, string $end, string $text, string $background, string $color, int $size, int $height): void
    {
        $range = "B{$row}:{$end}{$row}";
        $sheet->mergeCells($range);
        $sheet->setCellValueExplicit("B{$row}", $text, DataType::TYPE_STRING);
        $this->fill($sheet, $range, $background);
        $sheet->getStyle($range)->getFont()->setSize($size)->setBold($row !== 4)->getColor()->setRGB($color);
        $sheet->getStyle($range)->getAlignment()->setIndent(1);
        $sheet->getRowDimension($row)->setRowHeight($height);
    }

    private function fill(Worksheet $sheet, string $range, string $color): void
    {
        $sheet->getStyle($range)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($color);
    }

    private function format(int|string $key): string
    {
        if (is_int($key)) {
            return 'text'; // Free-form supporting tables can contain invoice numbers or mixed units.
        }
        if ($this->definition['type'] === 'inventory_test' && (str_ends_with($key, '_qty') || $key === 'difference')) {
            return 'quantity';
        }
        if (in_array($key, self::MONEY, true) || ($this->definition['type'] === 'coretax' && str_starts_with($key, 'selisih_'))) {
            return 'money';
        }

        return match (true) {
            in_array($key, self::COUNTS, true) => 'count',
            in_array($key, self::DATES, true) => 'date',
            $key === 'acted_at' => 'datetime',
            in_array($key, ['rate', 'monthly_rate', 'percent'], true) => 'percent',
            default => 'text',
        };
    }

    private function cell(Worksheet $sheet, string $address, mixed $value, string $type): void
    {
        if ($value === null || $value === '') {
            return;
        }
        if (is_array($value)) {
            $sheet->getCell($address)->getHyperlink()->setUrl($value['url']);
            $sheet->getStyle($address)->getFont()->setUnderline(true)->getColor()->setRGB(self::TEAL);
            $value = $value['text'];
        }
        if (in_array($type, ['date', 'datetime'], true)) {
            $date = $value instanceof DateTimeInterface ? $value : new DateTimeImmutable($value);
            $sheet->setCellValueExplicit($address, Date::PHPToExcel($date), DataType::TYPE_NUMERIC);
            $sheet->getStyle($address)->getNumberFormat()->setFormatCode($type === 'date' ? 'dd/mm/yyyy' : 'dd/mm/yyyy hh:mm');
        } elseif ($type !== 'text' && $this->fitsExcelPrecision($value)) {
            $number = $type === 'percent' ? $value / 100 : (float) $value;
            $sheet->setCellValueExplicit($address, $number, DataType::TYPE_NUMERIC);
            $format = match ($type) {
                'money' => '"Rp" #,##0.00;[Red]("Rp" #,##0.00);"Rp" 0.00',
                'percent' => '0.00##%', 'quantity' => '#,##0.###', default => '#,##0',
            };
            $sheet->getStyle($address)->getNumberFormat()->setFormatCode($format);
        } else {
            $sheet->setCellValueExplicit($address, (string) $value, DataType::TYPE_STRING);
        }
    }

    private function fitsExcelPrecision(mixed $value): bool
    {
        if (! is_numeric($value)) {
            return false;
        }
        [$whole, $fraction] = array_pad(explode('.', (string) $value, 2), 2, '');
        $digits = ltrim($whole.rtrim($fraction, '0'), '+-0');

        return strlen($digits) <= 15;
    }

    /** Excel caps row height. Continue long text on additional rows without dropping source characters. */
    private function chunks(mixed $value, float $width): array
    {
        if (! is_string($value) || mb_strlen($value) < 25 && ! str_contains($value, "\n")) {
            return [$value];
        }
        $capacity = max(8, (int) floor($width * .82));
        $chunks = [];
        $chunk = '';
        $lines = 0;
        foreach (explode("\n", $value) as $i => $paragraph) {
            foreach (mb_str_split($paragraph, $capacity * 18) ?: [''] as $j => $piece) {
                $cost = max(1, (int) ceil(mb_strwidth($piece) / $capacity));
                if ($lines && $lines + $cost > 19) {
                    $chunks[] = $chunk;
                    $chunk = '';
                    $lines = 0;
                }
                $chunk .= ($lines && $i > 0 && $j === 0 ? "\n" : '').$piece;
                $lines += $cost;
            }
        }
        $chunks[] = $chunk;

        return $chunks;
    }

    private function height(mixed $value, float $width, mixed $second = null, float $secondWidth = 1): float
    {
        $lines = 1;
        foreach ([[$value, $width], [$second, $secondWidth]] as [$content, $span]) {
            $text = (string) (is_array($content) ? $content['text'] : $content);
            $wrapped = 0;
            foreach (explode("\n", $text) as $paragraph) {
                $wrapped += max(1, (int) ceil(mb_strwidth($paragraph) / max(1, $span * .82)));
            }
            $lines = max($lines, $wrapped);
        }

        return min(409, 8 + 16 * $lines);
    }
}
