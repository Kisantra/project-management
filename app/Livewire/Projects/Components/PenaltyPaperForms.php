<?php

namespace App\Livewire\Projects\Components;

use App\Models\WorkingPaper;
use App\Services\Projects\CoretaxPaper;
use App\Services\Projects\PenaltyPaper;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

trait PenaltyPaperForms
{
    #[Locked]
    public ?int $penaltyScenarioId = null;

    public function preparePenalty(): void
    {
        abort_unless($this->sheet === 'S', 403);
        $this->authorizeWrite($this->project);
        $this->dismiss();
        $this->editor = 's_year';
        $this->paperEditor->fill(['tax_year' => $this->project->workingPapers()->orderBy('index_code')->value('tax_year') ?? now()->year]);
        $this->dispatch('open-modal', id: 'working-paper-'.$this->getId());
    }

    public function editPenaltyScenario(?int $id = null): void
    {
        abort_unless($this->sheet === 'S', 403);
        $paper = $this->editablePaper();
        $this->dismiss();
        $this->version = $paper->lock_version;
        $this->penaltyScenarioId = $id;
        $this->editor = 's_scenario';
        $row = $id === null ? null : $paper->penaltyScenarios()->findOrFail($id);
        $this->paperEditor->fill(($row?->attributesToArray() ?? []) + [
            'rate_mode' => $row && ! $row->interest_rate_id ? 'manual' : 'kmk', 'legal_basis' => 'pasal_8_2a',
        ]);
        $this->dispatch('open-modal', id: 'working-paper-'.$this->getId());
    }

    private function penaltyFields(): array
    {
        $year = (int) $this->paperQuery()->value('tax_year');
        $periods = fn (Get $get) => PenaltyPaper::periods($year, $get('legal_basis'));
        $skpkb = fn (Get $get) => $get('legal_basis') === 'pasal_13_2';

        return [
            TextInput::make('name')->label('Nama skenario')->required()->rule('string')->maxLength(180)
                ->placeholder('Misalnya, pembetulan sukarela PPN November'),
            Grid::make(2)->schema([
                Select::make('legal_basis')->label('Dasar sanksi')->native(false)->required()->live()
                    ->options(PenaltyPaper::BASES)->rule(Rule::in(array_keys(PenaltyPaper::BASES)))
                    ->afterStateUpdated(fn (Set $set) => $set('tax_period', null))->placeholder('Pilih pasal yang digunakan'),
                Select::make('tax_period')->label('Periode pajak')->native(false)->options($periods)->required()
                    ->rule(fn (Get $get) => Rule::in(array_keys($periods($get))))->placeholder('Pilih masa atau tahun pajak'),
                DatePicker::make('basis_date')->label(fn (Get $get) => $skpkb($get) ? 'Tanggal mulai bunga SKPKB' : 'Tanggal jatuh tempo')
                    ->native(false)->displayFormat('d/m/Y')->placeholder('Pilih tanggal dasar')->required()->rule('date_format:Y-m-d,Y-m-d H:i:s')->live(),
                DatePicker::make('assumed_end_date')->label(fn (Get $get) => $skpkb($get) ? 'Asumsi tanggal terbit SKPKB' : 'Asumsi tanggal bayar')
                    ->native(false)->displayFormat('d/m/Y')->placeholder('Pilih tanggal untuk simulasi')->required()->rule('date_format:Y-m-d,Y-m-d H:i:s'),
                $this->comparisonAmount('principal', 'Pokok kurang bayar', 'Misalnya, 1.100.000')->required()
                    ->notRegex('/^-/')->validationMessages(['not_regex' => 'Pokok kurang bayar harus bernilai nol atau positif.']),
                Select::make('rate_mode')->label('Sumber tarif')->options(['kmk' => 'Tarif KMK', 'manual' => 'Asumsi manual'])
                    ->native(false)->required()->live()->selectablePlaceholder(false)->rule(Rule::in(['kmk', 'manual'])),
                TextInput::make('monthly_rate')->label('Asumsi tarif per bulan')->suffix('%')->inputMode('decimal')
                    ->visible(fn (Get $get) => $get('rate_mode') === 'manual')->required()->placeholder('Misalnya, 0,60')
                    ->formatStateUsing(fn ($state) => $state === null ? null : str_replace('.', ',', $state))
                    ->regex('/^(?:\d{1,2}(?:[,.]\d{1,4})?|100(?:[,.]0{1,4})?)$/D')
                    ->validationMessages(['regex' => 'Isi tarif 0–100% dengan maksimal empat angka desimal.'])
                    ->dehydrateStateUsing(fn ($state) => str_replace(',', '.', (string) $state)),
                Placeholder::make('catalog_rate')->label('Tarif per bulan')->visible(fn (Get $get) => $get('rate_mode') === 'kmk')
                    ->content(function (Get $get): string {
                        $date = $get('basis_date');
                        if (validator(['date' => $date], ['date' => 'required|date_format:Y-m-d,Y-m-d H:i:s'])->fails() || ! isset(PenaltyPaper::BASES[$get('legal_basis')])) {
                            return 'Pilih dasar sanksi dan tanggal dasar.';
                        }
                        $rate = PenaltyPaper::rate($get('legal_basis'), $date);

                        return $rate ? CoretaxPaper::number($rate->monthly_rate).'% · '.$rate->reference
                            : 'Tarif periode ini belum ada di katalog. Untuk simulasi, pilih Asumsi manual.';
                    }),
            ]),
        ];
    }

    public function confirmPenaltyRemoval(): void
    {
        abort_unless($this->sheet === 'S' && $this->editor === 's_scenario' && $this->penaltyScenarioId !== null, 403);
        $this->editablePaper();
        $this->editor = 's_remove';
        $this->resetValidation();
    }

    public function savePenalty(): void
    {
        abort_unless($this->sheet === 'S' && in_array($this->editor, ['s_year', 's_scenario', 's_remove'], true), 403);
        if ($this->editor === 's_remove') {
            $this->mutate(fn (WorkingPaper $paper) => $paper->penaltyScenarios()->findOrFail($this->penaltyScenarioId)->delete(), 'Skenario dihapus.');

            return;
        }
        $values = $this->paperEditor->getState();
        if ($this->editor === 's_year') {
            $this->createSheet((int) $values['tax_year']);

            return;
        }
        $this->mutate(function (WorkingPaper $paper) use ($values) {
            if ($values['legal_basis'] === 'pasal_13_2' && $values['assumed_end_date'] < $values['basis_date']) {
                throw ValidationException::withMessages(['form.assumed_end_date' => 'Tanggal terbit harus sama dengan atau setelah tanggal mulai bunga.']);
            }
            $params = Arr::only($values, ['name', 'legal_basis', 'tax_period', 'principal', 'basis_date', 'assumed_end_date']);
            $rate = null;
            if ($values['rate_mode'] === 'kmk') {
                $rate = PenaltyPaper::rate($params['legal_basis'], $params['basis_date']);
                if (! $rate) {
                    throw ValidationException::withMessages(['form.rate_mode' => 'Tarif KMK belum tersedia untuk pasal dan tanggal mulai bunga ini.']);
                }
            }
            $row = $this->penaltyScenarioId === null ? $paper->penaltyScenarios()->make() : $paper->penaltyScenarios()->findOrFail($this->penaltyScenarioId);
            $row->fill($params + ['interest_rate_id' => $rate?->id, 'monthly_rate' => $rate?->monthly_rate ?? $values['monthly_rate']])->save();
        }, 'Skenario sanksi disimpan.');
    }
}
