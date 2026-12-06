<?php

namespace App\Livewire\Projects\Components;

use App\Models\WorkingPaper;
use App\Services\Projects\CashTestPaper;
use Brick\Math\BigDecimal;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

trait CashTestPaperForms
{
    #[Locked]
    public ?int $cashRowId = null;

    public function editCashTest(string $section, ?int $id = null): void
    {
        abort_unless($this->sheet === 'U' && in_array($section, ['year', 'account', 'reference'], true), 403);
        $this->authorizeWrite($this->project);
        $this->dismiss();
        if ($section === 'year') {
            abort_if($this->paperQuery()->exists(), 409);
            $year = $this->project->workingPapers()->where('index_code', 'K-1')->value('tax_year')
                ?? $this->project->workingPapers()->where('index_code', 'A-1')->value('tax_year');
            $data = ['tax_year' => $year ?? now()->year];
        } else {
            $paper = $this->editablePaper();
            $this->version = $paper->lock_version;
            $data = $section === 'reference' ? ['revenue_position_id' => $paper->content['revenue_position_id'] ?? null] : [];
            if ($section === 'account' && $id !== null) {
                $row = $paper->gridRows()->where('section', 'rows')->findOrFail($id);
                $this->cashRowId = $row->id;
                $data = $row->cells;
            }
        }
        $this->editor = 'u_'.$section;
        $this->paperEditor->fill($data);
        $this->dispatch('open-modal', id: 'working-paper-'.$this->getId());
    }

    private function cashFields(): array
    {
        if ($this->editor === 'u_reference') {
            $source = CashTestPaper::reconciliation($this->paperQuery()->firstOrFail());

            return [Select::make('revenue_position_id')->label('Pos pendapatan di K-1')->native(false)->searchable()
                ->searchPrompt('Ketik nama pos')->searchingMessage('Mencari pos…')->searchDebounce(200)
                ->noSearchResultsMessage('Pos tidak ditemukan.')
                ->options(CashTestPaper::positions($source)->pluck('label', 'id')->all())
                ->placeholder('Pilih pos, misalnya Pendapatan usaha')->helperText('Pembanding memakai nilai pada kolom Menurut laporan keuangan.')
                ->required()->rule('integer')];
        }

        return [
            TextInput::make('bank')->label('Rekening / bank')->required()->rule('string')->maxLength(180)
                ->placeholder('Misalnya, BCA · rekening operasional 123-456'),
            Grid::make(2)->schema([
                $this->comparisonAmount('inflow', 'Mutasi masuk', 'Misalnya, 18.600.000.000')->notRegex('/^-/'),
                $this->comparisonAmount('non_revenue', 'Bukan omzet', 'Misalnya, 700.000.000')->notRegex('/^-/')
                    ->helperText('Isi 0 jika semua mutasi masuk merupakan omzet.'),
            ]),
            Textarea::make('note')->label('Penjelasan pengurang')->rows(3)->rule('string')->maxLength(3000)
                ->placeholder('Misalnya, pinjaman pemegang saham yang tercantum di rekening koran.'),
        ];
    }

    public function confirmCashRemoval(): void
    {
        abort_unless($this->sheet === 'U' && $this->editor === 'u_account' && $this->cashRowId !== null, 403);
        $this->editablePaper();
        $this->editor = 'u_remove';
        $this->resetValidation();
    }

    public function saveCashTest(): void
    {
        abort_unless($this->sheet === 'U' && in_array($this->editor, ['u_year', 'u_account', 'u_reference', 'u_remove'], true), 403);
        if ($this->editor === 'u_remove') {
            $this->mutate(fn (WorkingPaper $paper) => $paper->gridRows()->where('section', 'rows')->findOrFail($this->cashRowId)->delete(), 'Rekening dihapus.');

            return;
        }
        $values = $this->paperEditor->getState();
        if ($this->editor === 'u_year') {
            $this->createSheet((int) $values['tax_year']);

            return;
        }
        if ($this->editor === 'u_reference') {
            $this->mutate(function (WorkingPaper $paper) use ($values) {
                $id = (int) $values['revenue_position_id'];
                if (! CashTestPaper::positions(CashTestPaper::reconciliation($paper))->has($id)) {
                    throw ValidationException::withMessages(['form.revenue_position_id' => 'Pilih pos K-1 yang tersedia untuk proyek dan tahun pajak ini.']);
                }
                $paper->content = array_merge($paper->content ?? [], ['revenue_position_id' => $id]);
            }, 'Pos pembanding K-1 disimpan.');

            return;
        }
        $this->mutate(function (WorkingPaper $paper) use ($values) {
            if (isset($values['non_revenue'], $values['inflow']) && BigDecimal::of($values['non_revenue'])->isGreaterThan($values['inflow'])) {
                throw ValidationException::withMessages(['form.non_revenue' => 'Nilai bukan omzet tidak boleh melebihi mutasi masuk rekening ini.']);
            }
            $rows = $paper->gridRows()->where('section', 'rows');
            $row = $this->cashRowId === null ? $paper->gridRows()->make(['section' => 'rows', 'sort' => $rows->max('sort') + 1])
                : $rows->findOrFail($this->cashRowId);
            $row->cells = ['bank' => trim($values['bank'])] + Arr::only($values, ['inflow', 'non_revenue', 'note']);
            $row->save();
        }, 'Mutasi rekening disimpan.');
    }
}
