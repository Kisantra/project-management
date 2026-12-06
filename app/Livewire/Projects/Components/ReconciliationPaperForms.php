<?php

namespace App\Livewire\Projects\Components;

use App\Models\WorkingPaper;
use App\Services\Projects\ReconciliationPaper;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;

trait ReconciliationPaperForms
{
    #[Locked]
    public ?int $positionId = null;

    public function editReconciliation(string $mode, ?int $id = null): void
    {
        abort_unless($this->sheet === 'K' && in_array($mode, ['year', 'position', 'remove'], true), 403);
        $this->authorizeWrite($this->project);
        if ($mode === 'remove' && $this->editor === 'k_position' && $id !== null && $id === $this->positionId) {
            $this->resetValidation();
            $this->editor = 'k_remove';

            return;
        }
        $this->dismiss();
        if ($mode === 'year') {
            abort_if($this->paperQuery()->exists(), 409);
            $data = ['tax_year' => $this->project->workingPapers()->whereIn('index_code', ['A-1', 'E-1'])->orderBy('index_code')->value('tax_year') ?? now()->year];
        } else {
            $paper = $this->editablePaper();
            abort_if($mode === 'remove' && ! $id, 404);
            $row = $id === null ? null : $paper->comparisons()->where('section', ReconciliationPaper::SECTION)->with('breakdowns')->findOrFail($id);
            $this->positionId = $row?->id;
            $this->version = $paper->lock_version;
            $data = ($row?->only(['label', 'amount_a', 'amount_b', 'note']) ?? [])
                + ['breakdowns' => $row?->breakdowns->map->only(['cause', 'amount'])->all() ?? []];
        }
        $this->editor = 'k_'.$mode;
        $this->paperEditor->fill($data);
        $this->dispatch('open-modal', id: 'working-paper-'.$this->getId());
    }

    private function positionFields(): array
    {
        return [
            TextInput::make('label')->label('Nama pos')->required()->maxLength(255)->placeholder('Misalnya, Beban penyusutan'),
            Grid::make(2)->schema([
                $this->comparisonAmount('amount_a', 'Menurut laporan keuangan', 'Misalnya, 310.000.000'),
                $this->comparisonAmount('amount_b', 'Menurut SPT Tahunan', 'Misalnya, 280.000.000'),
            ]),
            Repeater::make('breakdowns')->label('Klasifikasi selisih')->defaultItems(0)->maxItems(2)
                ->addActionLabel('Tambah klasifikasi')->reorderable(false)->columns(2)->schema([
                    Select::make('cause')->label('Jenis perbedaan')->native(false)->required()->distinct()
                        ->options(ReconciliationPaper::CAUSES)->rule(Rule::in(array_keys(ReconciliationPaper::CAUSES)))
                        ->placeholder('Pilih beda tetap atau beda waktu'),
                    $this->comparisonAmount('amount', 'Nilai selisih', 'Misalnya, 30.000.000')->required(),
                ])->helperText('Gunakan selisih LK dikurangi SPT. Masukkan angka negatif jika nilai SPT lebih besar.'),
            Textarea::make('note')->label('Penyebab dan dasar')->rows(3)->maxLength(3000)
                ->placeholder('Misalnya, masa manfaat aset berbeda. Lihat daftar penyusutan fiskal, lampiran 1A.'),
        ];
    }

    private function touchCashComparison(WorkingPaper $source): void
    {
        if ($this->positionId !== null) {
            $source->project->workingPapers()->where('index_code', 'U-1')->where('type', 'cash_test')->where('tax_year', $source->tax_year)
                ->where('content->revenue_position_id', $this->positionId)->whereIn('status', ['draft', 'returned'])->increment('lock_version');
        }
    }

    public function saveReconciliation(): void
    {
        abort_unless($this->sheet === 'K' && str_starts_with($this->editor, 'k_'), 403);
        if ($this->editor === 'k_remove') {
            $this->mutate(function (WorkingPaper $paper) {
                $paper->comparisons()->where('section', ReconciliationPaper::SECTION)->findOrFail($this->positionId)->delete();
                $this->touchCashComparison($paper);
            }, 'Pos rekonsiliasi dihapus.');

            return;
        }
        $values = $this->paperEditor->getState();
        if ($this->editor === 'k_year') {
            $this->createSheet((int) $values['tax_year']);

            return;
        }
        $this->mutate(function (WorkingPaper $paper) use ($values) {
            ReconciliationPaper::savePosition($paper, $this->positionId, $values);
            $this->touchCashComparison($paper);
        }, 'Pos rekonsiliasi disimpan.');
    }
}
