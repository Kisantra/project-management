<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SopLegalDocumentResource\Pages;
use App\Models\SopLegalDocument;
use Filament\Forms\Components\Group;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class SopLegalDocumentResource extends Resource
{
    protected static ?string $model = SopLegalDocument::class;

    protected static ?string $navigationIcon = 'heroicon-o-document-check';
    protected static ?string $navigationLabel = 'Dokumen Legal SOP';
    protected static ?string $modelLabel = 'dokumen legal SOP';
    protected static ?string $pluralModelLabel = 'Dokumen legal SOP';
    protected static ?string $recordTitleAttribute = 'name';
    protected static ?string $navigationGroup = 'Standard Operating Procedures';
    protected static ?int $navigationSort = 3;

    private const CLIENT_TYPES = ['Badan' => 'Badan', 'Pribadi' => 'Pribadi', 'Both' => 'Semua klien'];
    private const CATEGORIES = ['Dasar' => 'Dokumen dasar', 'PKP' => 'Khusus PKP', 'Pendukung' => 'Dokumen pendukung'];

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    public static function canAccess(): bool
    {
        return auth()->user()->can('sop-legal-documents.*');
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Group::make([
                Section::make('Identitas dokumen')->id('identitas-dokumen')->icon('heroicon-o-document-text')
                    ->schema([
                        TextInput::make('name')->label('Nama dokumen')->required()->maxLength(255)
                            ->placeholder('Misalnya, Akta Pendirian'),
                        Select::make('category')->label('Kategori')->options(self::CATEGORIES)->native(false)
                            ->required()->in(array_keys(self::CATEGORIES))->default('Dasar')->selectablePlaceholder(false),
                        Textarea::make('description')->label('Deskripsi')->rows(3)->maxLength(500)->columnSpanFull()
                            ->placeholder('Misalnya, salinan akta pendirian perusahaan yang dilegalisir notaris.'),
                    ])->columns(['lg' => 2]),
                Section::make('Ketentuan klien')->id('ketentuan-klien')->icon('heroicon-o-users')
                    ->schema([
                        ToggleButtons::make('client_type')->label('Berlaku untuk')->options(self::CLIENT_TYPES)
                            ->inline()->required()->in(array_keys(self::CLIENT_TYPES)),
                        Toggle::make('is_required')->label('Wajib dikumpulkan')->default(true)
                            ->helperText('Matikan jika dokumen ini opsional.'),
                    ])->columns(['lg' => 2]),
                Section::make('Tampilan checklist')->id('tampilan-checklist')->icon('heroicon-o-clipboard-document-list')
                    ->schema([
                        TextInput::make('order')->label('Urutan tampil')->integer()->required()->default(0)
                            ->extraFieldWrapperAttributes(['class' => 'legal-sop-order'])
                            ->placeholder('Misalnya, 1')->helperText('Angka terkecil tampil lebih dulu dalam kategori yang sama.'),
                        Toggle::make('is_active')->label('Aktif di checklist')->default(true)
                            ->helperText('Dokumen aktif muncul di checklist tipe klien yang dipilih.'),
                    ])->columns(['lg' => 2]),
            ])->view('filament.forms.workflow-editor')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->searchPlaceholder('Cari dokumen…')
            ->emptyStateIcon('heroicon-o-document-magnifying-glass')
            ->emptyStateHeading(fn (Pages\ListSopLegalDocuments $livewire): string =>
                $livewire->hasTableSearch() || $livewire->getTable()->getActiveFiltersCount()
                    ? 'Dokumen tidak ditemukan'
                    : match ($livewire->activeTab) {
                        'aktif' => 'Belum ada dokumen aktif',
                        'nonaktif' => 'Belum ada dokumen nonaktif',
                        default => 'Belum ada dokumen legal',
                    })
            ->columns([
                Tables\Columns\TextColumn::make('order')->label('Urutan')->sortable()->alignCenter(),
                Tables\Columns\TextColumn::make('name')->label('Nama dokumen')->weight('semibold')->wrap()
                    ->description(fn (SopLegalDocument $record) => Str::limit($record->description ?? '', 95))
                    ->searchable(['name', 'description'])->sortable(),
                Tables\Columns\TextColumn::make('client_type')->label('Cakupan')
                    ->formatStateUsing(fn (string $state): string => self::CLIENT_TYPES[$state] ?? $state)
                    ->description(fn (SopLegalDocument $record): string => self::CATEGORIES[$record->category] ?? $record->category),
                Tables\Columns\TextColumn::make('is_required')->label('Ketentuan')
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Wajib' : 'Opsional'),
                Tables\Columns\TextColumn::make('client_documents_count')->label('Unggahan')->alignEnd()->numeric()
                    ->counts(['clientDocuments' => fn (Builder $query) => $query->whereNotNull('file_path')->where('file_path', '!=', '')]),
                Tables\Columns\ToggleColumn::make('is_active')->label('Status')
                    ->view('filament.resources.sop-legal-documents.status')
                    ->disabled(fn (SopLegalDocument $record): bool => ! static::canEdit($record)),
            ])
            ->defaultSort('order')
            ->filters([
                Tables\Filters\SelectFilter::make('client_type')->label('Tipe klien')->options(self::CLIENT_TYPES)->native(false),
                Tables\Filters\SelectFilter::make('category')->label('Kategori')->options(self::CATEGORIES)->native(false),
                Tables\Filters\TernaryFilter::make('is_required')->label('Ketentuan')->native(false)
                    ->placeholder('Semua ketentuan')->trueLabel('Wajib')->falseLabel('Opsional'),
            ])
            ->filtersTriggerAction(fn (Tables\Actions\Action $action) => $action->button()->label('Filter')
                ->extraAttributes(fn (Table $table): array => ['data-filtered' => $table->getActiveFiltersCount() ? 'yes' : 'no']))
            ->actions([
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\EditAction::make()->label('Edit dokumen'),
                    Tables\Actions\DeleteAction::make()->label('Hapus dokumen'),
                ])->label('Opsi dokumen')->tooltip('Opsi dokumen')->icon('heroicon-m-ellipsis-horizontal'),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\BulkAction::make('activate')->label('Aktifkan')->icon('heroicon-o-check-circle')
                        ->color('success')->action(fn ($records) => $records->each->update(['is_active' => true]))
                        ->deselectRecordsAfterCompletion(),
                    Tables\Actions\BulkAction::make('deactivate')->label('Nonaktifkan')->icon('heroicon-o-minus-circle')
                        ->color('gray')->action(fn ($records) => $records->each->update(['is_active' => false]))
                        ->deselectRecordsAfterCompletion(),
                    Tables\Actions\DeleteBulkAction::make()->label('Hapus dokumen terpilih'),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSopLegalDocuments::route('/'),
            'create' => Pages\CreateSopLegalDocument::route('/create'),
            'edit' => Pages\EditSopLegalDocument::route('/{record}/edit'),
        ];
    }

    public static function getNavigationBadge(): ?string
    {
        return (string) static::getEloquentQuery()->active()->count();
    }
}
