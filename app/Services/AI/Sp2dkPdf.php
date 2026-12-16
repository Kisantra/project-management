<?php

declare(strict_types=1);

namespace App\Services\AI;

use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

class Sp2dkPdf
{
    public const MAX_PAGES = 20;

    private const BIN_DIRS = ['/usr/bin', '/usr/local/bin', '/opt/homebrew/bin'];

    public function pages(string $bytes): int
    {
        if (! str_starts_with($bytes, '%PDF-') || strlen($bytes) > 10 * 1024 * 1024) {
            throw ValidationException::withMessages(['pdf' => 'Pilih PDF hingga 10 MB.']);
        }
        if ($program = $this->poppler('pdfinfo')) {
            $info = $this->run([$program, '-'], $bytes);
            $pages = preg_match('/^Pages:\s+(\d+)/m', $info, $matches) && preg_match('/^Encrypted:\s+no/m', $info)
                ? (int) $matches[1] : 0;
        } else {
            $pages = (int) $this->run($this->pdfJs('pages'), $bytes);
        }
        if ($pages < 1 || $pages > self::MAX_PAGES) {
            throw ValidationException::withMessages(['pdf' => 'Gunakan PDF tanpa kata sandi dengan 1–20 halaman.']);
        }

        return $pages;
    }

    public function page(string $bytes, int $page): string
    {
        $program = $this->poppler('pdftoppm');

        return $this->run($program
            ? [$program, '-f', (string) $page, '-l', (string) $page, '-singlefile', '-scale-to', '1600', '-png', '-']
            : $this->pdfJs('page', $page), $bytes);
    }

    /** Text layers are optional. A scan may have images only. */
    public function pageTexts(string $bytes): array
    {
        try {
            $program = $this->poppler('pdftotext');
            $text = $this->run($program ? [$program, '-layout', '-enc', 'UTF-8', '-', '-'] : $this->pdfJs('text'), $bytes);
        } catch (ValidationException) {
            return [];
        }

        return array_map('trim', explode("\f", $text));
    }

    private function poppler(string $name): ?string
    {
        $directory = config('services.openai.poppler_bin');
        if ($directory) {
            $path = rtrim($directory, '/').'/'.$name;

            return is_file($path) && is_executable($path) ? $path : null;
        }

        return (new ExecutableFinder)->find($name, null, self::BIN_DIRS);
    }

    private function pdfJs(string $action, int $page = 0): array
    {
        $node = config('services.openai.node_binary') ?: (new ExecutableFinder)->find('node', 'node', self::BIN_DIRS);

        return [$node, '--max-old-space-size=256', resource_path('js/read-pdf.mjs'), $action, (string) self::MAX_PAGES, (string) $page];
    }

    private function run(array $command, string $bytes): string
    {
        $env = array_filter(['LC_ALL' => 'C', 'FONTCONFIG_FILE' => config('services.openai.fontconfig_file')]);
        $process = new Process($command, null, $env, $bytes, 18);
        try {
            $process->run();
        } catch (\Throwable) {
            throw ValidationException::withMessages(['pdf' => 'PDF gagal dibaca. Periksa berkas atau hubungi admin.']);
        }
        if (! $process->isSuccessful() || $process->getOutput() === '') {
            throw ValidationException::withMessages(['pdf' => in_array($process->getExitCode(), [78, 126, 127], true)
                ? 'Pembaca PDF belum tersedia. Minta admin memeriksa Poppler atau Node.js dan PDF.js.'
                : 'PDF tidak terbaca. Periksa apakah berkas rusak atau dilindungi kata sandi.']);
        }

        return $process->getOutput();
    }
}
