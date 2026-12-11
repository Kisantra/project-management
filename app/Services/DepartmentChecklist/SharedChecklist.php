<?php

namespace App\Services\DepartmentChecklist;

use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use RuntimeException;

class SharedChecklist
{
    public const OPTIONS = ['Belum dipilih', 'Tax Compliance', 'Tax Audit'];

    public function create(string $workbook): string
    {
        $book = IOFactory::load($workbook);
        $sheet = $book->getSheetByName('Checklist');
        if (! $sheet || $book->getSheetCount() !== 1) {
            throw new InvalidArgumentException('Sheet Checklist tidak ditemukan.');
        }

        $rows = $this->readRows($sheet);
        $token = bin2hex(random_bytes(24));
        $dir = $this->directory($token);
        File::ensureDirectoryExists($dir, 0700, true);

        try {
            if (! File::copy($workbook, $dir.'/template.xlsx')) {
                throw new RuntimeException('Template Excel gagal disimpan.');
            }
            File::replace($dir.'/rows.json', json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        } catch (\Throwable $e) {
            File::deleteDirectory($dir);
            throw $e;
        }

        return $token;
    }

    private function readRows(Worksheet $sheet): array
    {
        $rows = [];
        $groups = $sheet->getTableCollection();
        foreach ($groups as $table) {
            [$start, $end] = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::rangeBoundaries($table->getRange());
            $header = $start[1];
            $labels = $sheet->rangeToArray("B{$header}:H{$header}", null, false, false)[0];
            if ($start[0] !== 2 || $end[0] !== 8 || $labels !== ['Nama proyek', 'Departemen', 'Klien', 'Departemen di server', 'Status proyek', 'Jatuh tempo', 'ID proyek']) {
                throw new InvalidArgumentException('Gunakan format Checklist Klien Aktif per SOP.');
            }
            $sop = (string) $sheet->getCell('B'.($header - 1))->getValue();
            for ($i = $header + 1; $i <= $end[1]; $i++) {
                [$name, $choice, $client, $department, $status, $due, $id] = $sheet->rangeToArray("B{$i}:H{$i}", null, false, false)[0];
                $id = (string) $id;
                $choice = $choice ?: self::OPTIONS[0];
                if (! ctype_digit($id) || isset($rows[$id]) || ! $name || ! $client || ! is_numeric($due) || ! in_array($choice, self::OPTIONS, true)) {
                    throw new InvalidArgumentException("Data proyek tidak valid di baris {$i}.");
                }
                $rows[$id] = [
                    'id' => $id, 'row' => $i, 'sop' => $sop, 'name' => $name, 'client' => $client,
                    'department' => $department, 'status' => $status, 'due' => Date::excelToDateTimeObject($due)->format('d/m/Y'),
                    'choice' => $choice, 'version' => 0,
                ];
            }
        }
        if ($rows === []) {
            throw new InvalidArgumentException('Tidak ada kelompok proyek dalam checklist.');
        }
        uasort($rows, fn (array $a, array $b) => $a['row'] <=> $b['row']);

        return $rows;
    }

    public function rows(string $token): array
    {
        $file = $this->directory($token).'/rows.json';
        abort_unless(is_file($file), 404);

        return json_decode(File::get($file), true, flags: JSON_THROW_ON_ERROR);
    }

    public function choose(string $token, string $id, string $choice, int $version): array
    {
        $dir = $this->directory($token);
        abort_unless(is_file($dir.'/rows.json'), 404);
        $lock = fopen($dir.'/write.lock', 'c');
        if (! $lock) {
            throw new RuntimeException('Gagal membuka penyimpanan checklist.');
        }
        try {
            if (! flock($lock, LOCK_EX)) {
                throw new RuntimeException('Checklist sedang tidak dapat disimpan.');
            }
            $rows = $this->rows($token);
            abort_unless(isset($rows[$id]), 404);
            $current = $rows[$id];
            $conflict = $current['version'] !== $version && $current['choice'] !== $choice;
            if (! $conflict && $current['choice'] !== $choice) {
                $current['choice'] = $choice;
                $current['version']++;
                $rows[$id] = $current;
                File::replace($dir.'/rows.json', json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
            }

            return ['choice' => $current['choice'], 'version' => $current['version'], 'conflict' => $conflict];
        } finally {
            fclose($lock);
        }
    }

    public function export(string $token): string
    {
        $rows = $this->rows($token);
        return (new ChecklistWorkbook)->export($this->directory($token).'/template.xlsx', $rows);
    }

    private function directory(string $token): string
    {
        abort_unless(preg_match('/\A[a-f0-9]{48}\z/', $token), 404);

        return storage_path('app/private/checklist-departemen/'.hash('sha256', $token));
    }
}
