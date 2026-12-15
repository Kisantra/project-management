<?php

declare(strict_types=1);

namespace App\Livewire\Projects\Components;

use App\Jobs\ReviewIncomingDocuments;
use App\Services\AI\IncomingContext;
use App\Services\AI\IncomingReview;
use App\Services\Projects\SaveIncomingReview;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Throwable;

final class IncomingReviewPanel extends Component
{
    #[Locked]
    public int $paperId;

    #[Locked]
    public string $rowKey = '';

    #[Locked]
    public string $version = '';

    #[Locked]
    public string $step = 'closed';

    #[Locked]
    public string $hash = '';

    #[Locked]
    public array $selection = [];

    #[Locked]
    public array $manifest = [];

    #[Locked]
    public array $input = [];

    #[Locked]
    public ?string $requestId = null;

    #[Locked]
    public array $indices = [];

    public array $files = [];

    public array $points = [];

    public bool $consent = false;

    public bool $approved = false;

    public array $form = [];

    public array $messages = [];

    #[Computed]
    public function context(): ?IncomingContext
    {
        try {
            return new IncomingContext($this->paperId, auth()->user(), $this->rowKey);
        } catch (ValidationException) {
            $this->step = 'stale';

            return null;
        }
    }

    #[On('open-upload-review-{paperId}')]
    public function open(string $key): void
    {
        if ($key !== $this->rowKey || in_array($this->step, ['closed', 'saved', 'stale'], true)) {
            $this->rowKey = $key;
            $this->restart();
        }
        $this->dispatch('open-modal', id: 'incoming-'.$this->getId());
    }

    public function restart(): void
    {
        if ($this->requestId) {
            Cache::forget($this->cacheKey());
        }
        $this->resetExcept('paperId', 'rowKey');
        $this->resetValidation();
        unset($this->context,$this->review);
        if (! $this->context) {
            return;
        }
        $this->version = $this->context->version;
        $eligible = array_keys(array_filter($this->context->files, fn ($f) => $f['eligible']));
        $this->files = count($eligible) <= 5 ? $eligible : [];
        $this->points = array_slice(array_keys($this->context->points), 0, 25);
        $this->step = 'select';
    }

    private function cacheKey(): string
    {
        return ReviewIncomingDocuments::key(auth()->id(), $this->paperId, $this->requestId);
    }

    private function current(): bool
    {
        if (! $this->context || ! hash_equals($this->version, $this->context->version)) {
            $this->step = 'stale';

            return false;
        }

        return true;
    }

    public function preview(): void
    {
        abort_unless($this->step === 'select', 403);
        if (! $this->current()) {
            return;
        }
        $this->resetValidation();
        try {
            $packet = $this->context->packet($this->files, $this->points);
        } catch (ValidationException $error) {
            throw $error;
        } catch (Throwable) {
            $this->addError('files', 'Berkas tidak dapat dibaca. Periksa lampiran di D-1.');

            return;
        }
        $this->hash = $packet['fingerprint'];
        $this->selection = ['points' => $this->points, 'files' => $this->files];
        $this->input = $packet['case'];
        $this->manifest = $packet['manifest'];
        $this->consent = false;
        $this->step = 'preview';
    }

    public function analyze(): void
    {
        abort_unless(in_array($this->step, ['preview', 'failed'], true), 403);
        if (! $this->current()) {
            return;
        }
        $this->resetValidation();
        $this->validate(['consent' => 'accepted'], ['consent.accepted' => 'Konfirmasi izin berbagi data terlebih dahulu.']);
        $rate = 'wp-incoming:'.auth()->id();
        if (RateLimiter::tooManyAttempts($rate, 4)) {
            $this->addError('limit', 'Batas pemeriksaan tercapai. Coba lagi dalam satu menit.');

            return;
        }
        RateLimiter::hit($rate, 60);
        $this->requestId = (string) Str::uuid();
        $this->step = 'pending';
        Cache::put($this->cacheKey(), 'pending', now()->addMinutes(3));
        try {
            ReviewIncomingDocuments::dispatch(auth()->id(), $this->paperId, $this->rowKey, $this->selection['files'], $this->selection['points'], $this->hash, $this->requestId);
        } catch (Throwable) {
            Cache::forget($this->cacheKey());
            $this->step = 'failed';

            return;
        }
        $this->checkProgress();
    }

    public function checkProgress(): void
    {
        if ($this->step !== 'pending' || ! $this->current()) {
            return;
        }
        $value = Cache::get($this->cacheKey());
        if ($value === 'pending') {
            return;
        }
        if (! $value || in_array($value, ['failed', 'stale'], true)) {
            $this->step = $value === 'stale' ? 'stale' : 'failed';

            return;
        }
        if (! $review = $this->review) {
            return;
        }
        $this->form = [
            'note' => trim($review['summary']."\n".$review['missing']), 'receipt' => 'keep',
            'date' => max(array_column(array_intersect_key($this->context->files, $review['files']), 'uploaded')) ?? today()->toDateString(),
            'evidence' => [], 'links' => [], 'notes' => [],
        ];
        foreach ($review['files'] as $code => $file) {
            $this->form['links'][$code] = $file['points'];
            $labels = array_unique(array_column($file['citations'], 'label'));
            $this->form['notes'][$code] = implode(', ', $labels).' · '.$file['finding'];
        }
        $this->messages = IncomingReview::messages($review['follow_up'], (int) $this->input['tahun_pajak']);
        $this->step = 'review';
    }

    #[Computed]
    public function review(): ?array
    {
        $value = $this->requestId ? Cache::get($this->cacheKey()) : null;
        $data = $value ? Crypt::decrypt($value) : null;
        if (! $data || ! hash_equals($this->hash, $data['hash'])) {
            $this->step = 'stale';

            return null;
        }

        return $data['review'];
    }

    public function decide(): void
    {
        abort_unless($this->step === 'review', 403);
        if ($this->current() && $this->review) {
            $this->approved = false;
            $this->step = 'decide';
        }
    }

    public function back(): void
    {
        abort_unless($this->step === 'decide', 403);
        $this->approved = false;
        $this->resetValidation();
        $this->step = 'review';
    }

    public function save(): void
    {
        abort_unless($this->step === 'decide', 403);
        if (! $this->current() || ! $this->review) {
            return;
        }
        $this->resetValidation();
        $this->validate(['approved' => 'accepted'], ['approved.accepted' => 'Setujui hasil yang sudah diperiksa sebelum menyimpan.']);
        try {
            $this->indices = SaveIncomingReview::save($this->context, auth()->user(), $this->selection, $this->hash, $this->review, $this->form);
        } catch (ValidationException $e) {
            if (isset($e->errors()['files'])) {
                $this->step = 'stale';

                return;
            }
            throw $e;
        }
        Cache::forget($this->cacheKey());
        $this->requestId = null;
        unset($this->context, $this->review);
        $this->step = 'saved';
        $this->dispatch('incoming-reviewed', paperId: $this->paperId);
    }

    public function render(): View
    {
        $context = $review = null;
        if (! in_array($this->step, ['closed', 'stale'], true)) {
            $context = $this->context;
            if ($this->step !== 'saved' && $this->current() && in_array($this->step,['review', 'decide'],true)) {
                $review = $this->review;
            }
        }

        return view('livewire.projects.components.incoming-review-panel',compact('context','review'));
    }
}
