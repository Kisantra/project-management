<?php

declare(strict_types=1);

namespace App\Livewire\Projects\Components;

use App\Jobs\ReviewCaseReadiness;
use App\Services\AI\WorkingPaperContext;
use App\Services\Projects\CaseReadiness;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Throwable;

final class CaseReadinessPanel extends Component
{
    #[Locked]
    public int $paperId;

    #[Locked]
    public string $step = 'closed';

    #[Locked]
    public string $hash = '';

    #[Locked]
    public ?string $requestId = null;

    public array $selected = [];

    public bool $confirmed = false;

    public string $filter = 'all';

    #[Computed]
    public function check(): CaseReadiness
    {
        return new CaseReadiness($this->paperId, auth()->user());
    }

    #[Computed]
    public function report(): array
    {
        return $this->check->report();
    }

    #[Computed]
    public function hasRequestPaper(): bool
    {
        $summary = $this->check->paper;
        $request = $summary->project->workingPapers()->where('index_code', 'D-1')
            ->where('tax_year', $summary->tax_year)->where('is_listed', true)->first();

        return $request && $request->editable();
    }

    private function key(): string
    {
        return ReviewCaseReadiness::key(auth()->id(), $this->paperId, $this->requestId);
    }

    private function current(): bool
    {
        if (! hash_equals($this->hash, $this->report['hash'])) {
            $this->step = 'stale';

            return false;
        }

        return true;
    }

    public function open(): void
    {
        if ($this->step === 'closed') {
            $this->refreshCheck();
        }
        $this->dispatch('open-modal', id: 'readiness-'.$this->getId());
    }

    public function refreshCheck(): void
    {
        if ($this->requestId) {
            Cache::forget($this->key());
        }
        $this->resetExcept('paperId');
        $this->resetValidation();
        $this->hash = $this->report['hash'];
        $this->selected = array_slice(array_keys($this->report['points']), 0, 25);
        $this->step = 'report';
    }

    public function preview(): void
    {
        abort_unless(in_array($this->step, ['report', 'done', 'failed', 'expired'], true), 403);
        if ($this->current()) {
            $this->resetValidation();
            $this->confirmed = false;
            $this->step = 'preview';
        }
    }

    public function updatedSelected(): void
    {
        $this->confirmed = false;
        $this->resetValidation();
    }

    public function back(): void
    {
        abort_unless($this->step === 'preview', 403);
        $this->resetValidation();
        $this->step = $this->requestId ? 'done' : 'report';
    }

    public function analyze(): void
    {
        abort_unless($this->step === 'preview', 403);
        if (! $this->current()) {
            return;
        }
        $this->resetValidation();
        $this->check->packet($this->report, $this->selected);
        $this->validate(['confirmed' => 'accepted'], ['confirmed.accepted' => 'Konfirmasikan sumber yang boleh dikirim.']);
        $rate = 'wp-readiness:'.auth()->id();
        if (RateLimiter::tooManyAttempts($rate, 4)) {
            $this->addError('limit', 'Batas permintaan tercapai. Coba lagi dalam satu menit.');

            return;
        }
        RateLimiter::hit($rate, 60);
        if ($this->requestId) {
            Cache::forget($this->key());
        }
        $this->requestId = (string) Str::uuid();
        Cache::put($this->key(), 'pending', now()->addMinutes(3));
        $this->step = 'pending';
        try {
            ReviewCaseReadiness::dispatch(auth()->id(), $this->paperId, $this->selected, $this->hash, $this->requestId);
        } catch (Throwable) {
            Cache::forget($this->key());
            $this->step = 'failed';
            $this->requestId = null;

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
        $this->filter = 'all';
        if (! $value || in_array($value, ['failed', 'stale'], true)) {
            $this->step = $value === 'stale' ? 'stale' : 'failed';
            $this->requestId = null;

            return;
        }
        $this->step = 'done';
    }

    private function suggestions(): array
    {
        if ($this->step !== 'done') {
            return [];
        }
        $value = Cache::get($this->key());
        if (! $value) {
            $this->step = 'expired';
            $this->filter = 'all';
            $this->requestId = null;

            return [];
        }
        $result = Crypt::decrypt($value);
        if (! hash_equals($this->hash, $result['hash'])) {
            $this->step = 'stale';

            return [];
        }

        return $result['findings'];
    }

    public function render(): View
    {
        $report = $this->step === 'closed' ? null : $this->report;
        $ai = $preview = $groups = $counts = $lines = [];
        if ($report && $this->current() && $this->step !== 'stale') {
            if ($this->step === 'preview') {
                $preview = WorkingPaperContext::redact(array_map(fn ($point) => $point['texts'], $report['points']), $this->check->paper->project->client->name);
            } else {
                $ai = $this->suggestions();
                $counts = ['all' => count($report['points']), 'priority' => 0, 'review' => 0, 'ai' => 0, 'clear' => 0];
                foreach ($this->filter === 'all' ? $report['general'] : [] as $issue) {
                    $lines[] = 'Kasus · '.$issue['title']."\n".$issue['action'];
                }
                foreach ($report['points'] as $key => $point) {
                    $advice = $ai[$key] ?? [];
                    $state = $point['priority'] ? 'priority' : ($point['findings'] || $advice ? 'review' : 'clear');
                    $counts[$state]++;
                    $counts['ai'] += (int) (bool) $advice;
                    if ($this->filter !== 'all' && $this->filter !== $state && ! ($this->filter === 'ai' && $advice)) {
                        continue;
                    }
                    $groups[$key] = $point + compact('state', 'advice');
                    $items = [];
                    foreach ($this->filter === 'ai' ? [] : $point['findings'] as $issue) {
                        $items[] = '• '.($report['scope'][$issue['sheet']]['index_code'] ?? $issue['sheet']).' · '.$issue['title'].'. '.$issue['action'];
                    }
                    foreach ($advice as $issue) {
                        $items[] = '• Saran AI · '.$issue['action'].' ('.implode(', ', array_unique(array_column($issue['citations'], 'source'))).')';
                    }
                    if ($items) {
                        $lines[] = 'Poin '.$point['number'].' · '.$point['title']."\n".implode("\n", $items);
                    }
                }
                uasort($groups, static fn ($a, $b) => $b['priority'] <=> $a['priority'] ?: ($a['state'] === 'clear') <=> ($b['state'] === 'clear'));
            }
        }

        return view('livewire.projects.components.case-readiness-panel',compact('report','ai','preview','groups','counts','lines'));
    }
}
