<?php

declare(strict_types=1);

namespace App\Livewire\Projects\Components;

use App\Jobs\ComposeResponseDraft;
use App\Services\AI\ResponseDraftAssistant;
use App\Services\AI\ResponseDraftContext;
use App\Services\Projects\SaveResponseDraft;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Throwable;

final class ResponseDraftPanel extends Component
{
    #[Locked]
    public int $paperId;

    #[Locked]
    public ?int $issueId = null;

    #[Locked]
    public string $step = 'closed';

    #[Locked]
    public string $fingerprint = '';

    #[Locked]
    public string $hash = '';

    #[Locked]
    public ?string $requestId = null;

    #[Locked]
    public array $selection = [];

    public array $codes = [];

    public array $amounts = [];

    public bool $confirmed = false;

    public bool $reviewed = false;

    public bool $replace = false;

    public bool $includeNotes = false;

    public string $argument = '';

    public string $notes = '';

    #[Computed]
    public function context(): ResponseDraftContext
    {
        return new ResponseDraftContext($this->paperId, auth()->user());
    }

    #[Computed]
    public function source(): ?array
    {
        if (! $this->issueId || ! $this->context->rows->has($this->issueId)) {
            return null;
        }
        try {
            return $this->context->sources($this->issueId);
        } catch (ValidationException $e) {
            $this->addError('source', $e->validator->errors()->first());

            return null;
        }
    }

    private function key(): string
    {
        return ComposeResponseDraft::key(auth()->id(), $this->paperId, $this->requestId);
    }

    public function open(): void
    {
        if ($this->step === 'closed') {
            $this->choose($this->context->rows->keys()->first());
        }
        $this->dispatch('open-modal', id: 'compose-'.$this->getId());
    }

    public function choose(?int $issueId): void
    {
        abort_unless($issueId === null || $this->context->rows->has($issueId), 403);
        $this->clearDraft();
        $this->step = 'choose';
        $this->issueId = $issueId;
        $this->fingerprint = $this->source['fingerprint'] ?? '';
    }

    private function clearDraft(): void
    {
        if ($this->requestId) {
            Cache::forget($this->key());
        }
        $this->resetExcept('paperId');
        $this->resetValidation();
        unset($this->source);
    }

    private function current(): bool
    {
        if (! $this->source || ! hash_equals($this->fingerprint, $this->source['fingerprint'])) {
            $this->step = 'stale';

            return false;
        }

        return true;
    }

    public function updatedCodes(): void
    {
        $this->amounts = array_filter($this->amounts, fn ($code) => in_array($code, $this->codes, true), ARRAY_FILTER_USE_KEY);
        $this->resetValidation();
    }

    private function packet(): array
    {
        return ResponseDraftContext::packet($this->source, $this->selection['codes'], $this->selection['amounts'], (int) $this->context->paper->tax_year);
    }

    public function preview(): void
    {
        abort_unless($this->step === 'choose', 403);
        if (! $this->current()) {
            return;
        }
        $this->resetValidation();
        $this->selection = ['codes' => $this->codes, 'amounts' => array_filter($this->amounts, fn ($v) => $v !== null && $v !== '')];
        $this->hash = $this->packet()['hash'];
        $this->step = 'preview';
    }

    public function back(): void
    {
        if (! $this->current()) {
            return;
        }
        $codes = $this->selection['codes'] ?? [];
        $amounts = $this->selection['amounts'] ?? [];
        $this->choose($this->issueId);
        $this->codes = $codes;
        $this->amounts = $amounts;
    }

    public function generate(): void
    {
        abort_unless(in_array($this->step, ['preview', 'failed'], true), 403);
        if (! $this->current()) {
            return;
        }
        $this->validate(['confirmed' => 'accepted'], ['confirmed.accepted' => 'Konfirmasikan pilihan sumber terlebih dahulu.']);
        $rate = 'wp-compose:'.auth()->id();
        if (RateLimiter::tooManyAttempts($rate, 4)) {
            $this->addError('limit', 'Batas permintaan tercapai. Coba lagi dalam satu menit.');

            return;
        }
        RateLimiter::hit($rate, 60);
        $this->resetValidation();
        $this->requestId = (string) Str::uuid();
        $this->step = 'pending';
        Cache::put($this->key(), 'pending', now()->addMinutes(3));
        try {
            ComposeResponseDraft::dispatch(auth()->id(), $this->paperId, $this->issueId, $this->selection, $this->hash, $this->requestId);
        } catch (Throwable) {
            Cache::forget($this->key());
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
        $value = Cache::get($this->key());
        if ($value === 'pending') {
            return;
        }
        if (! $value || $value === 'failed' || $value === 'stale') {
            $this->step = $value === 'stale' ? 'stale' : 'failed';

            return;
        }
        $response = Crypt::decrypt($value);
        if (! hash_equals($this->hash, $response['hash'])) {
            $this->step = 'stale';

            return;
        }
        $this->argument = $response['result']['draft']['text'];
        $this->notes = ResponseDraftAssistant::notes($response['result']);
        $this->step = 'ready';
    }

    public function save(): void
    {
        abort_unless($this->step === 'ready', 403);
        if (! $this->current() || ! Cache::has($this->key())) {
            $this->step = 'stale';

            return;
        }
        $this->validate(['reviewed' => 'accepted', 'argument' => 'required|string|max:15000'], [
            'reviewed.accepted' => 'Periksa draf dan konfirmasikan sebelum menyimpan.',
            'argument.required' => 'Lengkapi argumentasi untuk DJP.',
            'argument.max' => 'Batasi argumentasi hingga 15.000 karakter.',
        ]);
        SaveResponseDraft::save($this->paperId, auth()->user(), $this->issueId, $this->selection, $this->hash,
            $this->argument, $this->includeNotes ? $this->notes : null, $this->replace);
        $this->clearDraft();
        $this->dispatch('close-modal', id: 'compose-'.$this->getId());
        $this->dispatch('response-draft-saved', paperId: $this->paperId);
    }

    public function render(): View
    {
        $ctx = $this->step === 'closed' ? null : $this->context;
        $source = $ctx ? $this->source : null;
        $input = $result = null;
        if ($ctx && $this->fingerprint && $this->current() && $this->step !== 'stale' && $this->hash) {
            $input = $this->packet()['input'];
            if ($this->step === 'ready') {
                $cached = Cache::get($this->key());
                if ($cached) {
                    $result = Crypt::decrypt($cached)['result'];
                } else {
                    $this->step = 'stale';
                }
            }
        }

        return view('livewire.projects.components.response-draft-panel', compact('ctx', 'source', 'input', 'result'));
    }
}
