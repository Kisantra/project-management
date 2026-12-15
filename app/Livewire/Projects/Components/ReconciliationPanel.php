<?php

declare(strict_types=1);

namespace App\Livewire\Projects\Components;

use App\Jobs\AssistReconciliation;
use App\Models\WorkingPaper;
use App\Services\AI\ReconciliationAssistant;
use App\Services\Projects\EqualizationPaper;
use App\Services\Projects\ReconciliationDraft;
use App\Services\Projects\ReconciliationInput;
use App\Services\Projects\TransactionMatcher;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class ReconciliationPanel extends Component
{
    use WithFileUploads;

    private const PAGE_SIZE = 20;

    #[Locked]
    public int $paperId;

    #[Locked]
    public string $step = 'closed';

    #[Locked]
    public ?string $batch = null;

    #[Locked]
    public ?string $requestId = null;

    #[Locked]
    public array $chosen = [];

    #[Locked]
    public array $excluded = [];

    #[Locked]
    public array $advice = [];

    #[Locked]
    public string $message = '';

    #[Locked]
    public int $pageNumber = 1;

    #[Locked]
    public int $activeTable = 0;

    public array $left = [];

    public array $right = [];

    public array $maps = [];

    public string $filter = 'all';

    public string $search = '';

    public bool $reviewed = false;

    #[Computed]
    public function paper(): WorkingPaper
    {
        $paper = WorkingPaper::with('project.client')->findOrFail($this->paperId);
        abort_unless(ReconciliationDraft::allowed($paper, auth()->user()), 403);

        return $paper;
    }

    private function annual(): bool
    {
        return $this->paper->index_code === 'K-1';
    }

    private function key(string $id): string
    {
        return ReconciliationDraft::key(auth()->id(), $this->paperId, $id);
    }

    #[Computed]
    public function draft(): ?array
    {
        if (! $this->batch) {
            return null;
        }
        $data = ReconciliationDraft::read($this->key($this->batch));

        return $data && $data['version'] === ReconciliationDraft::version($this->paper) ? $data : null;
    }

    #[Computed]
    public function report(): array
    {
        return TransactionMatcher::compare($this->draft['tables'], $this->chosen, $this->annual(), (int) $this->paper->tax_year, $this->excluded);
    }

    private function available(string ...$steps): bool
    {
        abort_unless(in_array($this->step, $steps, true), 403);
        if (! $this->draft) {
            $this->step = 'expired';

            return false;
        }

        return true;
    }

    public function open(): void
    {
        $this->paper;
        if ($this->step === 'closed') {
            $this->step = 'upload';
        }
        $this->dispatch('open-modal', id: 'reconcile-'.$this->getId());
    }

    public function restart(): void
    {
        $this->paper;
        foreach (array_filter([$this->batch, $this->requestId]) as $id) {
            Cache::forget($this->key($id));
        }
        $this->clearUploads();
        $this->resetExcept('paperId');
        $this->resetValidation();
        unset($this->draft, $this->report);
        $this->step = 'upload';
    }

    private function clearUploads(): void
    {
        foreach (array_merge($this->left, $this->right) as $file) {
            if ($file instanceof TemporaryUploadedFile) {
                $file->delete();
            }
        }
        $this->reset('left', 'right');
    }

    public function removeUpload(string $field, int $i): void
    {
        abort_unless($this->step === 'upload' && in_array($field, ['left', 'right'], true)
            && ($this->{$field}[$i] ?? null) instanceof TemporaryUploadedFile, 422);
        $this->{$field}[$i]->delete();
        array_splice($this->{$field}, $i, 1);
        $this->resetValidation();
    }

    public function prepare(): void
    {
        abort_unless($this->step === 'upload', 403);
        $this->paper;
        $this->resetValidation();
        $this->validate([
            'left' => 'required|array|min:1|max:4', 'right' => 'required|array|min:1|max:4',
            'left.*' => 'required|file|max:10240', 'right.*' => 'required|file|max:10240',
        ], [
            'required' => 'Pilih berkas untuk kedua sisi.', 'max' => 'Maksimal empat berkas per sisi, 10 MB per berkas.',
        ]);
        $this->limit('parse', 10);
        $files = [];
        $size = 0;
        foreach (['left' => 'a', 'right' => 'b'] as $field => $side) {
            foreach ($this->{$field} as $file) {
                abort_unless($file instanceof TemporaryUploadedFile, 422);
                $name = $file->getClientOriginalName();
                $format = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                if (! in_array($format, ['xlsx', 'csv'], true) || ($size += $file->getSize()) > 20 * 1024 * 1024) {
                    throw ValidationException::withMessages(['files' => 'Gunakan XLSX atau CSV dengan total maksimal 20 MB.']);
                }
                $files[] = compact('name', 'side', 'format') + ['bytes' => $file->get()];
            }
        }
        $this->start($files, false);
    }

    public function example(): void
    {
        abort_unless(app()->environment('local', 'testing') && $this->step === 'upload', 403);
        $this->start(ReconciliationInput::example($this->annual(), (int) $this->paper->tax_year), true);
    }

    private function start(array $files, bool $example): void
    {
        $tables = ReconciliationInput::parse($files);
        $version = ReconciliationDraft::version($this->paper);
        $this->batch = (string) Str::uuid();
        ReconciliationDraft::put($this->key($this->batch), compact('tables', 'version', 'example'));
        unset($this->draft);
        $this->maps = array_map(fn ($table) => ReconciliationInput::guess($table, $this->annual()), $tables);
        $this->clearUploads();
        $this->resetValidation();
        $this->step = 'mapping';
    }

    public function selectTable(int $id): void
    {
        if ($this->available('mapping') && isset($this->draft['tables'][$id])) {
            $this->activeTable = $id;
        }
    }

    public function changeHeader(int $number): void
    {
        if (! $this->available('mapping') || $this->requestId) {
            return;
        }
        $table = $this->draft['tables'][$this->activeTable];
        abort_unless(isset($table['rows'][$number]), 422);
        $this->maps[$this->activeTable] = ReconciliationInput::guess($table, $this->annual(), $number);
        $this->resetValidation();
        $this->message = '';
    }

    public function compare(): void
    {
        if (! $this->available('mapping') || $this->requestId) {
            return;
        }
        $this->resetValidation();
        $this->chosen = ReconciliationInput::validate($this->draft['tables'], $this->maps, $this->annual());
        $this->reset('search', 'filter', 'pageNumber', 'message', 'reviewed', 'excluded', 'advice');
        $this->step = 'results';
    }

    public function remap(): void
    {
        if ($this->available('results') && ! $this->requestId) {
            $this->step = 'mapping';
            $this->message = '';
            $this->resetValidation();
        }
    }

    public function toggleRow(string $id): void
    {
        if (! $this->available('results') || $this->requestId) {
            return;
        }
        abort_unless(preg_match('/^(\d+)-(\d+)$/D', $id, $match)
            && isset($this->chosen[$match[1]], $this->draft['tables'][$match[1]]['rows'][$match[2]])
            && $match[2] > $this->chosen[$match[1]]['header'], 422);
        $this->excluded = in_array($id, $this->excluded, true)
            ? array_values(array_diff($this->excluded, [$id])) : [...$this->excluded, $id];
        $this->reset('advice', 'reviewed', 'message');
        $this->resetValidation();
        unset($this->report);
        if (empty($this->report['counts'][$this->filter])) {
            $this->filter = 'all';
        }
    }

    public function updatedSearch(): void
    {
        $this->pageNumber = 1;
    }

    public function updatedFilter(): void
    {
        $this->pageNumber = 1;
    }

    public function paginate(int $page): void
    {
        if ($this->available('results', 'preview')) {
            $this->pageNumber = max(1, min($page, 500));
        }
    }

    public function preview(): void
    {
        if (! $this->available('results') || $this->requestId || $this->report['issues']) {
            return;
        }
        $this->reset('pageNumber', 'reviewed', 'message');
        $this->resetValidation();
        $this->step = 'preview';
    }

    public function back(): void
    {
        if ($this->available('preview')) {
            $this->step = 'results';
            $this->reset('pageNumber', 'reviewed');
            $this->resetValidation();
        }
    }

    public function save(): void
    {
        if (! $this->available('preview')) {
            return;
        }
        $this->validate(['reviewed' => 'accepted'], ['reviewed.accepted' => 'Periksa dan konfirmasi angka terlebih dahulu.']);
        $count = ReconciliationDraft::apply($this->paper, auth()->user(), $this->draft['version'], $this->draft['tables'], $this->report);
        $this->restart();
        $this->step = 'closed';
        $this->dispatch('close-modal', id: 'reconcile-'.$this->getId());
        $this->dispatch('reconciliation-applied', paperId: $this->paperId, count: $count);
    }

    private function limit(string $action, int $max): void
    {
        $key = 'wp-reconcile:'.$action.':'.auth()->id();
        if (RateLimiter::tooManyAttempts($key, $max)) {
            throw ValidationException::withMessages(['files' => 'Batas percobaan tercapai. Coba lagi dalam satu menit.']);
        }
        RateLimiter::hit($key, 60);
    }

    private function aiInput(): array
    {
        return $this->step === 'mapping'
            ? ReconciliationAssistant::headers($this->draft['tables'], $this->maps)
            : ReconciliationAssistant::patterns($this->report);
    }

    public function assist(): void
    {
        if (! $this->available('mapping', 'results') || $this->requestId) {
            return;
        }
        $this->resetValidation();
        $input = $this->aiInput();
        if (! $input) {
            $this->message = 'Tidak ada kolom atau temuan untuk dianalisis.';

            return;
        }
        $this->limit('ai', 6);
        $id = (string) Str::uuid();
        $this->message = '';
        ReconciliationDraft::put($this->key($id), [
            'status' => 'pending', 'version' => $this->draft['version'], 'batch' => $this->batch,
            'mode' => $this->step === 'mapping' ? 'mapping' : 'review', 'input' => $input,
            'hash' => hash('sha256', json_encode($input, JSON_THROW_ON_ERROR)),
        ], 3);
        $this->requestId = $id;
        try {
            AssistReconciliation::dispatch(auth()->id(), $this->paperId, $id);
        } catch (Throwable) {
            $this->requestId = null;
            $this->message = 'Antrean AI tidak tersedia. Anda tetap dapat melanjutkan secara manual.';

            return;
        }
        $this->checkProgress();
    }

    public function checkProgress(): void
    {
        if (! $this->requestId || $this->step === 'expired' || ! $this->available('mapping', 'results')) {
            return;
        }
        $key = $this->key($this->requestId);
        $data = ReconciliationDraft::read($key);
        if (($data['status'] ?? null) === 'pending') {
            return;
        }
        $this->requestId = null;
        Cache::forget($key);
        if (($data['status'] ?? null) !== 'done' || $data['hash'] !== hash('sha256', json_encode($this->aiInput(), JSON_THROW_ON_ERROR))) {
            $this->message = 'Saran AI tidak tersedia. Periksa pilihan atau lanjutkan secara manual.';

            return;
        }
        if ($this->step === 'mapping') {
            foreach ($data['result'] as $source => $fields) {
                $id = (int) substr($source, 1);
                $this->maps[$id] = array_replace($this->maps[$id], $fields);
            }
            $this->message = 'Saran AI diterapkan. Periksa setiap tabel sebelum mencocokkan.';
        } else {
            $this->advice = $data['result'];
        }
    }

    public function downloadCsv(): ?StreamedResponse
    {
        if (! $this->available('results', 'preview')) {
            return null;
        }
        $report = $this->report;
        $tables = $this->draft['tables'];

        return response()->streamDownload(function () use ($report, $tables) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Grup', 'Status', 'Sisi', 'Berkas', 'Lembar', 'Baris', 'Referensi atau pos', 'Tanggal atau masa', 'Pihak', 'Nilai', 'Masalah'], ';', '"', '');
            foreach ($report['results'] as $i => $group) {
                foreach ($group['lines'] as $side => $lines) {
                    foreach ($lines as $line) {
                        [$index, $number] = explode('-', $line['id']);
                        $table = $tables[$index];
                        $fields = [$i + 1, implode(' / ', array_map(fn ($flag) => TransactionMatcher::LABELS[$flag], $group['flags'])),
                            strtoupper($side), $table['name'], $table['sheet'], $number, $line['ref'], $line['date'], $line['party'],
                            $line['amount'], $line['error']];
                        foreach ($fields as $j => $text) {
                            if ($j !== 9 && preg_match('/^\s*[=+@-]/u', (string) $text)) {
                                $fields[$j] = "'".$text;
                            }
                        }
                        fputcsv($out, $fields, ';', '"', '');
                    }
                }
            }
            fclose($out);
        }, 'rekonsiliasi-'.$this->paper->index_code.'-'.$this->paper->tax_year.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function render(): View
    {
        $paper = $this->step === 'closed' ? null : $this->paper;
        $annual = $paper && $this->annual();
        $labels = $annual ? ['a' => 'Laporan keuangan', 'b' => 'SPT Tahunan'] : [
            'a' => $paper?->content['label_a'] ?? EqualizationPaper::LABEL_A,
            'b' => $paper?->content['label_b'] ?? EqualizationPaper::LABEL_B,
        ];
        $draft = $paper ? $this->draft : null;
        if ($this->batch && ! $draft) {
            $this->step = 'expired';
        }
        $report = null;
        $rows = [];
        $previewTotals = null;
        if ($this->step === 'results') {
            $report = $this->report;
            $search = mb_strtolower(trim($this->search));
            $rows = array_filter($report['results'], function ($row) use ($search) {
                if ($this->filter !== 'all' && ! in_array($this->filter, $row['flags'], true)) {
                    return false;
                }
                if ($search === '') {
                    return true;
                }
                foreach (array_merge(...array_values($row['lines'])) as $line) {
                    if (str_contains(mb_strtolower($line['ref'].' '.$line['party']), $search)) {
                        return true;
                    }
                }

                return false;
            });
        } elseif ($this->step === 'preview') {
            $report = $this->report;
            $rows = ReconciliationDraft::proposals($paper, $report);
            $previewTotals = ReconciliationDraft::previewTotals($rows);
        }
        $count = count($rows);
        $pages = max(1, (int) ceil($count / self::PAGE_SIZE));
        $this->pageNumber = min($this->pageNumber, $pages);
        $rows = array_slice($rows, ($this->pageNumber - 1) * self::PAGE_SIZE, self::PAGE_SIZE, true);

        return view('livewire.projects.components.reconciliation-panel',
            compact('paper', 'annual', 'labels', 'draft', 'report', 'rows', 'previewTotals', 'count', 'pages'));
    }
}
