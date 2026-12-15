<?php

declare(strict_types=1);

namespace App\Livewire\Projects\Components;

use App\Jobs\ReviewRisk;
use App\Services\AI\RiskReviewContext;
use App\Services\Projects\RiskPaper;
use App\Services\Projects\RiskSimulation;
use App\Services\Projects\SaveRiskReview;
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

final class RiskReviewPanel extends Component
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

    public ?int $target = null;

    public string $chance = '';

    public string $strategy = '';

    public array $scenarios = [];

    public string $selected = '';

    #[Computed]
    public function context(): RiskReviewContext
    {
        return new RiskReviewContext($this->paperId, auth()->user());
    }

    #[Computed]
    public function source(): ?array
    {
        if (! $this->issueId || ! $this->context->points->has($this->issueId)) {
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
        return ReviewRisk::key(auth()->id(), $this->paperId, $this->requestId);
    }

    public function open(): void
    {
        if ($this->step === 'closed') {
            $this->choose($this->context->points->keys()->first());
        }
        $this->dispatch('open-modal', id: 'risk-review-'.$this->getId());
    }

    public function choose(?int $issueId): void
    {
        abort_unless($issueId === null || $this->context->points->has($issueId), 403);
        $this->clearReview();
        $this->step = 'choose';
        $this->issueId = $issueId;
        $this->fingerprint = $this->source['fingerprint'] ?? '';
        $this->codes = array_values(array_filter(array_keys($this->source['choices'] ?? []),
            fn (string $code) => str_starts_with($code, 'B-')));
    }

    private function clearReview(): void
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
        return $this->context->packet($this->source, $this->selection);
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
        $rate = 'wp-risk:'.auth()->id();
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
            ReviewRisk::dispatch(auth()->id(), $this->paperId, $this->issueId, $this->selection, $this->hash, $this->requestId);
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
        if (! ($result = $this->result($value))) {
            return;
        }
        $this->target = count($this->source['existing']) === 1 ? array_key_first($this->source['existing']) : null;
        $this->chance = $result['chance'] === 'unknown' ? ($this->source['existing'][$this->target]['survival_chance'] ?? '') : $result['chance'];
        $this->strategy = $result['strategy'];
        $this->step = 'ready';
    }

    private function result(?string $value = null): ?array
    {
        $value ??= Cache::get($this->key());
        if ($value && ! in_array($value, ['pending', 'stale', 'failed'], true)) {
            $response = Crypt::decrypt($value);
            if (hash_equals($this->hash, $response['hash'])) {
                return $response['result'];
            }
        }
        $this->step = 'stale';

        return null;
    }

    public function simulate(): void
    {
        abort_unless($this->step === 'ready', 403);
        if ($this->current() && $this->result()) {
            if (! $this->scenarios) {
                $this->scenarios = array_fill_keys(array_keys(RiskSimulation::SCENARIOS), ['source' => '', 'principal' => '', 'penalty' => '']);
            }
            $this->step = 'simulate';
        }
    }

    public function showAnalysis(): void
    {
        abort_unless($this->step === 'simulate', 403);
        $this->reviewed = false;
        $this->resetValidation();
        $this->step = 'ready';
    }

    public function updated(string $property): void
    {
        if ($this->step === 'simulate' && $property !== 'reviewed') {
            $this->reviewed = false;
            $this->resetValidation();
            if ($property === 'target') {
                $this->replace = false;
                if (($this->result()['chance'] ?? null) === 'unknown') {
                    $this->chance = $this->source['existing'][$this->target]['survival_chance'] ?? '';
                }
            }
        }
    }

    public function save(): void
    {
        abort_unless($this->step === 'simulate', 403);
        if (! $this->current() || ! ($result = $this->result())) {
            return;
        }
        $this->validate([
            'reviewed' => 'accepted',
            'chance' => 'nullable|in:'.implode(',', array_keys(RiskPaper::CHANCES)),
            'strategy' => 'required|in:'.implode(',', array_keys(RiskPaper::RECOMMENDATIONS)),
        ], [
            'reviewed.accepted' => 'Periksa penilaian dan nominal sebelum menyimpan.',
            'chance.in' => 'Pilih peluang bertahan yang tersedia.',
            'strategy.in' => 'Pilih rekomendasi yang tersedia.',
            'strategy.required' => 'Pilih rekomendasi.',
        ]);
        SaveRiskReview::save($this->paperId, auth()->user(), $this->issueId, $this->selection, $this->hash, $result,
            $this->only(['target', 'replace', 'selected', 'scenarios', 'strategy', 'chance']));
        $this->clearReview();
        $this->dispatch('close-modal', id: 'risk-review-'.$this->getId());
        $this->dispatch('risk-reviewed', paperId: $this->paperId);
    }

    public function render(): View
    {
        $ctx = $this->step === 'closed' ? null : $this->context;
        $source = $ctx ? $this->source : null;
        $input = $result = null;
        $simulation = [];
        if ($ctx && $this->fingerprint && $this->step !== 'stale' && $this->current() && $this->hash) {
            $input = $this->packet()['input'];
            if (in_array($this->step, ['ready', 'simulate'], true)) {
                $result = $this->result();
            }
            if ($this->step === 'simulate') {
                try {
                    $simulation = RiskSimulation::compare($source, $this->scenarios);
                } catch (ValidationException $e) {
                    $this->addError('simulation', $e->validator->errors()->first());
                }
            }
        }

        return view('livewire.projects.components.risk-review-panel', compact('ctx', 'source', 'input', 'result', 'simulation'));
    }
}
