<?php

namespace App\Filament\Resources\ClientResource\RelationManagers;

use App\Models\Client;
use App\Models\Project;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Support\Str;
// use Guava\FilamentModalRelationManagers\Concerns\CanBeEmbeddedInModals;
use IbrahimBougaoua\FilaProgress\Infolists\Components\ProgressBarEntry;
use IbrahimBougaoua\FilaProgress\Tables\Columns\ProgressBar;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Repeater;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Model;
use Filament\Forms\Components\Wizard;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Facades\Blade;
use Filament\Forms\Components\FileUpload;

class ProgressRelationManager extends RelationManager
{
    protected static string $relationship = 'projects';

    protected static ?string $title = 'Proyek';

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Wizard::make([
                    Wizard\Step::make('Project Detail')
                        ->description('Set the Project Detail')
                        ->schema([
                            Forms\Components\TextInput::make('name')
                                ->required()
                                ->label('Project Name')
                                ->unique()
                                ->maxLength(255),
                            Select::make('client_id')
                                ->required()
                                ->searchable()
                                ->native(false)
                                ->label('Client')
                                ->options(Client::all()->pluck('name', 'id')),
                            Textarea::make('description')
                                ->columnSpanFull()
                        ])
                    ,
                    Wizard\Step::make('Step & Task')
                        ->description('Set the Project Step & Task')
                        ->schema([
                            Repeater::make('steps')
                                ->label('Project Step')
                                ->addActionLabel('Add New Step')
                                ->relationship()
                                ->schema([
                                    Forms\Components\TextInput::make('name')
                                        ->columnSpanFull(),
                                    Textarea::make('description')
                                        ->columnSpanFull(),
                                    Section::make('Tasks')
                                        ->description('Prevent abuse by limiting the number of requests per period')
                                        ->collapsed()
                                        ->schema([
                                            Repeater::make('tasks')
                                                ->label('Project Task')
                                                ->relationship('tasks')
                                                ->schema([
                                                    TextInput::make('title')->required(),
                                                    TextInput::make('description')->required(),
                                                ])
                                                ->itemLabel(fn(array $state): ?string => $state['title'] ?? null)
                                                ->addActionLabel('Add New Task')
                                                ->collapsed()
                                                ->columns(2),
                                        ]),
                                    Section::make('Required Documents')
                                        ->description('Prevent abuse by limiting the number of requests per period')
                                        ->collapsed()
                                        ->schema([
                                            Repeater::make('requiredDocuments')
                                                ->label('Required Documents')
                                                ->relationship('requiredDocuments')
                                                ->schema([
                                                    TextInput::make('name')->required(),
                                                    TextInput::make('description')->required(),
                                                ])
                                                ->itemLabel(fn(array $state): ?string => $state['name'] ?? null)
                                                ->addActionLabel('Add New Document')
                                                ->collapsed()
                                                ->columns(2)
                                    ])
                                ])
                                ->itemLabel(fn(array $state): ?string => $state['name'] ?? null)
                                ->collapsible()
                                ->orderColumn('order')
                                ->columnSpanFull(),

                        ]),
                ])
                    ->skippable()
                    ->submitAction(new HtmlString(Blade::render(<<<BLADE
                                <x-filament::button
                                    type="submit"
                                    size="sm"
                                >
                                    Submit
                                </x-filament::button>
                            BLADE)))
                    ->columnSpanFull(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->emptyStateHeading('Belum ada proyek')
            ->emptyStateDescription('Proyek untuk klien ini akan muncul di sini.')
            ->modifyQueryUsing(fn ($query) => $query->with('statusRecord'))
            ->recordTitleAttribute('status')
            ->columns([
                TextColumn::make('name')
                    ->label('Nama proyek'),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn ($record) => \App\Support\Ui\Tone::filamentColor($record->status_tone))
                    ->formatStateUsing(function ($state, $record) {
                        return $record->statusRecord?->label ?? __(Str::title((string) $state));
                    }),
                TextColumn::make('steps_count')->counts('steps')->badge()->label('Tahapan'),
                ProgressBar::make('bar')
                    ->label('Progres')
                    ->getStateUsing(function ($record) {
                        $total = $record->steps()->count();
                        $progress = $record->steps()->where('status', 'completed')->count();
                        return [
                            'total' => $total,
                            'progress' => $progress,
                        ];
                    })
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(fn () => \App\Models\ProjectStatus::ordered()->pluck('label', 'key')->toArray())
            ])
            ->headerActions([
                Tables\Actions\CreateAction::make()->label('Tambah proyek'),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->recordUrl(
                fn(Model $record): string => route('filament.admin.resources.projects.view', ['record' => $record]),
            )
            ->bulkActions([
            ]);
    }
}
