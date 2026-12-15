<?php

namespace App\Livewire\Projects\Components;

use App\Models\WorkingPaper;
use App\Services\Projects\RiskPaper;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Get;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

trait RiskPaperForms
{
    #[Locked]
    public ?int $riskItemId = null;

    public function prepareRisk(): void
    {
        abort_unless($this->sheet === 'X', 403);
        $this->authorizeWrite($this->project);
        abort_if($this->paperQuery()->exists(), 409);
        $this->dismiss();
        $this->editor = 'x_year';
        $year = $this->project->workingPapers()->whereIn('index_code', ['A-1', 'R-1'])->orderBy('index_code')->value('tax_year');
        $this->paperEditor->fill(['tax_year' => $year ?? now()->year]);
        $this->dispatch('open-modal', id: 'working-paper-'.$this->getId());
    }

    public function editRisk(?int $id = null): void
    {
        abort_unless($this->sheet === 'X', 403);
        $paper = $this->editablePaper();
        $record = $id === null ? null : $paper->riskItems()->findOrFail($id);
        $this->dismiss();
        $this->version = $paper->lock_version;
        $this->riskItemId = $id;
        $this->editor = 'x_item';
        $this->paperEditor->fill($record?->attributesToArray() ?? []);
        $this->dispatch('open-modal', id: 'working-paper-'.$this->getId());
    }

    private function riskFields(): array
    {
        return [
            Select::make('case_issue_id')->label('Poin terkait di A-1')->native(false)->searchable()->live()
                ->placeholder('Risiko mandiri (tanpa poin A-1)')->searchPrompt('Cari poin berdasarkan nomor atau judul')
                ->noSearchResultsMessage('Poin tidak ditemukan.')->rule('integer')
                ->options(fn () => RiskPaper::points($this->paperQuery()->firstOrFail())
                    ->map(fn ($point) => 'Poin '.$point['number'].' · '.$point['title'])->all()),
            TextInput::make('title')->label('Judul risiko mandiri')->required()->rule('string')->maxLength(255)
                ->placeholder('Misalnya, biaya sewa kepada pihak berelasi')->visible(fn (Get $get) => blank($get('case_issue_id'))),
            Grid::make(2)->schema([
                $this->comparisonAmount('potential_principal', 'Potensi pokok pajak', 'Misalnya, 30.000.000')->notRegex('/^-/'),
                $this->comparisonAmount('potential_penalty', 'Potensi sanksi', 'Misalnya, 7.200.000')->notRegex('/^-/')
                    ->helperText('Isi 0 jika tidak ada potensi sanksi.'),
            ]),
            Grid::make(2)->schema([
                Select::make('survival_chance')->label('Peluang bertahan')->native(false)->options(RiskPaper::CHANCES)
                    ->in(array_keys(RiskPaper::CHANCES))->placeholder('Pilih tingkat peluang'),
                Select::make('recommendation')->label('Rekomendasi')->native(false)->options(RiskPaper::RECOMMENDATIONS)
                    ->in(array_keys(RiskPaper::RECOMMENDATIONS))->placeholder('Pilih tindak lanjut'),
            ]),
        ];
    }

    public function setRiskChance(int $id, string $chance): void
    {
        abort_unless($this->sheet === 'X', 403);
        if (! isset(RiskPaper::CHANCES[$chance])) {
            throw ValidationException::withMessages(['paper' => 'Pilih peluang bertahan yang tersedia.']);
        }
        $this->mutate(function (WorkingPaper $paper) use ($id, $chance) {
            $row = $paper->riskItems()->findOrFail($id);
            if ($row->survival_chance === $chance) {
                return false;
            }
            $row->update(['survival_chance' => $chance]);
        }, 'Peluang bertahan diperbarui.');
    }

    private function detachRiskReview(WorkingPaper $paper, int $id): void
    {
        $content = $paper->content;
        if (isset($content['risk_reviews'][$id])) {
            unset($content['risk_reviews'][$id]);
            $paper->content = $content;
        }
    }

    public function confirmRiskRemoval(): void
    {
        abort_unless($this->sheet === 'X' && $this->editor === 'x_item' && $this->riskItemId !== null, 403);
        $this->editablePaper();
        $this->editor = 'x_remove';
        $this->resetValidation();
    }

    public function saveRisk(): void
    {
        abort_unless($this->sheet === 'X' && in_array($this->editor, ['x_year', 'x_item', 'x_remove'], true), 403);
        if ($this->editor === 'x_remove') {
            $this->mutate(function (WorkingPaper $paper) {
                $paper->riskItems()->findOrFail($this->riskItemId)->delete();
                $this->detachRiskReview($paper, $this->riskItemId);
                RiskPaper::touchSummary($paper);
            }, 'Risiko dihapus dari X-1.');

            return;
        }
        $values = $this->paperEditor->getState();
        if ($this->editor === 'x_year') {
            $this->createSheet((int) $values['tax_year']);

            return;
        }
        $this->mutate(function (WorkingPaper $paper) use ($values) {
            $row = $this->riskItemId === null ? $paper->riskItems()->make() : $paper->riskItems()->findOrFail($this->riskItemId);
            $issueId = $values['case_issue_id'] ?? null;
            if ($issueId !== null) {
                $point = RiskPaper::points($paper)->get($issueId);
                if (! $point) {
                    throw ValidationException::withMessages(['form.case_issue_id' => 'Pilih poin A-1 pada proyek dan tahun pajak ini.']);
                }
                $title = $point['title'];
            } else {
                $title = trim($values['title']);
            }
            $row->fill(Arr::only($values, ['potential_principal', 'potential_penalty', 'recommendation', 'survival_chance'])
                + ['case_issue_id' => $issueId, 'title' => $title]);
            if ($row->exists && $row->isDirty('case_issue_id')) {
                $this->detachRiskReview($paper, $row->id);
            }
            $changesExposure = ! $row->exists || $row->isDirty(['potential_principal', 'potential_penalty']);
            $row->save();
            if ($changesExposure) {
                RiskPaper::touchSummary($paper);
            }
        }, 'Risiko disimpan.');
    }
}
