<?php

declare(strict_types=1);

namespace App\Livewire\Projects\Components;

use App\Jobs\SuggestDataRequests;
use App\Services\AI\DataRequestContext;
use App\Services\Projects\DataRequestPlan;
use App\Services\Projects\SaveDataRequestPlan;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Throwable;

final class DataRequestAssistantPanel extends Component
{
    #[Locked]
    public int $paperId;

    #[Locked]
    public string $step = 'closed';

    #[Locked]
    public string $hash = '';

    #[Locked]
    public ?string $requestId = null;

    #[Locked]
    public array $final = [];

    #[Locked]
    public int $added = 0;

    public array $points = [];

    public array $edits = [];

    public array $selected = [];

    public bool $consent = false;

    public bool $approved = false;

    public array $messages = [];

    #[Computed]
    public function context(): DataRequestContext
    {
        return new DataRequestContext($this->paperId, auth()->user());
    }

    #[Computed]
    public function snapshot(): array
    {
        return $this->context->snapshot();
    }

    private function key(): string
    {
        return SuggestDataRequests::key(auth()->id(), $this->paperId, $this->requestId);
    }

    public function open(): void
    {
        if ($this->step === 'closed') {
            $this->restart();
        }
        $this->dispatch('open-modal', id: 'data-requests-'.$this->getId());
    }

    public function restart(): void
    {
        if ($this->requestId) {
            Cache::forget($this->key());
        }
        $this->resetExcept('paperId');
        $this->resetValidation();
        unset($this->snapshot,$this->result);
        $this->hash = $this->snapshot['hash'];
        $this->points = array_slice(array_keys($this->snapshot['input']['points']), 0, 25);
        $this->step = 'sources';
    }

    private function current(): bool
    {
        if (! hash_equals($this->hash, $this->snapshot['hash'])) {
            $this->step = 'stale';

            return false;
        }

        return true;
    }

    public function updatedPoints(): void
    {
        $this->consent = false;
        $this->resetValidation();
    }

    public function analyze(): void
    {
        abort_unless(in_array($this->step, ['sources', 'failed'], true), 403);
        if (! $this->current()) {
            return;
        }
        $this->resetValidation();
        DataRequestContext::packet($this->snapshot, $this->points);
        $this->validate(['consent' => 'accepted'], ['consent.accepted' => 'Konfirmasikan izin berbagi sumber terlebih dahulu.']);
        $rate = 'wp-suggest-requests:'.auth()->id();
        if (RateLimiter::tooManyAttempts($rate, 4)) {
            $this->addError('limit', 'Batas analisis tercapai. Coba lagi dalam satu menit.');

            return;
        }
        RateLimiter::hit($rate, 60);
        $this->step = 'pending';
        $this->requestId = (string) Str::uuid();
        Cache::put($this->key(), 'pending', now()->addMinutes(3));
        try {
            SuggestDataRequests::dispatch(auth()->id(), $this->paperId, $this->points, $this->hash, $this->requestId);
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
        if (! $value || in_array($value, ['failed', 'stale'], true)) {
            $this->step = $value === 'stale' ? 'stale' : 'failed';

            return;
        }
        if ($this->result === null) {
            return;
        }
        foreach (DataRequestPlan::classify($this->snapshot, $this->result) as $i => $item) {
            $this->edits[$i] = Arr::only($item, ['name', 'period', 'description', 'priority']) + ['required' => false];
        }
        $this->step = 'review';
    }

    #[Computed]
    public function result(): ?array
    {
        $encrypted = $this->requestId ? Cache::get($this->key()) : null;
        $response = $encrypted ? Crypt::decrypt($encrypted) : null;
        if (! $response || ! hash_equals($this->hash, $response['hash'])) {
            $this->step = 'stale';

            return null;
        }

        return $response['suggestions'];
    }

    public function preview(): void
    {
        abort_unless($this->step === 'review', 403);
        if (! $this->current() || $this->result === null) {
            return;
        }
        $this->resetValidation();
        $items = DataRequestPlan::classify($this->snapshot, $this->result);
        $this->final = DataRequestPlan::select($this->snapshot, $items, $this->selected, $this->edits);
        $this->messages = DataRequestPlan::messages($this->final, $this->snapshot['year']);
        $this->approved = false;
        $this->step = 'preview';
    }

    public function back(): void
    {
        abort_unless($this->step === 'preview', 403);
        $this->reset('approved', 'final', 'messages');
        $this->resetValidation();
        $this->step = 'review';
    }

    public function publish(): void
    {
        abort_unless($this->step === 'preview', 403);
        if (! $this->current() || $this->result === null) {
            return;
        }
        $this->validate(['approved' => 'accepted'], ['approved.accepted' => 'Periksa dan setujui daftar untuk portal klien.']);
        // Only the frozen preview can become a request. Draft messages are never published.
        $this->added = SaveDataRequestPlan::save($this->paperId, auth()->user(), $this->hash, $this->result, array_keys($this->final), $this->final);
        Cache::forget($this->key());
        $this->requestId = null;
        $this->resetValidation();
        $this->step = 'saved';
        $this->dispatch('data-requests-added', paperId: $this->paperId, count: $this->added);
    }

    public function render(): View
    {
        $snapshot = $this->step === 'closed' ? null : $this->snapshot;
        $items = [];
        if ($snapshot && $this->step !== 'saved' && $this->current() && in_array($this->step, ['review', 'preview'], true) && $this->result !== null) {
            $items = DataRequestPlan::classify($snapshot, $this->result);
        }
        $new = array_filter($this->final,fn ($item) => $item['mode'] === 'new');

        return view('livewire.projects.components.data-request-assistant-panel',compact('snapshot','items','new'));
    }
}
