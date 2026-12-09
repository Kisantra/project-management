<?php

namespace App\Filament\Resources;

use App\Filament\Resources\WorkspaceResource\Pages\ManageWorkspaces;
use App\Models\Department;
use App\Models\User;
use App\Models\Workspace;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Group;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class WorkspaceResource extends Resource
{
    protected static ?string $model = Workspace::class;
    protected static ?string $navigationGroup = 'Administration';
    protected static ?string $navigationIcon = 'heroicon-o-squares-2x2';
    protected static ?string $navigationLabel = 'Atur Workspace';
    protected static ?string $modelLabel = 'workspace';
    protected static ?string $pluralModelLabel = 'Workspace';
    protected static ?string $recordTitleAttribute = 'name';
    protected static bool $isGloballySearchable = false;

    public static function canViewAny(): bool
    {
        return auth()->user()?->canManageWorkspaces() ?? false;
    }

    public static function canCreate(): bool
    {
        return static::canViewAny();
    }

    public static function canEdit(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function canDelete(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Grid::make(['sm' => 3])->schema([
                FileUpload::make('avatar_path')->label('Foto profil')->avatar()
                    ->disk(Workspace::AVATAR_DISK)->visibility('private')
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(2048)->maxFiles(1)
                    ->getUploadedFileNameForStorageUsing(fn (TemporaryUploadedFile $file) => $file->hashName())
                    ->beforeStateDehydrated(function (FileUpload $component, ?Workspace $record) {
                        foreach ($component->getState() ?? [] as $file) {
                            if (is_string($file) && $file !== $record?->avatar_path) {
                                throw ValidationException::withMessages([$component->getStatePath() => 'Unggah foto untuk workspace ini.']);
                            }
                        }
                        $component->saveUploadedFiles();
                    })
                    ->helperText('JPG, PNG, WebP · Maks. 2 MB'),
                Group::make([
                    Select::make('department_id')->label('Departemen')->native(false)->required()
                        ->options(fn (?Workspace $record) => Department::whereNotIn('id', Workspace::query()
                            ->when($record, fn ($q) => $q->whereKeyNot($record->id))->select('department_id'))
                            ->orderBy('name')->pluck('name', 'id'))
                        ->searchable()->placeholder('Pilih departemen')->disabledOn('edit')
                        ->noSearchResultsMessage('Departemen yang tersedia tidak ditemukan.')
                        ->helperText(fn (Select $component) => $component->getOptions() === []
                            ? 'Semua departemen sudah memiliki workspace. Edit workspace yang ada, atau tambahkan departemen melalui Master Data.'
                            : null)
                        ->exists('departments', 'id')->unique(ignoreRecord: true)
                        ->live()->afterStateUpdated(function ($state, $get, $set) {
                            if ($state && blank($get('name'))) {
                                $set('name', Department::whereKey($state)->value('name'));
                            }
                        }),
                    TextInput::make('name')->label('Nama workspace')->required()->maxLength(255)
                        ->placeholder('Misalnya, Tax Audit'),
                ])->columnSpan(['sm' => 2]),
            ]),
            Select::make('members')->label('Anggota workspace')->multiple()->searchable(['name', 'email'])
                ->relationship('members', 'name', fn ($query) => $query->internalStaff()->orderBy('name'))
                ->getOptionLabelFromRecordUsing(fn (User $record) => $record->name.' · '.$record->email)
                ->preload()->placeholder('Pilih anggota atau cari lewat email')
                ->nestedRecursiveRules([Rule::exists('users', 'id')->where(fn ($q) => $q->whereIn('id', User::internalStaff()->select('id')))])
                ->helperText('Anggota dapat bergabung di beberapa workspace.')->columnSpanFull(),
            Select::make('hidden_menus')->label('Menu yang disembunyikan')->options(Workspace::MENUS)
                ->multiple()->searchable()->placeholder('Pilih menu')->nestedRecursiveRules([Rule::in(array_keys(Workspace::MENUS))])
                ->helperText('Menu lainnya mengikuti izin peran anggota.')->columnSpanFull(),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('name')->columns([
            Tables\Columns\TextColumn::make('name')->label('Workspace')->searchable()->sortable()
                ->view('filament.components.workspace-table-name'),
            Tables\Columns\TextColumn::make('department.name')->label('Departemen')->searchable(),
            Tables\Columns\TextColumn::make('members_count')->counts('members')->label('Anggota')->numeric()->alignEnd(),
            Tables\Columns\TextColumn::make('hidden_menus')->label('Menu tersembunyi')
                ->formatStateUsing(fn (string $state) => Workspace::MENUS[$state] ?? $state)
                ->badge()->color('gray')->limitList(2)->expandableLimitedList()->placeholder('Tidak ada'),
        ])->actions([
            Tables\Actions\EditAction::make()->label('Edit')->modalHeading('Edit workspace')->modalSubmitActionLabel('Simpan perubahan')
                ->modalCancelActionLabel('Batal')->modalWidth('2xl')->databaseTransaction()
                ->successRedirectUrl(fn () => static::getUrl()),
            Tables\Actions\DeleteAction::make()->label('Hapus')->modalHeading('Hapus workspace?')->modalSubmitActionLabel('Hapus workspace')->modalCancelActionLabel('Batal')
                ->modalDescription('Anggota akan kehilangan akses melalui workspace ini. Departemen dan proyeknya tetap tersimpan.')
                ->databaseTransaction()->successRedirectUrl(fn () => static::getUrl()),
        ])->emptyStateHeading('Belum ada workspace')->emptyStateDescription('Buat workspace untuk departemen pertama.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageWorkspaces::route('/')];
    }
}
