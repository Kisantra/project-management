<?php

namespace App\Livewire\Projects\Components;

use App\Models\WorkingPaper;
use App\Services\Projects\InventoryPaper;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\TextInput;
use Filament\Support\RawJs;
use Illuminate\Support\Arr;
use Livewire\Attributes\Locked;

trait InventoryPaperForms
{
    #[Locked]
    public ?int $inventoryRowId = null;

    public function prepareInventory(): void
    {
        abort_unless($this->sheet === 'P', 403);
        $this->authorizeWrite($this->project);
        abort_if($this->paperQuery()->exists(), 409);
        $this->dismiss();
        $this->editor = 'p_year';
        $this->paperEditor->fill(['tax_year' => $this->project->workingPapers()->orderBy('index_code')->value('tax_year') ?? now()->year]);
        $this->dispatch('open-modal', id: 'working-paper-'.$this->getId());
    }

    public function editInventoryItem(?int $id = null): void
    {
        abort_unless($this->sheet === 'P', 403);
        $paper = $this->editablePaper();
        $this->dismiss();
        $this->version = $paper->lock_version;
        $this->inventoryRowId = $id;
        $this->editor = 'p_item';
        $this->paperEditor->fill($id === null ? [] : $paper->gridRows()->where('section', 'rows')->findOrFail($id)->cells);
        $this->dispatch('open-modal', id: 'working-paper-'.$this->getId());
    }

    private function inventoryFields(): array
    {
        $quantities = [];
        foreach (InventoryPaper::INPUTS as $key => $label) {
            $quantities[] = TextInput::make($key)->label($label)->inputMode('decimal')
                ->placeholder('Misalnya, 1.250,5')->mask(RawJs::make(<<<'JS'
                    $money($input, ',', '.', 3)
                    JS))
                ->formatStateUsing(fn ($state) => filled($state) ? str_replace('.', ',', (string) $state) : null)
                ->regex('/^(?:\d{1,16}|\d{1,3}(?:\.\d{3}){1,4}|\d(?:\.\d{3}){5})(?:,\d{1,3})?$/D')
                ->validationMessages(['regex' => 'Isi kuantitas positif atau nol, dengan maksimal tiga angka desimal.'])
                ->dehydrateStateUsing(fn ($state) => filled($state) ? str_replace(['.', ','], ['', '.'], $state) : null);
        }

        return [
            Grid::make(3)->schema([
                TextInput::make('item')->label('Jenis barang')->required()->maxLength(180)->columnSpan(['md' => 2])
                    ->placeholder('Misalnya, Semen Portland'),
                TextInput::make('unit')->label('Satuan')->required()->maxLength(32)->placeholder('Misalnya, sak atau kg'),
            ]),
            Grid::make(2)->schema($quantities),
        ];
    }

    public function confirmInventoryRemoval(): void
    {
        abort_unless($this->sheet === 'P' && $this->editor === 'p_item' && $this->inventoryRowId !== null, 403);
        $this->editablePaper();
        $this->resetValidation();
        $this->editor = 'p_remove';
    }

    public function saveInventory(): void
    {
        abort_unless($this->sheet === 'P' && in_array($this->editor, ['p_year', 'p_item', 'p_remove'], true), 403);
        if ($this->editor === 'p_remove') {
            $this->mutate(function (WorkingPaper $paper) {
                $paper->gridRows()->where('section', 'rows')->findOrFail($this->inventoryRowId)->delete();
            }, 'Barang dihapus dari pengujian.');

            return;
        }
        $values = $this->paperEditor->getState();
        if ($this->editor === 'p_year') {
            $this->createSheet((int) $values['tax_year']);

            return;
        }
        $this->mutate(function (WorkingPaper $paper) use ($values) {
            $rows = $paper->gridRows()->where('section', 'rows');
            $row = $this->inventoryRowId === null
                ? $paper->gridRows()->make(['section' => 'rows', 'sort' => $rows->max('sort') + 1])
                : $rows->findOrFail($this->inventoryRowId);
            $row->cells = ['item' => trim($values['item']), 'unit' => trim($values['unit'])] + Arr::only($values, array_keys(InventoryPaper::INPUTS));
            $row->save();
        }, 'Arus barang disimpan.');
    }
}
