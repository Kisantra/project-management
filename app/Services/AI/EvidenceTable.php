<?php

declare(strict_types=1);

namespace App\Services\AI;

use DateTimeInterface;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Cell\ErrorCell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;
use Throwable;
use ZipArchive;

final class EvidenceTable
{
    public const MAX_TEXT = 120000;

    public function __construct(
        private readonly int $maxRows = 1000,
        private readonly int $maxText = self::MAX_TEXT,
        private readonly bool $keepNumericTypes = false,
    ) {}

    /** Indexed by physical sheet and row so blank rows never shift citations. */
    public function read(string $bytes, string $type, string $code): array
    {
        $temp = tmpfile();
        if (! $temp) {
            throw ValidationException::withMessages(['files' => 'Penyimpanan sementara tidak tersedia.']);
        }
        try {
            throw_if(fwrite($temp, $bytes) !== strlen($bytes));
            $rows = $type === 'csv'
                ? $this->csv($temp, $code)
                : $this->workbook(stream_get_meta_data($temp)['uri'], $code);
            if (! $rows) {
                throw ValidationException::withMessages(['files' => "$code tidak memiliki baris yang dapat dibaca."]);
            }
            if (strlen(json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) > $this->maxText) {
                throw ValidationException::withMessages(['files' => "$code terlalu besar. Pisahkan bagian transaksi yang relevan."]);
            }

            return $rows;
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable) {
            throw ValidationException::withMessages(['files' => "$code tidak terbaca. Gunakan XLSX tanpa kata sandi atau CSV UTF-8."]);
        } finally {
            fclose($temp);
        }
    }

    private function workbook(string $path, string $code): array
    {
        $zip = new ZipArchive;
        throw_unless($zip->open($path, ZipArchive::RDONLY) === true);
        try {
            $size = 0;
            throw_if($zip->numFiles > 1500 || $zip->locateName('xl/workbook.xml') === false);
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $size += $zip->statIndex($i)['size'];
                throw_if($size > 30 * 1024 * 1024);
            }
        } finally {
            $zip->close();
        }
        $options = new Options;
        $options->SHOULD_PRESERVE_EMPTY_ROWS = true;
        $reader = new Reader($options);
        $rows = [];
        try {
            $reader->open($path);
            foreach ($reader->getSheetIterator() as $sheet) {
                if (! $sheet->isVisible()) {
                    continue;
                }
                foreach ($sheet->getRowIterator() as $n => $row) {
                    $values = $numeric = [];
                    foreach ($row->getCells() as $index => $cell) {
                        if ($cell instanceof ErrorCell) {
                            $values[$index] = '[galat sel]';

                            continue;
                        }
                        // Never execute formulas or follow external links.
                        $value = $cell instanceof FormulaCell ? $cell->getComputedValue() ?? '[rumus tanpa nilai]' : $cell->getValue();
                        if ($this->keepNumericTypes && (is_int($value) || is_float($value))) {
                            $numeric[$index] = true;
                        }
                        $values[$index] = match (true) {
                            $value instanceof DateTimeInterface => $value->format('Y-m-d H:i:s'),
                            is_bool($value) => $value ? 'TRUE' : 'FALSE',
                            is_float($value) => json_encode($value, JSON_THROW_ON_ERROR),
                            $value === null || is_scalar($value) => (string) $value,
                            default => '[format tidak terbaca]',
                        };
                    }
                    $this->add($rows, $code, $sheet->getIndex() + 1, $sheet->getName(), $n, $values, $numeric);
                }
            }
        } finally {
            $reader->close();
        }

        return $rows;
    }

    /** @param resource $stream */
    private function csv(mixed $stream, string $code): array
    {
        rewind($stream);
        // Exports may start with a title or blank lines above the column names.
        $delimiter = ',';
        for ($i = 0; $i < 15 && ($line = fgets($stream)) !== false; $i++) {
            $semicolon = count(str_getcsv($line, ';', '"', ''));
            $comma = count(str_getcsv($line, ',', '"', ''));
            if ($semicolon !== $comma) {
                $delimiter = $semicolon > $comma ? ';' : ',';
                break;
            }
        }
        rewind($stream);
        $rows = [];
        $n = 0;
        while (($values = fgetcsv($stream, null, $delimiter, '"', '')) !== false) {
            $values[0] = preg_replace('/^\xEF\xBB\xBF/', '', $values[0] ?? '');
            $this->add($rows, $code, 1, 'CSV', ++$n, $values);
        }

        return $rows;
    }

    private function add(array &$rows, string $code, int $sheet, string $name, int $n, array $values, array $numeric = []): void
    {
        if ($n > 10000 || count($rows) >= $this->maxRows) {
            throw ValidationException::withMessages(['files' => "$code terlalu panjang. Pilih maksimal {$this->maxRows} baris data dalam 10.000 baris pertama."]);
        }
        $cells = $numbers = [];
        foreach ($values as $column => $value) {
            if (blank($value)) {
                continue;
            }
            if ($column >= 52 || strlen($value) > 4000 || str_contains($value, "\0")) {
                throw ValidationException::withMessages(['files' => "Periksa $code baris $n. Batas kolom sampai AZ dan isi tiap sel maksimal 4.000 byte teks."]);
            }
            $letter = ($column >= 26 ? 'A' : '').chr(65 + $column % 26);
            $cells[$letter] = trim($value);
            if (isset($numeric[$column])) {
                $numbers[] = $letter;
            }
        }
        if ($cells) {
            $rows["$code/S$sheet/R$n"] = ['sheet' => $name, 'row' => $n, 'cells' => $cells];
            if ($numbers) {
                $rows["$code/S$sheet/R$n"]['numeric'] = $numbers;
            }
        }
    }
}
