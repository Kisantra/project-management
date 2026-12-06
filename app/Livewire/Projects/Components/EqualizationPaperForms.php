<?php

namespace App\Livewire\Projects\Components;

use App\Models\WorkingPaper;
use App\Services\Projects\CoretaxReportImport;
use App\Services\Projects\EqualizationPaper;
use App\Support\TaxPeriod;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Get;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;

trait EqualizationPaperForms
{
    #[Locked]
    public ?int $equalizationMonth = null;

    public function editEqualization(string $mode, ?int $month = null): void
    {
        abort_unless($this->sheet === 'E' && in_array($mode, ['year', 'month', 'labels', 'import'], true), 403);
        $this->authorizeWrite($this->project);
        $this->dismiss();
        if ($mode === 'year') {
            abort_if($this->paperQuery()->exists(), 409);
            $data = ['tax_year' => $this->project->workingPapers()->whereIn('index_code', ['A-1', 'C-1'])->orderBy('index_code')->value('tax_year') ?? now()->year];
        } else {
            $paper = $this->editablePaper();
            $this->version = $paper->lock_version;
            $data = match ($mode) {
                'labels' => ['label_a' => $paper->content['label_a'] ?? EqualizationPaper::LABEL_A,
                    'label_b' => $paper->content['label_b'] ?? EqualizationPaper::LABEL_B],
                'import' => ['source' => 'spt'],
                default => [],
            };
            if ($mode === 'month') {
                abort_unless(isset(TaxPeriod::NAMES[$month]), 404);
                $this->equalizationMonth = $month;
                $row = $paper->comparisons()->where('month', $month)->first();
                $data = ($row?->only(['amount_a', 'amount_b', 'note']) ?? [])
                    + ['breakdowns' => $row?->breakdowns->map->only(['cause', 'amount', 'note'])->all() ?? []];
            }
        }
        $this->editor = 'e_'.$mode;
        $this->paperEditor->fill($data);
        $this->dispatch('open-modal', id: 'working-paper-'.$this->getId());
    }

    private function equalizationFields(): array
    {
        if ($this->editor === 'e_year') {
            return [$this->comparisonYear()];
        }
        if ($this->editor === 'e_labels') {
            return [Grid::make(2)->schema([
                TextInput::make('label_a')->label('Judul kolom buku')->required()->maxLength(80)->placeholder(EqualizationPaper::LABEL_A),
                TextInput::make('label_b')->label('Judul kolom DPP')->required()->maxLength(80)->placeholder(EqualizationPaper::LABEL_B),
            ])];
        }
        if ($this->editor === 'e_import') {
            return [
                Select::make('source')->label('Sumber angka')->native(false)->live()->required()->in(['spt', 'invoices', 'ledger'])
                    ->options(['spt' => 'DPP menurut SPT · Lembar C-1', 'invoices' => 'DPP faktur keluaran · Tax Report', 'ledger' => 'Peredaran buku besar · CSV'])
                    ->helperText('Hanya mengisi angka yang masih kosong pada masa terkait.'),
                Select::make('report_id')->label('Laporan pajak klien')->native(false)->searchable()->placeholder('Pilih masa laporan')
                    ->visible(fn (Get $get) => $get('source') === 'invoices')->required()
                    ->options(function () {
                        $paper = $this->paperQuery()->firstOrFail();

                        return CoretaxReportImport::reports($paper)->get()->sortBy(fn ($report) => TaxPeriod::index($report->month))
                            ->mapWithKeys(fn ($report) => [$report->id => TaxPeriod::label($report->month, $paper->tax_year).' · #'.$report->id])->all();
                    })->noSearchResultsMessage('Belum ada laporan pajak untuk pilihan ini.'),
                FileUpload::make('csv')->label('Berkas peredaran per masa')->storeFiles(false)->required()->maxSize(1024)
                    ->acceptedFileTypes(['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel'])
                    ->visible(fn (Get $get) => $get('source') === 'ledger')
                    ->helperText('Gunakan header masa;peredaran dan satu baris per bulan, misalnya 12;1900000000.'),
            ];
        }
        $labels = $this->paperQuery()->value('content') ?? [];

        return [
            Grid::make(2)->schema([
                $this->comparisonAmount('amount_a', $labels['label_a'] ?? EqualizationPaper::LABEL_A, 'Misalnya, 1.900.000.000'),
                $this->comparisonAmount('amount_b', $labels['label_b'] ?? EqualizationPaper::LABEL_B, 'Misalnya, 4.040.000.000')
                    ->helperText('Untuk isian manual, gunakan DPP menurut SPT Masa PPN.'),
            ]),
            Textarea::make('note')->label('Penjelasan masa')->rows(2)->maxLength(3000)
                ->placeholder('Misalnya, uang muka Desember dibukukan sebagai pendapatan Januari.'),
            Repeater::make('breakdowns')->label('Rincian penyebab selisih')->defaultItems(0)->maxItems(50)
                ->addActionLabel('Tambah penyebab')->reorderable(false)->columns(2)->schema([
                    Select::make('cause')->label('Penyebab')->options(EqualizationPaper::CAUSES)->native(false)->required()
                        ->rule(Rule::in(array_keys(EqualizationPaper::CAUSES)))->placeholder('Pilih penyebab selisih'),
                    $this->comparisonAmount('amount', 'Bagian selisih', 'Misalnya, -2.140.000.000')->required(),
                    TextInput::make('note')->label('Keterangan')->maxLength(1000)->columnSpanFull()
                        ->placeholder('Misalnya, uang muka sembilan kargo pada 29 Desember.'),
                ])->helperText('Jumlah rincian mengikuti selisih buku dikurangi DPP, termasuk tanda minus.'),
        ];
    }

    public function saveEqualization(): void
    {
        abort_unless($this->sheet === 'E' && str_starts_with($this->editor, 'e_'), 403);
        $values = $this->paperEditor->getState();
        if ($this->editor === 'e_year') {
            $this->createSheet((int) $values['tax_year']);

            return;
        }
        $copied = null;
        $this->mutate(function (WorkingPaper $paper) use ($values, &$copied) {
            if ($this->editor === 'e_month') {
                EqualizationPaper::saveMonth($paper, $this->equalizationMonth, $values);
            } elseif ($this->editor === 'e_labels') {
                $paper->content = array_merge($paper->content ?? [], $values);
            } else {
                $copied = EqualizationPaper::import($paper, $values['source'], $values['report_id'] ?? null, ($values['csv'] ?? null)?->getRealPath());

                return $copied > 0;
            }
        }, 'Ekualisasi diperbarui.');
        if ($copied !== null) {
            $this->notice = $copied ? 'Angka disalin untuk '.$copied.' masa.' : 'Semua angka dari sumber ini sudah terisi.';
        }
    }
}
