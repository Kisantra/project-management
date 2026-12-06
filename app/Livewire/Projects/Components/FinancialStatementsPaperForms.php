<?php

namespace App\Livewire\Projects\Components;

use App\Models\User;
use App\Models\WorkingPaper;
use App\Services\Projects\FinancialStatementsPaper;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Get;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

trait FinancialStatementsPaperForms
{
    #[Locked]
    public ?int $financialRowId = null;

    public function setFinancialStatus(string $section, int $id, ?string $status): void
    {
        abort_unless($this->sheet === 'L' && $this->editor === '' && in_array($section, ['program', 'evidence'], true), 403);
        $this->mutate(function (WorkingPaper $paper) use ($section, $id, $status) {
            $isEvidence = $section === 'evidence';
            $options = $isEvidence ? FinancialStatementsPaper::COMPLETENESS : FinancialStatementsPaper::STATUSES;
            if (! isset($options[$status]) && ! ($isEvidence && $status === null)) {
                throw ValidationException::withMessages(['status' => 'Pilih status yang tersedia.']);
            }
            $row = $paper->gridRows()->where('section', $section)->findOrFail($id);
            $field = $isEvidence ? 'completeness' : 'status';
            if (($row->cells[$field] ?? null) === $status) {
                return false;
            }
            $cells = array_replace($row->cells, [$field => $status]);
            if ($isEvidence) {
                // Use the same rules and retain the proposed selection if more information is needed.
                $this->financialRowId = $id;
                $this->editor = 'l_evidence';
                $this->paperEditor->fill($cells);
                try {
                    $this->paperEditor->validate();
                } catch (ValidationException $exception) {
                    $this->dispatch('open-modal', id: 'working-paper-'.$this->getId());
                    throw $exception;
                }
            }
            $row->update(['cells' => $cells]);
        }, $section === 'program' ? 'Status langkah diperbarui.' : 'Kelengkapan bukti diperbarui.');
    }

    public function editFinancial(string $section, ?int $id = null): void
    {
        abort_unless($this->sheet === 'L' && in_array($section, ['setup', 'framework', 'program', 'evidence', 'balance'], true), 403);
        $this->authorizeWrite($this->project);
        $this->dismiss();
        $data = [];
        if ($section === 'setup') {
            abort_if($this->paperQuery()->exists(), 409);
            $data = ['tax_year' => $this->project->workingPapers()->orderBy('index_code')->value('tax_year') ?? now()->year,
                'framework' => FinancialStatementsPaper::FRAMEWORKS[0]];
        } else {
            $paper = $this->editablePaper();
            $this->version = $paper->lock_version;
            if ($section === 'framework') {
                $data = ['framework' => $paper->content['framework'] ?? null];
            } elseif ($section === 'balance' && $id !== null) {
                $data = $paper->comparisons()->where('section', 'balance')->findOrFail($id)->only(['label', 'amount_a', 'amount_b', 'note']);
            } elseif ($section === 'program' || ($section === 'evidence' && $id !== null)) {
                $row = $paper->gridRows()->where('section', $section)->findOrFail($id);
                $data = $row->cells + ['assignee_id' => $row->assignee_id];
            }
            $this->financialRowId = $id;
        }
        $this->editor = 'l_'.$section;
        $this->paperEditor->fill($data);
        $this->dispatch('open-modal', id: 'working-paper-'.$this->getId());
    }

    private function financialFields(): array
    {
        if (in_array($this->editor, ['l_setup', 'l_framework'], true)) {
            $options = FinancialStatementsPaper::FRAMEWORKS;
            $framework = Select::make('framework')->label('Dasar penyusunan')->native(false)->required()
                ->options(array_combine($options, $options))->in($options)->placeholder('Pilih standar akuntansi');

            return $this->editor === 'l_setup' ? [$this->comparisonYear(), $framework] : [$framework];
        }
        if ($this->editor === 'l_program') {
            $assigned = $this->paperQuery()->firstOrFail()->gridRows()->where('section', 'program')->whereKey($this->financialRowId)->value('assignee_id');
            $staff = User::whereDoesntHave('roles', fn ($query) => $query->where('name', 'client'))
                ->where(fn ($query) => $query->where('status', 'active')->when($assigned, fn ($q) => $q->orWhere('id', $assigned)))
                ->orderBy('name')->pluck('name', 'id')->all();

            return [
                Grid::make(3)->schema([
                    Select::make('status')->label('Status langkah')->native(false)->required()->options(FinancialStatementsPaper::STATUSES)
                        ->in(array_keys(FinancialStatementsPaper::STATUSES))->placeholder('Pilih status langkah'),
                    Select::make('assignee_id')->label('Dikerjakan oleh')->native(false)->searchable()
                        ->options($staff)->rule(Rule::in(array_keys($staff)))->placeholder('Pilih staf'),
                    DatePicker::make('done_on')->label('Tanggal pengerjaan')->native(false)->displayFormat('d/m/Y')
                        ->rule('date')->placeholder('Pilih tanggal pengerjaan'),
                ]),
                Textarea::make('note')->label('Catatan langkah')->rows(3)->maxLength(3000)
                    ->placeholder('Misalnya, bagan akun sudah disesuaikan dengan kegiatan usaha klien.'),
            ];
        }
        if ($this->editor === 'l_evidence') {
            return [
                TextInput::make('name')->label('Jenis bukti')->required()->maxLength(255)->placeholder('Misalnya, rekening koran BCA Januari–Desember'),
                Grid::make(2)->schema([
                    Select::make('completeness')->label('Kelengkapan dan perlakuan')->native(false)->live()
                        ->options(FinancialStatementsPaper::COMPLETENESS)->in(array_keys(FinancialStatementsPaper::COMPLETENESS))
                        ->placeholder('Pilih hasil penilaian'),
                    TextInput::make('doc_count')->label('Jumlah dokumen')->inputMode('numeric')->placeholder('Misalnya, 12')
                        ->rules(fn (Get $get) => ['nullable', 'integer', 'min:0', $get('completeness') === 'none' ? 'max:0' : 'max:999999']),
                ]),
                Textarea::make('note')->label('Catatan dan asumsi')->rows(3)->maxLength(3000)
                    ->required(fn (Get $get) => in_array($get('completeness'), ['partial_bank', 'partial_client', 'none'], true))
                    ->placeholder('Misalnya, biaya Maret–April direkonstruksi dari mutasi rekening koran.'),
            ];
        }

        return [
            TextInput::make('label')->label('Nama pos')->required()->maxLength(255)->placeholder('Misalnya, Bank BCA'),
            Grid::make(2)->schema([
                $this->comparisonAmount('amount_a', 'Saldo buku', 'Misalnya, 1.250.000.000'),
                $this->comparisonAmount('amount_b', 'Saldo sumber luar', 'Misalnya, 1.262.500.000'),
            ]),
            Textarea::make('note')->label('Sumber dan penjelasan')->rows(3)->maxLength(3000)
                ->placeholder('Misalnya, saldo menurut rekening koran per 31 Desember mencakup bunga yang belum dibukukan.'),
        ];
    }

    public function confirmFinancialRemoval(): void
    {
        abort_unless($this->sheet === 'L' && $this->financialRowId && in_array($this->editor, ['l_evidence', 'l_balance'], true), 403);
        $this->editablePaper();
        $this->resetValidation();
        $this->editor .= '_remove';
    }

    public function saveFinancial(): void
    {
        abort_unless($this->sheet === 'L' && str_starts_with($this->editor, 'l_'), 403);
        $values = $this->paperEditor->getState();
        if ($this->editor === 'l_setup') {
            $this->createSheet((int) $values['tax_year'], ['framework' => $values['framework']]);

            return;
        }
        $id = $this->financialRowId;
        $this->mutate(function (WorkingPaper $paper) use ($values, $id) {
            switch ($this->editor) {
                case 'l_framework':
                    $paper->content = array_merge($paper->content ?? [], ['framework' => $values['framework']]);
                    break;
                case 'l_program':
                    $paper->gridRows()->where('section', 'program')->findOrFail($id)->update([
                        'assignee_id' => $values['assignee_id'] ?? null, 'cells' => Arr::only($values, ['status', 'note', 'done_on']),
                    ]);
                    break;
                case 'l_evidence':
                    $rows = $paper->gridRows()->where('section', 'evidence');
                    $row = $id ? $rows->findOrFail($id) : $paper->gridRows()->make(['section' => 'evidence', 'sort' => $rows->max('sort') + 1]);
                    $row->fill(['cells' => Arr::only($values, ['name', 'completeness', 'doc_count', 'note'])])->save();
                    break;
                case 'l_balance':
                    $row = $id ? $paper->comparisons()->where('section', 'balance')->findOrFail($id) : $paper->comparisons()->make(['section' => 'balance']);
                    $row->fill(Arr::only($values, ['label', 'amount_a', 'amount_b', 'note']))->save();
                    break;
                case 'l_evidence_remove':
                    $paper->gridRows()->where('section', 'evidence')->findOrFail($id)->delete();
                    break;
                case 'l_balance_remove':
                    $paper->comparisons()->where('section', 'balance')->findOrFail($id)->delete();
                    break;
            }
        }, match ($this->editor) {
            'l_program' => 'Langkah kerja diperbarui.', 'l_framework' => 'Dasar penyusunan disimpan.',
            'l_evidence' => 'Kelengkapan bukti disimpan.', 'l_balance' => 'Saldo pos disimpan.',
            'l_evidence_remove' => 'Jenis bukti dihapus.', 'l_balance_remove' => 'Pos saldo dihapus.',
        });
    }
}
