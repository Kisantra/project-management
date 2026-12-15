<?php

declare(strict_types=1);

namespace App\Livewire\Projects\Components;

use App\Jobs\AnalyzeWorkingPaper;
use App\Models\WorkingPaper;
use App\Services\AI\WorkingPaperContext;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Throwable;

final class WorkingPaperAssistantPanel extends Component
{
    #[Locked]
    public int $paperId;

    #[Locked]
    public ?int $pointId = null;

    #[Locked]
    public ?string $previewHash = null;

    #[Locked]
    public bool $opened = false;

    #[Locked]
    public ?string $requestId = null;

    #[Locked]
    public ?string $error = null;

    #[Computed]
    public function paper(): WorkingPaper
    {
        $paper = WorkingPaper::findOrFail($this->paperId);
        abort_unless(WorkingPaperContext::enabled() && WorkingPaperContext::allowed($paper, auth()->user()), 403);

        return $paper;
    }

    #[Computed]
    public function context(): array
    {
        return WorkingPaperContext::build($this->paper, $this->pointId);
    }

    public function open(): void
    {
        if ($this->previewHash !== $this->context['hash']) {
            $this->reset('requestId', 'error');
        }
        $this->opened = true;
        $this->previewHash = $this->context['hash'];
        $this->pointId = $this->context['issueId'];
        $this->dispatch('open-modal', id: 'wp-ai-'.$this->getId());
    }

    public function selectResponse(int $id): void
    {
        abort_unless($this->paper->index_code === 'T-1' && isset($this->context['options'][$id]), 404);
        $this->pointId = $id;
        unset($this->context);
        $this->open();
    }

    public function close(): void
    {
        $this->opened = false;
    }

    public function analyze(): void
    {
        $context = $this->context;
        if (! $this->opened || $context['problem'] || $this->previewHash !== $context['hash'] || $this->result() === 'pending') {
            return;
        }
        $this->error = null;
        $userId = auth()->id();
        $limit = 'wp-ai:limit:'.$userId;
        if (RateLimiter::tooManyAttempts($limit, 6)) {
            $this->error = 'Batas enam permintaan per menit tercapai. Coba lagi sebentar.';

            return;
        }
        RateLimiter::hit($limit, 60);
        $this->requestId = (string) Str::uuid();
        $key = AnalyzeWorkingPaper::key($userId, $this->requestId);
        try {
            Cache::put($key, 'pending', now()->addMinutes(2));
            AnalyzeWorkingPaper::dispatch($userId, $this->paperId, $this->pointId, $context['hash'], $this->requestId);
        } catch (Throwable) {
            $this->requestId = null;
            $this->error = 'Permintaan belum bisa diproses. Silakan coba lagi.';
        }
    }

    private function result(): array|string|null
    {
        if (! $this->requestId) {
            return null;
        }
        $value = Cache::get(AnalyzeWorkingPaper::key(auth()->id(), $this->requestId));
        if (in_array($value, ['pending', 'failed'], true)) {
            return $value;
        }
        if (! $value) {
            return 'expired';
        }

        return Crypt::decrypt($value);
    }

    public function render(): View
    {
        $context = $this->opened ? $this->context : null;
        $stale = $context && $context['hash'] !== $this->previewHash;
        $result = $stale || ! $context ? null : $this->result();

        return view('livewire.projects.components.working-paper-assistant-panel', [
            'context' => $context, 'stale' => $stale, 'result' => $result,
            'action' => $context ? WorkingPaperContext::ACTIONS[$context['input']['lembar']] : null,
        ]);
    }
}
