<?php

namespace App\Livewire\Projects\Components;

use App\Models\CaseEvidence;
use App\Models\CaseIssue;
use App\Models\WorkingPaperIssueExplanation;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Tabs;
use Filament\Forms\Components\Tabs\Tab;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\View;
use Filament\Forms\Components\ViewField;
use Filament\Forms\Form;
use Filament\Support\RawJs;
use Illuminate\Validation\Rule;

trait WorkingPaperForms
{
    public const HEADER_LABELS = ['case_summary' => 'Ringkasan surat', 'objective' => 'Tujuan pengujian',
        'procedures' => 'Prosedur pengujian', 'data_sources' => 'Sumber data', 'conclusion' => 'Kesimpulan lembar'];

    public function reviewEditor(Form $form): Form
    {
        return $form->schema([Textarea::make('reviewNote')->label('Catatan reviewer')->rows(3)->maxLength(3000)
            ->placeholder(fn () => $this->editor === 'return'
                ? 'Misalnya, lampirkan berita acara serah terima untuk mendukung simpulan poin 1.'
                : 'Misalnya, nilai pada poin 1 sudah dicocokkan dengan rekening koran B-2.')
            ->required(fn () => $this->editor === 'return')]);
    }

    public function paperEditor(Form $form): Form
    {
        return $form->statePath('form')->schema(fn (): array => match ($this->editor) {
            'header' => $this->headerFields(),
            'e_year', 'e_month', 'e_labels', 'e_import' => $this->equalizationFields(),
            'l_setup', 'l_framework', 'l_program', 'l_evidence', 'l_balance' => $this->financialFields(),
            'r_notes' => $this->summaryFields(),
            't_setup', 't_opening', 't_point' => $this->responseFields(),
            's_scenario' => $this->penaltyFields(),
            'x_item' => $this->riskFields(),
            'u_account', 'u_reference' => $this->cashFields(),
            'k_year', 'p_year', 'r_year', 's_year', 'u_year', 'x_year' => [$this->comparisonYear()],
            'p_item' => $this->inventoryFields(),
            'k_position' => $this->positionFields(),
            'point' => $this->pointFields(),
            'evidence' => $this->evidenceFields(),
            'd_links', 'd_schedule', 'd_package', 'd_undo', 'd_item', 'd_letter' => $this->requestFields(),
            'ct_year', 'ct_comparison', 'ct_source', 'ct_import', 'ct_remove' => $this->coretaxFields(),
            default => [],
        });
    }

    private function comparisonYear(): TextInput
    {
        return TextInput::make('tax_year')->label('Tahun pajak')->required()->inputMode('numeric')
            ->rules(['integer', 'between:1900,2199'])->placeholder('Misalnya, 2023');
    }

    private function comparisonAmount(string $key, string $label, string $example): TextInput
    {
        return TextInput::make($key)->label($label)
            ->prefix('Rp')->inputMode('decimal')->placeholder($example)->mask(RawJs::make(<<<'JS'
                $money($input, ',', '.', 2)
                JS))
            ->formatStateUsing(fn ($state) => $state === null ? null : str_replace('.', ',', $state))
            ->regex('/^-?(?:\d{1,16}|\d{1,3}(?:\.\d{3}){1,4}|\d(?:\.\d{3}){5})(?:,\d{1,2})?$/')
            ->validationMessages(['regex' => 'Gunakan format rupiah, misalnya −1.250.000 ditulis -1.250.000.'])
            ->dehydrateStateUsing(fn ($state) => filled($state) ? str_replace(['.', ','], ['', '.'], $state) : null);
    }

    private function documentOptions(): array
    {
        return [
            'Dokumen klien' => $this->documents('client')->get(['id', 'original_filename', 'file_path'])
                ->mapWithKeys(fn ($file) => ['client:'.$file->id => $file->original_filename ?: basename($file->file_path)])->all(),
            'Checklist proyek' => $this->documents('project')->get(['id', 'file_path'])
                ->mapWithKeys(fn ($file) => ['project:'.$file->id => basename($file->file_path)])->all(),
        ];
    }

    private function headerFields(): array
    {
        $fields = [TextInput::make('tax_year')->label('Tahun pajak')->placeholder('2023')->required()
            ->inputMode('numeric')->rules(['integer', 'between:1900,2199'])->extraInputAttributes(['maxlength' => 4])
            ->validationMessages(['required' => 'Isi tahun pajak.', 'integer' => 'Gunakan angka untuk tahun pajak.', 'between' => 'Masukkan tahun antara 1900 dan 2199.'])];
        foreach (self::HEADER_LABELS as $key => $label) {
            $fields[] = Textarea::make($key)->label($label)->rows(2)->rule('string')->maxLength(15000)
                ->placeholder(match ($key) {
                    'case_summary' => 'Misalnya, DJP meminta penjelasan atas selisih peredaran usaha bulan Desember 2023.',
                    'objective' => 'Misalnya, telusuri penyebab selisih antara penjualan di buku besar dan DPP pada SPT Masa PPN.',
                    'procedures' => 'Misalnya, cocokkan invoice Desember dengan buku besar, lalu periksa tanggal serah terima.',
                    'data_sources' => 'Misalnya, buku besar penjualan, SPT Masa PPN Desember 2023, dan rekening koran B-2.',
                    'conclusion' => 'Misalnya, uang muka menjelaskan sebagian selisih. Tanggal serah terima masih perlu dikonfirmasi.',
                });
        }

        return [Tabs::make('Isi lembar')->contained(false)->tabs([
            Tab::make('Identitas')->schema(array_slice($fields, 0, 2)),
            Tab::make('Pengujian')->schema(array_slice($fields, 2)),
        ])];
    }

    private function pointFields(): array
    {
        $analysis = [];
        foreach (WorkingPaperIssueExplanation::FIELDS as $key => $label) {
            $analysis[] = RichEditor::make($key)->label($label)->rule('string')->maxLength(300000)
                ->toolbarButtons(['bold', 'italic', 'link', 'bulletList', 'orderedList', 'undo', 'redo'])
                ->saveUploadedFileAttachmentsUsing(static fn () => abort(403))
                ->extraInputAttributes(['aria-label' => $label, 'aria-multiline' => 'true'])
                ->placeholder(match ($key) {
                    'facts' => 'Misalnya, rekening koran mencatat penerimaan uang muka pada 29 Desember 2023.',
                    'source_note' => 'Misalnya, rekening koran BCA Desember 2023, lampiran B-2 halaman 4.',
                    'assumptions' => 'Misalnya, barang diperkirakan diterima pada Januari 2024. Berita acara belum tersedia.',
                    'preliminary_conclusion' => 'Misalnya, selisih sementara dapat dijelaskan oleh perbedaan waktu pembayaran dan penyerahan barang.',
                    'client_explanation' => 'Misalnya, kami sudah menemukan pembayaran Desember dan perlu mencocokkannya dengan tanggal penerimaan barang.',
                    'client_needs' => 'Misalnya, minta berita acara serah terima dan konfirmasi tanggal penerimaan dari pelanggan.',
                });
        }

        return [Tabs::make('Isi poin')->contained(false)->tabs([
            Tab::make('Pertanyaan')->icon('heroicon-o-chat-bubble-left-ellipsis')->schema([
                TextInput::make('title')->label('Judul poin')->required()->rule('string')->maxLength(255)->autofocus()
                    ->placeholder('Misalnya, selisih peredaran usaha Desember 2023')
                    ->validationMessages(['required' => 'Isi judul poin.']),
                Textarea::make('djp_question')->label('Pertanyaan DJP')->required()->rows(3)->rule('string')->maxLength(15000)
                    ->placeholder('Misalnya, mengapa DPP pada SPT Masa PPN Desember berbeda dari penjualan di buku besar?')
                    ->validationMessages(['required' => 'Isi pertanyaan DJP.']),
                Grid::make(2)->schema([
                    Select::make('amount_type')->label('Jenis nilai')->options(CaseIssue::AMOUNTS)
                        ->placeholder('Pilih jenis nilai yang dipersoalkan')
                        ->native(false)->selectablePlaceholder(false)->required()->rule(Rule::in(array_keys(CaseIssue::AMOUNTS))),
                    TextInput::make('disputed_amount')->label('Nilai dipersoalkan')->prefix('Rp')
                        ->placeholder('2.140.000.000,00')->inputMode('decimal')->mask(RawJs::make(<<<'JS'
                            $money($input, ',', '.', 2)
                            JS))
                        ->formatStateUsing(static fn ($state) => $state === null || $state === '' ? null : str_replace('.', ',', $state))
                        ->regex('/^(?:\d{1,16}|\d{1,3}(?:\.\d{3}){1,4}|\d(?:\.\d{3}){5})(?:,\d{1,2})?$/')
                        ->validationMessages(['regex' => 'Gunakan format rupiah, misalnya 1.250.000,50.'])
                        ->dehydrateStateUsing(static fn ($state) => filled($state) ? str_replace(['.', ','], ['', '.'], $state) : null),
                ]),
            ]),
            Tab::make('Analisis')->icon('heroicon-o-pencil-square')->schema([
                View::make('livewire.projects.components.working-paper-analysis-editor')->schema($analysis),
            ]),
            Tab::make('Data pendukung')->icon('heroicon-o-table-cells')->schema([
                ViewField::make('supporting_table')->label('Tabel pendukung')
                    ->view('livewire.projects.components.working-paper-table-editor'),
            ]),
            Tab::make('Bukti')->icon('heroicon-o-paper-clip')->schema([
                Select::make('evidence')->label('Bukti yang mendukung poin ini')->multiple()->searchable()->native(false)
                    ->placeholder('Pilih bukti, misalnya B-2 · Rekening koran')->searchPrompt('Cari indeks atau nama bukti')
                    ->options(fn () => CaseEvidence::where('project_id', $this->project->id)
                        ->orderBy('id')->get(['id', 'index_code', 'name'])->mapWithKeys(fn ($file) => [$file->id => $file->index_code.' · '.$file->name])->all()),
                Select::make('source')->label('Tautkan dokumen yang sudah diterima')->native(false)->searchable()
                    ->placeholder('Pilih dokumen klien atau dokumen checklist')->searchPrompt('Cari nama dokumen, misalnya rekening koran')
                    ->options(fn () => $this->documentOptions())->rule('regex:/^(client|project):\d+$/'),
                FileUpload::make('attachment')->label('Unggah bukti kantor')->disk('local')->visibility('private')
                    ->storeFiles(false)->previewable(false)->maxSize(10240)
                    ->loadingIndicatorPosition('left')->uploadingMessage('Mengunggah berkas…')
                    ->placeholder('Tarik atau pilih berkas, misalnya PDF rekening koran')
                    ->helperText('PDF, gambar, dokumen, atau spreadsheet hingga 10 MB.'),
                Grid::make(3)->schema([
                    TextInput::make('proves')->label('Hal yang ditunjukkan bukti baru')->rule('string')->maxLength(3000)->columnSpan(['md' => 2])
                        ->placeholder('Misalnya, tanggal penerimaan uang muka dari pelanggan'),
                    TextInput::make('pages')->label('Jumlah halaman')->placeholder('Misalnya, 4')->inputMode('numeric')->rules(['nullable', 'integer', 'between:1,10000']),
                ]),
            ]),
        ])];
    }
}
