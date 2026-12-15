<?php

declare(strict_types=1);

namespace App\Livewire\Projects\Components;

use App\Jobs\ExtractSp2dk;
use App\Models\Project;
use App\Models\Sp2dkImport;
use App\Services\AI\Sp2dkExtractor;
use App\Services\Projects\Sp2dkIntake;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class Sp2dkIntakePanel extends Component
{
    use WithFileUploads;

    #[Locked]
    public int $projectId;

    #[Locked]
    public ?string $draftId = null;

    #[Locked]
    public string $stage = 'upload';

    #[Locked]
    public int $pages = 0;

    #[Locked]
    public int $step = 0;

    public $pdf = null;

    public array $form = [];

    public bool $response = true;

    public bool $risk = true;

    public bool $requests = false;

    public bool $reviewed = false;

    #[Computed]
    public function project(): Project
    {
        $project = Project::findOrFail($this->projectId);
        abort_unless(Sp2dkImport::allowed($project, auth()->user()), 403);

        return $project;
    }

    public function open(): void
    {
        $this->project;
        if ($this->draftId) {
            $this->checkProgress();
        }
        $this->dispatch('open-modal', id: 'sp2dk-'.$this->getId());
    }

    public function sample(): BinaryFileResponse
    {
        abort_unless(app()->isLocal() && $this->project, 404);

        return response()->download(base_path('docs/kertas-kerja/contoh-sp2dk.pdf'));
    }

    public function updatedPdf(): void
    {
        $this->resetValidation();
        $upload = $this->pdf;
        abort_unless($upload instanceof TemporaryUploadedFile && ! $this->draftId, 403);
        try {
            $this->validate(['pdf' => 'required|file|mimes:pdf|max:10240'], [
                'pdf.mimes' => 'Pilih dokumen berformat PDF.', 'pdf.max' => 'Ukuran maksimum PDF adalah 10 MB.',
            ]);
            $this->limit('upload', 12);
            $draft = app(Sp2dkIntake::class)->stage($this->project, auth()->user(), $upload->get());
            $this->draftId = $draft->id;
            $this->pages = $draft->pages;
            $this->stage = 'ready';
        } finally {
            $upload->delete();
            $this->pdf = null;
        }
    }

    public function analyze(): void
    {
        $this->resetValidation();
        $this->limit('analysis', 4);
        $claimed = $this->draftQuery()->where('expires_at', '>', now())->whereIn('status', ['ready', 'failed'])
            ->update(['status' => 'queued']);
        if ($claimed) {
            try {
                ExtractSp2dk::dispatch($this->draftId);
            } catch (Throwable) {
                $this->draftQuery()->where('status', 'queued')->update(['status' => 'failed']);
            }
        }
        $this->checkProgress();
    }

    public function checkProgress(): void
    {
        $draft = $this->draftQuery()->where('expires_at', '>', now())->first();
        if (! $draft) {
            $this->resetExcept('projectId');
            $this->addError('pdf', 'Draf sudah tidak tersedia. Unggah ulang untuk memulai.');

            return;
        }
        if (in_array($draft->status, ['queued', 'pending']) && $draft->updated_at->lt(now()->subMinutes(3))) {
            $this->draftQuery()->where('status', $draft->status)->where('updated_at', $draft->updated_at)->update(['status' => 'failed']);
            $draft->refresh();
        }
        if ($draft->status === 'review' && $this->stage !== 'review') {
            $this->form = $draft->result;
            $this->dispatch('sp2dk-page', page: 1);
        }
        $this->stage = $draft->status;
    }

    public function discard(): void
    {
        $this->draftQuery()->first()?->discard();
        $this->resetExcept('projectId');
        $this->resetValidation();
    }

    public function goToStep(int $step): void
    {
        $this->project;
        abort_unless($this->stage === 'review' && $step >= 0 && $step <= count($this->form['points']) + 1, 422);
        $this->step = $step;
        $this->reviewed = false;
        $page = $this->form['points'][$step - 1]['page'] ?? 1;
        $this->dispatch('sp2dk-page', page: min($this->pages, max(1, (int) $page)));
    }

    public function addPoint(): void
    {
        abort_unless($this->stage === 'review' && count($this->form['points']) < Sp2dkExtractor::POINT_LIMIT, 422);
        $this->form['points'][] = [
            'page' => 1, 'detail_page' => null, 'quote' => '', 'title' => '', 'question' => '', 'tax' => null,
            'period' => null, 'type' => null, 'amount' => null, 'facts' => '', 'hypothesis' => '', 'procedure' => '',
            'risk' => '', 'documents' => [], 'rows' => [],
        ];
        $this->goToStep(count($this->form['points']));
    }

    public function removePoint(): void
    {
        $index = $this->step - 1;
        abort_unless(isset($this->form['points'][$index]) && count($this->form['points']) > 1, 422);
        array_splice($this->form['points'], $index, 1);
        $this->resetValidation();
        $this->goToStep(min($this->step, count($this->form['points'])));
    }

    public function editList(string $field, ?int $index = null): void
    {
        abort_unless(in_array($field, ['documents', 'rows']) && isset($this->form['points'][$this->step - 1]), 422);
        $list = &$this->form['points'][$this->step - 1][$field];
        if ($index !== null) {
            array_splice($list, $index, 1);
        } elseif (count($list) < ($field === 'rows' ? 100 : 25)) {
            $list[] = $field === 'rows' ? ['label' => '', 'value' => ''] : '';
        }
    }

    public function confirm(Sp2dkIntake $intake): void
    {
        abort_unless($this->stage === 'review' && $this->step === count($this->form['points']) + 1, 403);
        $this->resetValidation();
        $this->validate(['reviewed' => 'accepted'], ['reviewed.accepted' => 'Periksa surat dan konfirmasi hasil terlebih dahulu.']);
        try {
            $evidenceId = $intake->save($this->projectId, auth()->user(), $this->draftId, $this->form, $this->response, $this->risk, $this->requests);
        } catch (ValidationException $e) {
            $field = array_key_first($e->errors());
            if (str_starts_with($field, 'form.')) {
                $this->goToStep(preg_match('/^form\.points\.(\d+)\./', $field, $match) ? (int) $match[1] + 1 : 0);
            }
            throw $e;
        } catch (\RuntimeException $e) {
            if ($e instanceof HttpExceptionInterface) {
                throw $e;
            }
            $this->addError('pdf', 'Impor gagal. Periksa berkas dan coba kembali. Tidak ada lembar yang diubah.');

            return;
        }
        $this->resetExcept('projectId');
        $this->dispatch('close-modal', id: 'sp2dk-'.$this->getId());
        $this->dispatch('sp2dk-imported', evidenceId: $evidenceId);
    }

    private function draftQuery(): Builder
    {
        return Sp2dkImport::whereKey($this->draftId)->where('project_id', $this->project->id)->where('user_id', auth()->id());
    }

    private function limit(string $action, int $maximum): void
    {
        $key = 'sp2dk:'.$action.':'.auth()->id();
        if (RateLimiter::tooManyAttempts($key, $maximum)) {
            throw ValidationException::withMessages(['pdf' => 'Batas percobaan tercapai. Tunggu sebentar dan coba lagi.']);
        }
        RateLimiter::hit($key, 60);
    }

    public function render(): View
    {
        return view('livewire.projects.components.sp2dk-intake-panel', ['clientName' => $this->project->client->name]);
    }
}
