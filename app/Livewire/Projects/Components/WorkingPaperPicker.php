<?php

namespace App\Livewire\Projects\Components;

use App\Models\Project;
use App\Models\WorkingPaper;
use App\Services\Projects\WorkingPaperSetup;
use App\Services\Projects\FinancialStatementsPaper;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;

trait WorkingPaperPicker
{
    #[Locked]
    public ?array $initialSheets = null;

    public array $selectedSheets = [];

    public ?string $newSheetYear = null;

    public string $newSheetFramework = FinancialStatementsPaper::FRAMEWORKS[0];

    private function projectSheets(Project $project): Collection
    {
        return WorkingPaper::inWorkspaceOrder($project->workingPapers()->get(['id', 'index_code', 'type', 'is_listed', 'tax_year']));
    }

    public function openSheetPicker(): void
    {
        $this->authorizeWrite($this->project);
        $this->dismiss();
        $records = $this->projectSheets($this->project);
        $this->initialSheets = $records->where('is_listed', true)->keys()->all();
        $this->selectedSheets = $this->initialSheets;
        if ($this->directSheet && ! $records->has($this->sheet)) {
            $this->selectedSheets[] = $this->sheet;
        }
        $this->newSheetYear = (string) ($records->get($this->sheet)?->tax_year ?? $records->first()?->tax_year ?? now()->year);
        $this->newSheetFramework = FinancialStatementsPaper::FRAMEWORKS[0];
        $this->dispatch('open-modal', id: 'sheet-picker-'.$this->getId());
    }

    public function closeSheetPicker(): void
    {
        $this->initialSheets = null;
        $this->selectedSheets = [];
        $this->resetValidation();
        $this->dispatch('close-modal', id: 'sheet-picker-'.$this->getId());
    }

    public function saveSheetSelection(): void
    {
        $this->authorizeWrite($this->project);
        abort_if($this->initialSheets === null, 403);
        $this->validate([
            'selectedSheets' => ['array', 'max:'.count(WorkingPaper::SHEETS)],
            'selectedSheets.*' => ['bail', 'string', 'distinct', Rule::in(array_keys(WorkingPaper::SHEETS))],
        ], ['selectedSheets.*.in' => 'Pilih jenis lembar yang tersedia.']);
        $added = array_diff($this->selectedSheets, $this->initialSheets);
        $removed = array_diff($this->initialSheets, $this->selectedSheets);

        DB::transaction(function () use ($added, $removed) {
            $project = Project::lockForUpdate()->findOrFail($this->project->id);
            $this->authorizeWrite($project);
            $records = $this->projectSheets($project);
            $new = array_diff($added, $records->keys()->all());
            if ($new) {
                $this->validate(['newSheetYear' => 'required|integer|between:1900,2199'],
                    ['newSheetYear.*' => 'Isi tahun pajak antara 1900 dan 2199.']);
            }
            if (in_array('L', $new, true)) {
                $this->validate(['newSheetFramework' => ['required', Rule::in(FinancialStatementsPaper::FRAMEWORKS)]],
                    ['newSheetFramework.*' => 'Pilih dasar penyusunan laporan keuangan.']);
            }

            // Apply only this user's changes. Another editor may have added a sheet since the picker opened.
            foreach ($records->only([...$added, ...$removed]) as $code => $record) {
                $record->is_listed = in_array($code, $added, true);
                $record->save();
            }
            WorkingPaperSetup::addSheets($project, $new, (int) $this->newSheetYear, $this->newSheetFramework, auth()->id());
        });

        $visible = $this->projectSheets($this->project)->where('is_listed', true)->keys();
        $next = $visible->intersect($added)->first() ?? ($visible->contains($this->sheet) ? $this->sheet : $visible->first());
        $this->activateSheet($next ?? 'A', false);
        $this->notice = 'Pilihan kertas kerja disimpan.';
        $this->dispatch('worksheet-selected', code: $next);
    }
}
