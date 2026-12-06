<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SopResource\Pages;
use App\Http\Middleware\UseIndonesianLocale;
use App\Models\ProjectStatus;
use App\Models\Sop;
use App\Models\WorkingPaper;
use App\Services\Projects\FinancialStatementsPaper;
use App\Support\Access\PathPermission;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Group;
use Filament\Forms\Components\Select;
use Filament\Forms\Get;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

class SopResource extends Resource
{
    protected static ?string $model = Sop::class;
    protected static string|array $routeMiddleware = [UseIndonesianLocale::class];
    protected static ?string $navigationGroup = 'Standard Operating Procedures';
    protected static ?string $navigationLabel = 'Prosedur Proyek';
    protected static ?string $navigationIcon = 'heroicon-o-document-chart-bar';
    protected static ?string $recordTitleAttribute = 'name';
    protected static ?string $modelLabel = 'SOP';
    protected static ?string $pluralModelLabel = 'Prosedur proyek';

    public static function shouldRegisterNavigation(): bool
    {
        return auth()->user()->can('sop.*');
    }

    public static function canAccess(): bool
    {
        return auth()->user()->can('sop.*');
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Group::make([
                Section::make('Identitas SOP')->id('identitas-sop')->icon('heroicon-o-document-text')
                    ->schema([TextInput::make('name')->label('Nama SOP')->required()->maxLength(255)
                        ->placeholder('Misalnya, Pemeriksaan SPT Tahunan')->unique(ignoreRecord: true)]),
                Section::make('Tahapan kerja')->id('tahapan-sop')->icon('heroicon-o-queue-list')
                    ->description('Susun tahapan sesuai urutan pelaksanaan. Tugas dan dokumen di setiap tahap akan disalin ke checklist proyek.')
                    ->schema([Repeater::make('steps')->hiddenLabel()->relationship()->orderColumn('order')
                        ->defaultItems(0)->collapsible()->collapsed()->reorderableWithButtons()
                        ->itemLabel(fn (array $state) => view('filament.forms.step-label', ['state' => $state]))
                        ->addActionLabel('Tambah tahap')->addActionAlignment('start')->extraAttributes(['class' => 'workflow-steps'])
                        ->schema([
                            TextInput::make('name')->label('Nama tahap')->placeholder('Misalnya, Pengumpulan data')
                                ->required()->maxLength(255)->live(onBlur: true)->columnSpanFull(),
                            self::stepItems('tasks', 'Tugas', 'title', 'Nama tugas', 'Misalnya, Periksa kelengkapan data', 'Tambah tugas'),
                            self::stepItems('requiredDocuments', 'Dokumen wajib', 'name', 'Nama dokumen', 'Misalnya, Rekening koran', 'Tambah dokumen'),
                        ])->columns(['xl' => 2])]),
                Section::make('Kertas kerja')->id('kertas-kerja-sop')->icon('heroicon-o-document-duplicate')
                    ->description('Pilih lembar yang akan disiapkan saat SOP ini dipakai pada proyek. Kosongkan jika proyek hanya memerlukan checklist.')
                    ->schema([
                        CheckboxList::make('working_paper_codes')->label('Jenis kertas kerja')->hiddenLabel()
                            ->options(collect(WorkingPaper::SHEETS)->map(fn (array $sheet) => $sheet['index'].' · '.$sheet['label'])->all())
                            ->columns(['md' => 2])->gridDirection('row')->live()
                            ->extraAttributes(['class' => 'sop-paper-options'])->rules(['array', 'max:'.count(WorkingPaper::SHEETS)])
                            ->nestedRecursiveRules(['string', 'distinct', Rule::in(array_keys(WorkingPaper::SHEETS))]),
                        Select::make('working_paper_framework')->label('Dasar penyusunan L-1')
                            ->options(array_combine(FinancialStatementsPaper::FRAMEWORKS, FinancialStatementsPaper::FRAMEWORKS))
                            ->placeholder('Pilih standar laporan keuangan')->native(false)
                            ->visible(fn (Get $get): bool => in_array('L', (array) $get('working_paper_codes'), true))
                            ->required()->in(FinancialStatementsPaper::FRAMEWORKS),
                    ]),
            ])->view('filament.forms.workflow-editor')->columnSpanFull(),
        ]);
    }

    private static function stepItems(string $relation, string $label, string $field, string $fieldLabel, string $placeholder, string $add): Repeater
    {
        return Repeater::make($relation)->label($label)->relationship()->defaultItems(0)
            ->extraAttributes(['class' => 'workflow-items workflow-name-items'])->addActionLabel($add)->addActionAlignment('start')
            ->schema([TextInput::make($field)->label($fieldLabel)->hiddenLabel()->placeholder($placeholder)->required()->maxLength(255)]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['latestProject' => fn ($projects) => $projects->select('projects.id', 'projects.sop_id', 'projects.name', 'projects.created_at')]))
            ->searchPlaceholder('Cari nama SOP')->emptyStateHeading('Belum ada SOP yang sesuai')
            ->recordUrl(null)->recordAction('preview')
            ->columns([
                Tables\Columns\TextColumn::make('name')->label('Nama SOP')->weight('semibold')->wrap()->searchable()->sortable()
                    ->description(fn (Sop $record): string => 'Dibuat '.$record->created_at->translatedFormat('d M Y')),
                Tables\Columns\TextColumn::make('steps_count')->label('Tahapan')->counts('steps')->numeric()->alignEnd()->sortable(),
                Tables\Columns\TextColumn::make('paper_count')->label('Kertas kerja')->alignEnd()->numeric()
                    ->getStateUsing(fn (Sop $record): int => count($record->workingPaperDefinitions())),
                Tables\Columns\TextColumn::make('projects_count')->label('Proyek')->counts('projects')->numeric()->alignEnd()->sortable(),
                Tables\Columns\TextColumn::make('latestProject.name')->label('Proyek terakhir')->wrap()->placeholder('Belum digunakan')
                    ->description(fn (Sop $record) => $record->latestProject?->created_at?->translatedFormat('d M Y')),
                Tables\Columns\TextColumn::make('updated_at')->label('Diperbarui')->dateTime('d M Y, H:i')->sortable()->toggleable(),
            ])
            ->defaultSort('sort_order')->reorderable('sort_order', fn (Pages\ListSops $livewire): bool =>
                $livewire->activeTab === 'semua' && blank($livewire->tableSearch) && blank($livewire->tableFilters['project_status']['values'] ?? []))
            ->reorderRecordsTriggerAction(fn (Tables\Actions\Action $action, bool $isReordering) => $action->button()
                ->label($isReordering ? 'Selesai mengurutkan' : 'Atur urutan')->tooltip('Urutan ini juga dipakai pada filter SOP di daftar proyek'))
            ->filters([
                Tables\Filters\SelectFilter::make('project_status')->label('Status proyek')->multiple()->searchable()
                    ->options(fn () => ProjectStatus::ordered()->pluck('label', 'key'))
                    ->query(fn (Builder $query, array $data): Builder => $query->when($data['values'] ?? [],
                        fn (Builder $q, array $values) => $q->whereHas('projects', fn (Builder $p) => $p->whereIn('status', $values)))),
            ])
            ->actions([
                Tables\Actions\Action::make('preview')->label('Pratinjau')->icon('heroicon-o-eye')->color('gray')
                    ->modalHeading(fn (Sop $record): string => $record->name)->slideOver()->modalWidth('2xl')
                    ->modalContent(fn (Sop $record) => view('filament.resources.sops.view', ['record' => $record->loadMissing('steps.tasks', 'steps.requiredDocuments')]))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Tutup')
                    ->extraModalFooterActions(fn (Sop $record): array => [
                        Tables\Actions\Action::make('useTemplate')->label('Buat proyek dari SOP')->icon('heroicon-m-plus')
                            ->visible(fn (): bool => ProjectResource::canCreate() && PathPermission::allows(auth()->user(), 'projects/create'))
                            ->url(ProjectResource::getUrl('create', ['sop' => $record->id])),
                    ]),
                Tables\Actions\EditAction::make()->label('Edit'),
            ])
            ->bulkActions([Tables\Actions\BulkActionGroup::make([Tables\Actions\DeleteBulkAction::make()])]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSops::route('/'),
            'create' => Pages\CreateSop::route('/create'),
            'edit' => Pages\EditSop::route('/{record}/edit'),
        ];
    }
}
