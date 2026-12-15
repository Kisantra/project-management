<?php

declare(strict_types=1);

namespace App\Services\AI;

use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

class Sp2dkPdf
{
    public const MAX_PAGES = 20;

    public function pages(string $bytes): int
    {
        if (! str_starts_with($bytes, '%PDF-') || strlen($bytes) > 10 * 1024 * 1024) {
            throw ValidationException::withMessages(['pdf' => 'Pilih PDF hingga 10 MB.']);
        }
        $info = $this->run('pdfinfo', ['-'], $bytes);
        if (! preg_match('/^Pages:\s+(\d+)/m', $info, $matches)
            || ! preg_match('/^Encrypted:\s+no/m', $info)
            || (int) $matches[1] < 1 || (int) $matches[1] > self::MAX_PAGES) {
            throw ValidationException::withMessages(['pdf' => 'Gunakan PDF tanpa kata sandi dengan 1–20 halaman.']);
        }

        return (int) $matches[1];
    }

    public function page(string $bytes, int $page): string
    {
        return $this->run('pdftoppm', ['-f', (string) $page, '-l', (string) $page, '-singlefile', '-scale-to', '1600', '-png', '-'], $bytes);
    }

    /** Text layers are optional. A scan may have images only. */
    public function pageTexts(string $bytes): array
    {
        try {
            $text = $this->run('pdftotext', ['-layout', '-enc', 'UTF-8', '-', '-'], $bytes);
        } catch (ValidationException) {
            return [];
        }

        return array_map('trim', explode("\f", $text));
    }

    private function run(string $name, array $arguments, string $bytes): string
    {
        $directory = config('services.openai.poppler_bin');
        $program = $directory ? rtrim($directory, '/').'/'.$name : $name;
        $env = array_filter(['LC_ALL' => 'C', 'FONTCONFIG_FILE' => config('services.openai.fontconfig_file')]);
        $process = new Process([$program, ...$arguments], null, $env, $bytes, 18);
        try {
            $process->run();
        } catch (\Throwable) {
            throw ValidationException::withMessages(['pdf' => 'PDF gagal dibaca. Periksa berkas atau hubungi admin.']);
        }
        if (! $process->isSuccessful() || $process->getOutput() === '') {
            throw ValidationException::withMessages(['pdf' => in_array($process->getExitCode(), [126, 127], true)
                ? 'Pembaca PDF belum tersedia. Minta admin memasang Poppler.'
                : 'PDF tidak terbaca. Periksa apakah berkas rusak atau dilindungi kata sandi.']);
        }

        return $process->getOutput();
    }
}
