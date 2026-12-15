<?php

declare(strict_types=1);

namespace App\Livewire\Projects\Components;

use App\Jobs\ReviewEvidence;
use App\Services\AI\EvidenceContext;
use App\Services\AI\EvidenceReview;
use App\Services\Projects\SaveEvidenceReview;
use Brick\Math\BigDecimal;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Throwable;

final class EvidenceReviewPanel extends Component
{
    #[Locked]
    public int $paperId;

    #[Locked]
    public ?int $initialIssue = null;

    #[Locked]
    public string $step = 'closed';

    #[Locked]
    public ?int $issueId = null;

    #[Locked]
    public array $manifest = [];

    #[Locked]
    public ?string $fingerprint = null;

    #[Locked]
    public ?string $requestId = null;

    public array $files = [];

    public array $selected = [];

    public array $notes = [];

    public array $include = [];

    public bool $reviewed = false;

    #[Computed]
    public function context(): EvidenceContext
    {
        return new EvidenceContext($this->paperId, auth()->user());
    }

    public function open(): void
    {
        if ($this->step === 'closed') {
            $this->step = 'choose';
            $this->issueId = $this->context->points->has($this->initialIssue)
                ? $this->initialIssue : $this->context->points->keys()->first();
        } elseif ($this->step === 'pending') {
            $this->checkProgress();
        }
        $this->dispatch('open-modal', id: 'evidence-ai-'.$this->getId());
    }

    public function chooseIssue(int $id): void
    {
        abort_unless($this->step === 'choose' && $this->context->points->has($id), 422);
        $this->resetValidation();
        $this->issueId = $id;
        $this->files = [];
    }

    public function prepare(): void
    {
        abort_unless($this->step === 'choose' && $this->issueId, 422);
        $this->resetValidation();
        $this->validate(['files' => 'required|array|max:5', 'files.*' => 'integer|distinct|min:1'], [
            'files.required' => 'Pilih setidaknya satu berkas.', 'files.max' => 'Pilih maksimal lima berkas.',
        ]);
        $this->limit('prepare', 15);
        $packet = $this->context->packet($this->issueId, array_map('intval', $this->files));
        $this->manifest = $packet['manifest'];
        $this->fingerprint = $packet['fingerprint'];
        $this->step = 'ready';
    }

    public function changeFiles(): void
    {
        if ($this->requestId) {
            Cache::forget($this->key());
        }
        $this->resetExcept('paperId', 'initialIssue', 'issueId', 'files');
        $this->step = 'choose';
        $this->resetValidation();
        if (! $this->context->points->has($this->issueId)) {
            $this->issueId = $this->context->points->keys()->first();
            $this->files = [];
        }
        $this->files = array_values(array_intersect($this->files, $this->context->files->keys()->all()));
    }

    public function analyze(): void
    {
        abort_unless($this->step === 'ready' && $this->fingerprint, 403);
        $this->resetValidation();
        if (! $this->current()) {
            $this->step = 'stale';

            return;
        }
        $this->limit('analyze', 4);
        $this->requestId = (string) Str::uuid();
        $this->step = 'pending';
        try {
            Cache::put($this->key(), 'pending', now()->addMinutes(3));
            ReviewEvidence::dispatch(auth()->id(), $this->paperId, $this->issueId,
                array_column($this->manifest, 'id'), $this->fingerprint, $this->requestId);
        } catch (Throwable) {
            $this->step = 'failed';

            return;
        }
        $this->checkProgress();
    }

    public function checkProgress(): void
    {
        if ($this->step !== 'pending') {
            return;
        }
        $status = Cache::get($this->key());
        $this->step = match ($status) {
            'pending', 'failed', 'stale' => $status,
            null => 'expired',
            default => $this->current() ? 'review' : 'stale',
        };
    }

    public function updatedSelected(): void
    {
        $this->resetValidation();
    }

    public function draftNotes(): void
    {
        abort_unless($this->step === 'review', 403);
        $this->resetValidation();
        $result = $this->result();
        if (! $result) {
            $this->step = 'expired';

            return;
        }
        $totals = $this->totals($result);
        if ($totals['remaining'] !== null && BigDecimal::of($totals['remaining'])->isNegative()) {
            $this->addError('selected', 'Jumlah pilihan melebihi nilai DJP. Periksa transaksi yang dihitung.');

            return;
        }
        $this->notes = EvidenceReview::notes($result, $this->point()['number'], $this->selected);
        $this->include = array_keys($this->notes);
        $this->reviewed = false;
        $this->step = 'notes';
    }

    public function back(): void
    {
        abort_unless($this->step === 'notes', 403);
        $this->resetValidation();
        $this->step = 'review';
        $this->reviewed = false;
    }

    public function save(): void
    {
        abort_unless($this->step === 'notes', 403);
        $this->resetValidation();
        if (! $this->result()) {
            $this->step = 'expired';

            return;
        }
        $this->validate([
            'reviewed' => 'accepted', 'include' => 'required|array|min:1|max:5',
            'include.*' => ['required', 'string', 'distinct', Rule::in(array_keys($this->manifest))],
        ], ['reviewed.accepted' => 'Konfirmasi bahwa Anda sudah memeriksa sumber dan catatan.', 'include.required' => 'Pilih bukti yang akan diperbarui.']);
        $notes = [];
        foreach ($this->include as $code) {
            $value = $this->notes[$code] ?? null;
            if (! is_string($value) || blank($value)) {
                $this->addError('notes', "Lengkapi catatan $code.");

                return;
            }
            $notes[$code] = $value;
        }
        SaveEvidenceReview::save($this->paperId, auth()->user(), $this->issueId, array_column($this->manifest, 'id'), $this->fingerprint, $notes);
        Cache::forget($this->key());
        $this->resetExcept('paperId', 'initialIssue');
        $this->dispatch('close-modal', id: 'evidence-ai-'.$this->getId());
        $this->dispatch('evidence-reviewed', paperId: $this->paperId);
    }

    private function key(): string
    {
        return ReviewEvidence::key(auth()->id(), $this->requestId);
    }

    private function limit(string $action, int $max): void
    {
        $key = 'wp-evidence:'.$action.':'.auth()->id();
        if (RateLimiter::tooManyAttempts($key, $max)) {
            throw ValidationException::withMessages(['files' => 'Batas percobaan tercapai. Coba lagi dalam satu menit.']);
        }
        RateLimiter::hit($key, 60);
    }

    private function point(): ?array
    {
        return $this->context->points->get($this->issueId);
    }

    private function current(): bool
    {
        if (! $this->point()) {
            return false;
        }
        try {
            $packet = $this->context->packet($this->issueId, array_column($this->manifest, 'id'), false);

            return hash_equals($this->fingerprint, $packet['fingerprint']);
        } catch (ValidationException) {
            return false;
        }
    }

    private function result(): ?array
    {
        $value = Cache::get($this->key());

        return ! $value || in_array($value, ['failed', 'pending', 'stale'], true) ? null : Crypt::decrypt($value);
    }

    private function totals(array $result): array
    {
        Validator::make(['selected' => $this->selected], [
            'selected' => 'array|max:16', 'selected.*' => 'integer|distinct|min:0|max:15',
        ])->validate();

        return EvidenceReview::totals($result['findings'], $this->selected, $this->point()['disputed_amount']);
    }

    public function render(): View
    {
        $context = $this->step === 'closed' ? null : $this->context;
        $point = $context ? $this->point() : null;
        $totals = $result = null;
        if (in_array($this->step, ['review', 'notes'], true)) {
            if (! $point || ! $this->current()) {
                $this->step = 'stale';
            } elseif (! ($result = $this->result())) {
                $this->step = 'expired';
            } else {
                try {
                    $totals = $this->totals($result);
                } catch (ValidationException $e) {
                    $this->addError('selected', $e->validator->errors()->first());
                }
            }
        }

        return view('livewire.projects.components.evidence-review-panel', compact('context', 'point', 'result', 'totals'));
    }
}
