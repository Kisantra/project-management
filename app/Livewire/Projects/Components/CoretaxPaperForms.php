<?php

namespace App\Livewire\Projects\Components;

use App\Models\CaseEvidence;
use App\Models\WorkingPaper;
use App\Services\Projects\CoretaxPaper;
use App\Services\Projects\CoretaxReportImport;
use App\Support\TaxPeriod;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Support\RawJs;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

trait CoretaxPaperForms
{
    #[Locked]
    public string $ctTab = 'overview';

    #[Locked]
    public ?int $ctEditId = null;

    public function selectCoretax(string $tab): void
    {
        $this->authorizeView();
        abort_unless($this->sheet === 'C' && in_array($tab, ['overview', 'checks', ...array_keys(CoretaxPaper::STREAMS)], true), 404);
        $this->dismiss();
        $this->ctTab = $tab;
    }

    public function prepareCoretax(): void
    {
        abort_unless($this->sheet === 'C', 403);
        $this->authorizeWrite($this->project);
        $this->dismiss();
        $this->editor = 'ct_year';
        $this->paperEditor->fill(['tax_year' => $this->project->workingPapers()->where('index_code', 'A-1')->value('tax_year') ?? now()->year]);
        $this->dispatch('open-modal', id: 'working-paper-'.$this->getId());
    }

    public function editCoretax(string $mode, ?int $id = null): void
    {
        abort_unless($this->sheet === 'C' && isset(CoretaxPaper::STREAMS[$this->ctTab])
            && in_array($mode, ['comparison', 'remove', 'source', 'import'], true), 403);
        abort_if($mode === 'comparison' && ! isset(CoretaxPaper::CHECKS[$this->ctTab]), 403);
        $paper = $this->editablePaper();
        $this->dismiss();
        $this->version = $paper->lock_version;
        $this->ctEditId = $id;
        $this->editor = 'ct_'.$mode;
        $values = [];
        if ($mode === 'comparison' || $mode === 'remove') {
            abort_if($id === null, 403);
            $row = $this->coretaxRows($paper)->findOrFail($id);
            if ($mode === 'comparison') {
                $values = $row->only($this->comparisonFields());
            }
        }
        if ($mode === 'source') {
            foreach ($this->sourceSides() as $prefix => $key) {
                $source = $paper->sources()->where('stream', $key)->first();
                foreach (['source_label', 'case_evidence_id', 'as_of_date'] as $field) {
                    $values[$prefix.$field] = $source?->$field;
                }
            }
        }
        $this->paperEditor->fill($values);
        $this->dispatch('open-modal', id: 'working-paper-'.$this->getId());
    }

    private function comparisonFields(): array
    {
        return [...array_column(CoretaxPaper::CHECKS[$this->ctTab], 1), 'note'];
    }

    private function coretaxRows(WorkingPaper $paper): HasMany
    {
        return $this->ctTab === 'withholding_received' ? $paper->withholdingSlips() : $paper->coretaxMonths()->where('stream', $this->ctTab);
    }

    private function sourceSides(): array
    {
        return $this->ctTab === 'withholding_received' ? ['' => $this->ctTab] : ['' => $this->ctTab, 'spt_' => $this->ctTab.'.reported'];
    }

    #[Computed]
    public function coretaxReportOptions(): array
    {
        $this->authorizeView();
        abort_unless($this->sheet === 'C', 403);
        $paper = $this->paperQuery()->firstOrFail();

        return CoretaxReportImport::reports($paper)->get()->sortBy(fn ($r) => TaxPeriod::index($r->month))
            ->mapWithKeys(fn ($r) => [$r->id => TaxPeriod::label($r->month, $paper->tax_year).' · #'.$r->id])->all();
    }

    private function coretaxFields(): array
    {
        if ($this->editor === 'ct_year') {
            return [TextInput::make('tax_year')->label('Tahun pajak')->required()->inputMode('numeric')->rules(['integer', 'between:1900,2199'])->placeholder('Misalnya, 2023')];
        }
        if ($this->editor === 'ct_import') {
            if (! $this->coretaxReportOptions) {
                return [Placeholder::make('empty_reports')->hiddenLabel()->content('Belum ada laporan untuk klien dan tahun pajak ini. Tambahkan laporan di Tax Report agar transaksinya bisa diambil.')];
            }

            return [Select::make('report_id')->label('Laporan pajak klien')->native(false)->searchable()->required()
                ->placeholder('Pilih masa laporan')->searchPrompt('Cari masa pajak')
                ->options($this->coretaxReportOptions)
                ->helperText($this->ctTab === 'withholding_received'
                    ? 'Menyalin bupot yang belum ada. Masa diambil dari bupot, atau dari laporan jika masa bupot belum tercatat.'
                    : 'Rekap mengikuti masa laporan yang dipilih. Hanya sisi transaksi yang masih kosong yang disalin.')];
        }
        if ($this->editor === 'ct_source') {
            $groups = [];
            foreach ($this->sourceSides() as $prefix => $stream) {
                $groups[] = Section::make($prefix ? 'Pembanding SPT' : 'Arsip transaksi')->columnSpan(1)->schema([
                    TextInput::make($prefix.'source_label')->label('Nama sumber')->rule('string')->maxLength(255)->placeholder($prefix ? 'Misalnya, SPT Masa Desember 2023' : 'Misalnya, ekspor faktur Januari–Desember 2023'),
                    DatePicker::make($prefix.'as_of_date')->label('Tanggal pengambilan')->native(false)->displayFormat('d/m/Y')->placeholder('Pilih tanggal')->rule('nullable')->rule('date'),
                    Select::make($prefix.'case_evidence_id')->label('Lampiran di Lembar B')->native(false)->searchable()
                        ->placeholder('Pilih lampiran jika tersedia')->searchPrompt('Cari indeks atau nama dokumen')
                        ->options(fn () => CaseEvidence::where('project_id', $this->project->id)->get()->sortBy('index_code', SORT_NATURAL)
                            ->mapWithKeys(fn ($file) => [$file->id => $file->index_code.' · '.$file->name])->all()),
                ]);
            }

            return [Grid::make(count($groups))->schema($groups)];
        }
        if ($this->editor !== 'ct_comparison') {
            return [];
        }
        $amounts = [];
        foreach (CoretaxPaper::CHECKS[$this->ctTab] as [, $key]) {
            $amounts[] = TextInput::make($key)->label(CoretaxPaper::COLUMNS[$this->ctTab][$key])
                ->prefix('Rp')->inputMode('decimal')->mask(RawJs::make(<<<'JS'
                    $money($input, ',', '.', 2)
                    JS))
                ->formatStateUsing(fn ($state) => $state === null ? null : str_replace('.', ',', $state))
                ->regex('/^-?(?:\d{1,16}|\d{1,3}(?:\.\d{3}){1,4}|\d(?:\.\d{3}){5})(?:,\d{1,2})?$/')
                ->validationMessages(['regex' => 'Gunakan format rupiah, misalnya 1.250.000,50.'])
                ->dehydrateStateUsing(fn ($state) => filled($state) ? str_replace(['.', ','], ['', '.'], $state) : null)
                ->placeholder('Misalnya, 1.250.000');
        }

        return [
            Grid::make(count($amounts))->schema($amounts),
            Textarea::make('note')->label('Catatan masa')->rows(2)->rule('string')->maxLength(3000)
                ->placeholder('Misalnya, alasan selisih atau dokumen yang perlu ditelusuri'),
        ];
    }

    public function saveCoretax(): void
    {
        abort_unless($this->sheet === 'C' && str_starts_with($this->editor, 'ct_'), 403);
        $values = $this->paperEditor->getState();
        if ($this->editor === 'ct_year') {
            $this->createSheet((int) $values['tax_year']);

            return;
        }
        abort_unless(isset(CoretaxPaper::STREAMS[$this->ctTab]), 403);
        $copied = null;
        $this->mutate(function ($paper) use ($values, &$copied) {
            switch ($this->editor) {
                case 'ct_comparison':
                    $this->coretaxRows($paper)->findOrFail($this->ctEditId)
                        ->update(Arr::only($values, $this->comparisonFields()));

                    return;
                case 'ct_remove':
                    $this->coretaxRows($paper)->findOrFail($this->ctEditId)->delete();

                    return;
                case 'ct_import':
                    abort_unless(isset($values['report_id']), 422);
                    $copied = CoretaxReportImport::copy($paper, $this->ctTab, (int) $values['report_id']);

                    return $copied > 0;
                case 'ct_source':
                    $this->storeCoretaxSources($paper, $values);

                    return;
                default:
                    abort(403);
            }
        }, 'Perubahan C-1 disimpan.');
        if ($copied !== null) {
            $this->notice = $copied ? "$copied baris disalin dari laporan pajak." : 'Tidak ada transaksi baru untuk disalin dari laporan ini.';
        }
    }

    private function storeCoretaxSources(WorkingPaper $paper, array $values): void
    {
        foreach ($this->sourceSides() as $prefix => $key) {
            $label = $values[$prefix.'source_label'] ?? null;
            $date = $values[$prefix.'as_of_date'] ?? null;
            $evidence = $values[$prefix.'case_evidence_id'] ?? null;
            if (blank($label) && blank($date) && blank($evidence)) {
                $paper->sources()->where('stream', $key)->delete();

                continue;
            }
            if (blank($label) || blank($date)) {
                throw ValidationException::withMessages(['form.'.$prefix.(blank($label) ? 'source_label' : 'as_of_date') => 'Lengkapi nama sumber dan tanggal pengambilan.']);
            }
            if ($evidence) {
                CaseEvidence::where('project_id', $paper->project_id)->findOrFail($evidence);
            }
            $source = $paper->sources()->firstOrNew(['stream' => $key]);
            $source->fill(['source_label' => $label, 'as_of_date' => $date, 'case_evidence_id' => $evidence]);
            if ($source->isDirty()) {
                $source->method = 'manual';
                $source->save();
            }
        }
    }
}
