<?php

namespace App\Filament\Resources;

use App\Filament\Resources\DepartmentResource\Pages;
use App\Filament\Resources\DepartmentResource\RelationManagers\UsersRelationManager;
use App\Models\Department;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Infolists\Components\Section as InfoSection;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Actions\ActionGroup;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class DepartmentResource extends Resource
{
    protected static ?string $model = Department::class;

    protected static ?string $navigationIcon = 'heroicon-o-building-office-2';

    protected static ?string $navigationGroup = 'Master Data';

    protected static ?string $navigationLabel = 'Departemen';

    protected static ?string $modelLabel = 'Departemen';

    protected static ?string $pluralModelLabel = 'Departemen';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 1;

    public static function shouldRegisterNavigation(): bool
    {
        return auth()->user()?->hasRole(['super-admin', 'direktur']) ?? false;
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->hasRole(['super-admin', 'direktur']) ?? false;
    }

    public static function canDelete(Model $record): bool
    {
        return $record->workspace_key === null && ! $record->workspace()->exists() && parent::canDelete($record);
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Informasi Departemen')
                ->schema([
                    Forms\Components\TextInput::make('name')
                        ->label('Nama Departemen')
                        ->disabled(fn (?Department $record) => $record?->workspace_key !== null)
                        ->required()
                        ->maxLength(255)
                        ->unique(ignoreRecord: true)
                        ->placeholder('Contoh: Finance, Tax, HR...')
                        ->columnSpanFull(),
                ]),
        ]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            InfoSection::make('Informasi Departemen')
                ->schema([
                    TextEntry::make('name')
                        ->label('Nama Departemen')
                        ->icon('heroicon-o-building-office-2')
                        ->weight('bold'),

                    TextEntry::make('users_count')
                        ->label('Jumlah Anggota')
                        ->state(fn ($record) => $record->users()->count())
                        ->badge()
                        ->color('primary')
                        ->icon('heroicon-o-users'),

                    TextEntry::make('created_at')
                        ->label('Dibuat')
                        ->dateTime('d M Y H:i'),

                    TextEntry::make('updated_at')
                        ->label('Diperbarui')
                        ->dateTime('d M Y H:i'),
                ])
                ->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('Nama Departemen')
                    ->searchable()
                    ->sortable()
                    ->weight('semibold')
                    ->icon('heroicon-o-building-office-2')
                    ->iconColor('primary')
                    ->description(fn (Department $record) => 'ID: #'.$record->id)
                    ->wrap(),

                Tables\Columns\TextColumn::make('users_count')
                    ->label('Jumlah Anggota')
                    ->counts('users')
                    ->badge()
                    ->color(fn (int $state): string => match (true) {
                        $state === 0 => 'gray',
                        $state <= 3  => 'warning',
                        $state <= 10 => 'success',
                        default      => 'primary',
                    })
                    ->icon('heroicon-o-users')
                    ->sortable()
                    ->alignCenter(),

                Tables\Columns\TextColumn::make('created_at')
                    ->label('Dibuat')
                    ->dateTime('d M Y')
                    ->sortable()
                    ->icon('heroicon-o-calendar')
                    ->color('gray')
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('updated_at')
                    ->label('Terakhir Diperbarui')
                    ->since()
                    ->sortable()
                    ->icon('heroicon-o-clock')
                    ->color('gray')
                    ->toggleable(),
            ])
            ->actions([
                ActionGroup::make([
                    Tables\Actions\ViewAction::make()
                        ->label('Lihat Detail')
                        ->icon('heroicon-o-eye'),

                    Tables\Actions\EditAction::make()
                        ->label('Edit')
                        ->icon('heroicon-o-pencil-square'),

                    Tables\Actions\DeleteAction::make()
                        ->label('Hapus')
                        ->icon('heroicon-o-trash')
                        ->requiresConfirmation()
                        ->modalHeading('Hapus Departemen')
                        ->modalDescription(fn ($record) => $record->users()->count() > 0
                            ? "Departemen \"{$record->name}\" memiliki {$record->users()->count()} anggota. Semua anggota akan kehilangan asosiasi departemennya."
                            : "Apakah Anda yakin ingin menghapus departemen \"{$record->name}\"?"
                        )
                        ->modalSubmitActionLabel('Ya, Hapus'),
                ])
                ->tooltip('Aksi')
                ->icon('heroicon-m-ellipsis-vertical'),
            ])
            ->checkIfRecordIsSelectableUsing(fn (Department $record) => static::canDelete($record))
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make()
                        ->label('Hapus Terpilih')
                        ->requiresConfirmation(),
                ]),
            ])
            ->emptyStateIcon('heroicon-o-building-office-2')
            ->emptyStateHeading('Belum ada departemen')
            ->emptyStateDescription('Buat departemen pertama untuk mulai mengorganisir tim Anda.')
            ->emptyStateActions([
                Tables\Actions\CreateAction::make()
                    ->label('Tambah Departemen')
                    ->icon('heroicon-o-plus'),
            ])
            ->defaultSort('name')
            ->striped()
            ->paginated([10, 25, 50]);
    }

    public static function getRelations(): array
    {
        return [
            UsersRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListDepartments::route('/'),
            'create' => Pages\CreateDepartment::route('/create'),
            'view' => Pages\ViewDepartment::route('/{record}'),
            'edit' => Pages\EditDepartment::route('/{record}/edit'),
        ];
    }

    public static function getNavigationBadge(): ?string
    {
        return static::getModel()::count();
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['name'];
    }
}
