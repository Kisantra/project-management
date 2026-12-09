<?php

namespace App\Filament\Resources;
use App\Support\Access\WorkspaceNotification;
use Closure;
use App\Filament\Resources\ProjectResource\Pages;
use App\Filament\Resources\ProjectResource\RelationManagers;
use App\Filament\Resources\ProjectResource\RelationManagers\ClientRelationManager;
use App\Filament\Resources\ProjectResource\RelationManagers\StepsRelationManager;
use App\Http\Middleware\EnsureProjectWorkspace;
use App\Support\Access\PathPermission;
use App\Models\Project;
use App\Models\Client;
use App\Models\User;
use App\Models\Sop;
use App\Services\Projects\WorkingPaperSetup;
use Malzariey\FilamentDaterangepickerFilter\Filters\DateRangeFilter;
use Filament\Tables\Columns\TextColumn\TextColumnSize;
use Filament\Support\Enums\Alignment;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Forms\Components\DatePicker;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Str;
use IbrahimBougaoua\FilaProgress\Tables\Columns\ProgressBar;
use Filament\Tables\Filters\SelectFilter;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Infolists\Components\Section;
use Filament\Forms\Components\Section as FormSection;
use Filament\Tables\Actions\Action;
use Filament\Infolists\Components\TextEntry;
use Filament\Support\Enums\FontWeight;
use IbrahimBougaoua\FilaProgress\Infolists\Components\ProgressBarEntry;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\FileUpload;
use Guava\FilamentModalRelationManagers\Actions\Table\RelationManagerAction;
use Filament\Actions\CreateAction;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Contracts\Support\Htmlable;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Swis\Filament\Activitylog\Tables\Actions\ActivitylogAction;
use App\Exports\ProjectMultiSheetExport;
use Maatwebsite\Excel\Facades\Excel;
use App\Models\ProjectNote;

class ProjectResource extends Resource
{
    protected static ?string $model = Project::class;

    protected static ?string $navigationGroup = 'Project Management';
    protected static ?string $navigationIcon = 'heroicon-o-clipboard';
    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'name';

    protected static string|array $routeMiddleware = [EnsureProjectWorkspace::class];

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->readableByStaff(auth()->user());
    }

    public static function resolveRecordRouteBinding(int|string $key): ?Model
    {
        // Edit-only grants are checked by the target page after resolving its record.
        return app(static::getModel())->resolveRouteBindingQuery(parent::getEloquentQuery()->inStaffWorkspace(auth()->user()),
            $key, static::getRecordRouteKeyName())->first();
    }

    public static function canView(Model $record): bool
    {
        $user = auth()->user();

        return $record->isReadableBy($user) && parent::canView($record);
    }

    public static function canEdit(Model $record): bool
    {
        $user = auth()->user();

        return $record->isInStaffWorkspace($user)
            && PathPermission::allows($user, 'projects/'.$record->getKey().'/edit')
            && parent::canEdit($record);
    }

    public static function canCreate(): bool
    {
        $user = auth()->user();

        return $user?->canOwnNewProject() && PathPermission::allows($user, 'projects/create')
            && parent::canCreate();
    }

    public static function canDelete(Model $record): bool
    {
        return static::canEdit($record) && parent::canDelete($record);
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Group::make([
                FormSection::make('Detail proyek')->id('detail-proyek')->icon('heroicon-o-briefcase')
                    ->columns(2)->schema([
                        static::projectNameField(), static::projectClientField()->columnSpan(1),
                        static::projectDepartmentField()->columnSpan(1),
                        Forms\Components\Grid::make(3)->schema([
                            static::projectTypeField(), static::projectPriorityField(), static::projectDueDateField(),
                        ]),
                        static::projectDescriptionField(),
                    ]),
                FormSection::make('SOP dan checklist')->id('checklist-proyek')->icon('heroicon-o-queue-list')
                    ->description('Pilih SOP untuk mengisi checklist, atau tambahkan tahapan sendiri.')
                    ->schema([static::projectSopField(preserveChecklist: true), static::projectPaperYearField(whenAssigned: true), static::projectStepsRepeater()]),
                FormSection::make('Tim proyek')->id('tim-proyek')->icon('heroicon-o-user-group')
                    ->description(fn (string $operation) => $operation === 'create'
                        ? 'Direktur dan super-admin otomatis menjadi anggota saat proyek dibuat.' : null)
                    ->schema([static::projectPicField()->columnSpanFull(), static::projectMembersRepeater()]),
            ])->view('filament.forms.workflow-editor')->columnSpanFull(),
        ]);
    }

    // Field form proyek dipakai bersama oleh form ini dan pemrosesan Klien
    // Masuk (ClientIntakeResource\Pages\ProsesClientIntake). Ubah di sini
    // supaya membuat proyek dari kedua jalur tetap sama.

    /**
     * Field "Project Details" setelah nama dan klien.
     *
     * @param  Closure|null  $clientUsers  lihat projectPicField()
     */
    public static function projectDetailFields(?Closure $clientUsers = null): array
    {
        return [
            static::projectPicField($clientUsers),
            static::projectDepartmentField(),
            static::projectTypeField(),
            static::projectPriorityField(),
            static::projectSopField(),
            static::projectPaperYearField(),
            static::projectDueDateField(),
            static::projectDescriptionField(),
        ];
    }

    public static function projectNameField(): Forms\Components\TextInput
    {
        return Forms\Components\TextInput::make('name')
            ->required()
            ->label('Nama proyek')->placeholder('Misalnya, Penyusunan SPT Tahunan 2026')
            ->maxLength(255)
            ->columnSpanFull();
    }

    /** Pilih klien, dengan opsi membuat klien baru langsung dari form. */
    public static function projectClientField(): Select
    {
        return Select::make('client_id')
            ->required()
            ->label('Klien')->placeholder('Cari nama klien')
            ->searchable()
            ->getSearchResultsUsing(fn (string $search) => Client::query()->where('status', '!=', 'Inactive')
                ->where('name', 'like', '%'.$search.'%')->orderBy('name')->limit(50)->pluck('name', 'id')->all())
            ->options(fn () => Client::query()->where('status', '!=', 'Inactive')->orderBy('name')->limit(50)->pluck('name', 'id'))
            ->getOptionLabelUsing(fn ($value) => Client::find($value)?->name)
            ->live()
            ->afterStateUpdated(function ($state, Forms\Set $set) {
                // Reset PIC when client changes
                $set('pic_id', null);
            })
            ->native(false)
            ->columnSpan(2)
            ->createOptionForm([
                Forms\Components\TextInput::make('name')
                    ->label('Nama klien')
                    ->required()
                    ->maxLength(255)
                    ->placeholder('Masukkan nama klien baru')
            ])
            ->createOptionUsing(function (array $data): int {
                // Create client
                $client = Client::create([
                    'name' => $data['name'],
                    'status' => 'Active', // Set default status
                ]);

                // Automatically assign current user to this client
                \App\Models\UserClient::create([
                    'user_id' => auth()->id(),
                    'client_id' => $client->id,
                ]);

                // Send notification to user
                \Filament\Notifications\Notification::make()
                    ->title('Klien berhasil dibuat')
                    ->body("Klien '{$client->name}' berhasil dibuat dan Anda telah ditugaskan sebagai anggota tim.")
                    ->success()
                    ->send();

                return $client->id;
            });
    }

    public static function projectDepartmentField(): Select
    {
        return Select::make('department_id')
            ->label('Departemen')
            ->options(fn () => \App\Models\Department::forProjectReader(auth()->user())->pluck('name', 'id'))
            ->default(fn () => auth()->user()?->activeWorkspace()?->department_id)
            ->disabled()
            ->native(false)
            ->placeholder('Pilih workspace terlebih dahulu')
            ->helperText('Departemen proyek mengikuti workspace aktif.')
            ->columnSpan(2);
    }

    public static function projectTypeField(): Select
    {
        return Select::make('type')
            ->label('Jenis proyek')->placeholder('Pilih jenis proyek')->native(false)
            ->options([
                'single' => 'Sekali jalan',
                'monthly' => 'Bulanan',
                'yearly' => 'Tahunan',
            ])
            ->required();
    }

    public static function projectPriorityField(): Select
    {
        return Select::make('priority')
            ->label('Prioritas')->default('normal')
            ->options([
                'urgent' => 'Mendesak',
                'normal' => 'Normal',
                'low' => 'Rendah',
            ])
            ->required()
            ->native(false);
    }

    /** Memilih SOP mengisi repeater "steps" (tahapan, tugas, dokumen wajib) dari templat SOP. */
    public static function projectSopField(bool $preserveChecklist = false): Select
    {
        $select = Select::make('sop_id')->label('SOP proyek')->placeholder('Pilih SOP')
            ->options(fn () => Sop::ordered()->pluck('name', 'id'))->searchable()->live()->native(false)
            ->afterStateUpdated(function ($state, Forms\Get $get, Forms\Set $set) use ($preserveChecklist): void {
                if ($preserveChecklist && filled($get('steps'))) {
                    return;
                }
                $set('steps', $state ? Sop::findOrFail($state)->projectChecklist() : []);
            });

        if ($preserveChecklist) {
            $select->helperText(fn (Forms\Get $get) => filled($get('steps'))
                ? 'Mengubah pilihan SOP mempertahankan checklist yang sudah terisi.' : null)
                ->hintAction(Forms\Components\Actions\Action::make('previewTemplate')
                    ->label('Lihat isi SOP')->icon('heroicon-o-eye')->visible(fn (Forms\Get $get) => filled($get('sop_id')))
                    ->modalHeading(fn (Forms\Get $get) => Sop::findOrFail($get('sop_id'))->name)
                    ->modalContent(fn (Forms\Get $get) => view('filament.resources.sops.view', [
                        'record' => Sop::with('steps.tasks', 'steps.requiredDocuments')->findOrFail($get('sop_id')),
                    ]))->slideOver()->modalWidth('2xl')->modalSubmitAction(false)->modalCancelActionLabel('Tutup'))
                ->hintAction(Forms\Components\Actions\Action::make('replaceChecklist')
                    ->label('Ganti checklist')->icon('heroicon-o-arrow-path')
                    ->visible(fn (Forms\Get $get) => filled($get('sop_id')) && filled($get('steps')))
                    ->requiresConfirmation()->modalHeading('Ganti seluruh checklist dengan isi SOP?')
                    ->modalDescription('Saat proyek disimpan, tahapan lama beserta tugas, progres, dan dokumen terkait akan diganti. Pilih Batal untuk mempertahankan checklist.')
                    ->modalSubmitActionLabel('Ganti checklist')->modalCancelActionLabel('Batal')
                    ->action(fn (Forms\Get $get, Forms\Set $set) => $set('steps', Sop::findOrFail($get('sop_id'))->projectChecklist())));
        }

        return $select;
    }

    public static function projectPaperYearField(bool $whenAssigned = false): TextInput
    {
        $templates = [];
        $sheets = static function (Forms\Get $get) use (&$templates): array {
            $id = $get('sop_id');
            if (! is_numeric($id)) {
                return [];
            }
            return $templates[$id] ??= Sop::find($id)?->workingPaperDefinitions() ?? [];
        };

        return TextInput::make('working_paper_year')->label('Tahun pajak kertas kerja')->integer()
            ->minValue(1900)->maxValue(2199)->required()->default(fn () => now()->year)
            ->afterStateHydrated(static function (TextInput $component, $state, ?Model $record) {
                if (blank($state)) {
                    $year = $record instanceof Project ? $record->workingPapers()->orderBy('index_code')->value('tax_year') : null;
                    $component->state($year ?? now()->year);
                }
            })
            ->visible(fn (Forms\Get $get, ?Model $record): bool =>
                (! $whenAssigned || ! ($record instanceof Project) || (string) $record->sop_id !== (string) $get('sop_id')) && (bool) $sheets($get))
            ->helperText(fn (Forms\Get $get) => 'Kertas kerja dari SOP: '.collect($sheets($get))
                ->map(fn (array $sheet) => $sheet['index'].' '.$sheet['label'])->implode(', ').'. Tahun ini berlaku untuk lembar baru.')
            ->columnSpanFull();
    }

    public static function projectDueDateField(): DatePicker
    {
        return DatePicker::make('due_date')->label('Tenggat')->placeholder('Pilih tanggal')
            ->required()->date()->displayFormat('d M Y')->native(false);
    }

    public static function projectDescriptionField(): Forms\Components\RichEditor
    {
        return Forms\Components\RichEditor::make('description')->label('Brief proyek')
            ->placeholder('Tuliskan tujuan, ruang lingkup, atau catatan untuk tim.')->columnSpanFull();
    }

    /** Tahapan proyek beserta tugas dan dokumen wajibnya (disimpan lewat relasi). */
    public static function projectStepsRepeater(): Repeater
    {
        return Repeater::make('steps')->label('Tahapan proyek')->relationship()->orderColumn('order')
            ->defaultItems(0)->collapsed()->reorderableWithButtons()->extraAttributes(['class' => 'workflow-steps'])
            ->itemLabel(fn (array $state) => view('filament.forms.step-label', ['state' => $state]))
            ->addActionLabel('Tambah tahap')->addActionAlignment('start')->columnSpanFull()
            ->schema([
                TextInput::make('name')->label('Nama tahap')->placeholder('Misalnya, Verifikasi dokumen')
                    ->required()->maxLength(255)->live(onBlur: true),
                static::checklistDescription('Keterangan tahap'),
                static::projectChecklistItems('tasks', 'Tugas', 'title', 'Nama tugas', 'Tambah tugas'),
                static::projectChecklistItems('requiredDocuments', 'Dokumen wajib', 'name', 'Nama dokumen', 'Tambah dokumen'),
            ]);
    }

    private static function projectChecklistItems(string $relation, string $label, string $field, string $name, string $add): Repeater
    {
        return Repeater::make($relation)->relationship()->label($label)->defaultItems(0)->collapsed()
            ->extraAttributes(['class' => 'workflow-items'])->itemLabel(fn (array $state) => ($state[$field] ?? '') ?: $name)
            ->addActionLabel($add)->addActionAlignment('start')->schema([
                TextInput::make($field)->label($name)->placeholder($field === 'title' ? 'Misalnya, Cocokkan angka SPT' : 'Misalnya, SPT terakhir')
                    ->required()->maxLength(255)->live(onBlur: true),
                static::checklistDescription('Keterangan'),
            ]);
    }

    private static function checklistDescription(string $label): Forms\Components\RichEditor
    {
        return Forms\Components\RichEditor::make('description')->label($label)->placeholder('Tambahkan keterangan bila diperlukan')
            ->toolbarButtons(['bold', 'italic', 'bulletList', 'orderedList', 'link', 'undo', 'redo']);
    }

    /**
     * Pengguna yang terhubung ke klien lewat user_clients. Dipakai sebagai
     * sumber pilihan PIC dan anggota proyek.
     */
    public static function usersOfClient(mixed $clientId): ?Builder
    {
        if (blank($clientId)) {
            return null;
        }

        return User::whereHas('userClients', function ($query) use ($clientId) {
            $query->where('client_id', $clientId);
        });
    }

    /**
     * @param  Closure|null  $clientUsers  mengembalikan query pengguna klien (atau null bila klien
     *                                      belum dipilih); bawaan: dari field client_id di form ini.
     */
    public static function projectPicField(?Closure $clientUsers = null): Select
    {
        $clientUsers ??= fn (Forms\Get $get) => static::usersOfClient($get('client_id'));

        return Select::make('pic_id')
            ->label('Penanggung jawab (PIC)')->placeholder('Pilih penanggung jawab')
            ->options(function (Select $component) use ($clientUsers) {
                $users = $component->evaluate($clientUsers);

                if (! $users) {
                    return [];
                }

                // FILTER: hanya user aktif dengan role tertentu
                return $users
                    ->where('status', 'active')
                    ->whereHas('roles', function ($query) {
                        $query->whereIn('name', ['project-manager', 'direktur', 'super-admin']);
                    })
                    ->pluck('name', 'id');
            })
            ->searchable()
            ->live()
            ->native(false)
            ->helperText(function (Select $component) use ($clientUsers) {
                return $component->evaluate($clientUsers)
                    ? 'PIC dipilih dari manajer proyek, direktur, atau super-admin yang terhubung ke klien.'
                    : 'Pilih klien terlebih dahulu.';
            })
            ->columnSpan(2);
    }

    /** @param  Closure|null  $clientUsers  lihat projectPicField() */
    public static function projectMembersRepeater(?Closure $clientUsers = null): Repeater
    {
        $clientUsers ??= fn (Forms\Get $get) => static::usersOfClient($get('../../client_id'));

        return Repeater::make('userProject')
            ->label('Anggota tim')->defaultItems(0)->addActionAlignment('start')
            ->extraAttributes(['class' => 'workflow-items workflow-name-items'])->relationship()
            ->schema([
                Select::make('user_id')
                    ->label('Anggota')->hiddenLabel()->placeholder('Cari anggota tim')
                    ->getOptionLabelUsing(fn ($value) => User::find($value)?->name)
                    ->options(function (Select $component) use ($clientUsers) {
                        $users = $component->evaluate($clientUsers);

                        if (! $users) {
                            return [];
                        }

                        return $users
                            ->whereDoesntHave('roles', function ($query) {
                                $query->where('name', 'direktur');
                            })
                            ->where('status', 'active')
                            ->pluck('name', 'id');
                    })
                    ->live()
                    ->required()
                    ->searchable()
                    ->distinct()
                    ->native(false)
                    ->helperText(function (Select $component) use ($clientUsers) {
                        return $component->evaluate($clientUsers)
                            ? null
                            : 'Pilih klien terlebih dahulu.';
                    })
                    ->disableOptionsWhenSelectedInSiblingRepeaterItems(),
            ])
            ->addActionLabel('Tambah anggota')
            ->columnSpanFull();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->query(fn () => static::getEloquentQuery()->with([
                'client', 'statusRecord', 'pic',
                'steps' => fn ($query) => $query->select('id', 'project_id', 'name', 'status', 'order')->orderBy('order'),
                'steps.tasks:id,project_step_id,title,status',
                'steps.requiredDocuments:id,project_step_id,name,status',
            ]))
            ->columns([
                Tables\Columns\TextColumn::make('index')
                    ->label('No. ')
                    ->rowIndex()
                    ->sortable(false),

                // Client Information
                Tables\Columns\TextColumn::make('client.name')
                    ->label('Nama Klien')
                    ->badge()
                    ->color('gray')
                    ->searchable()
                    ->numeric()
                    ->sortable(),

                // Project Information
                Tables\Columns\TextColumn::make('name')
                    ->label('Nama Proyek')
                    ->weight(FontWeight::Bold)
                    ->searchable(),

                // Person in Charge
                Tables\Columns\TextColumn::make('pic.name')
                    ->label('PIC')
                    ->badge()
                    ->color('info')
                    ->searchable()
                    ->sortable()
                    ->placeholder('PIC Belum Ditugaskan')
                    ->tooltip(fn($record) => $record->pic ? "Person in Charge: {$record->pic->name}" : 'No PIC assigned'),

                // Project Status — category-driven color and label so the
                // table works for user-created statuses.
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(fn ($record) => \App\Support\Ui\Tone::filamentColor($record->status_tone))
                    ->sortable()
                    ->formatStateUsing(function ($state, $record) {
                        return $record->statusRecord?->label
                            ?? Str::title(str_replace('_', ' ', (string) $state));
                    }),

                Tables\Columns\TextColumn::make('priority')
                    ->badge()
                    ->color(fn(string $state): string => match ($state) {
                        'urgent' => 'danger',
                        'normal' => 'warning',
                        'low' => 'success',
                        default => 'gray',
                    })
                    ->icon(fn(string $state): string => match ($state) {
                        'urgent' => 'heroicon-m-fire',
                        'normal' => 'heroicon-m-arrow-trending-up',
                        'low' => 'heroicon-m-arrow-trending-down',
                        default => 'heroicon-m-minus',
                    })
                    ->sortable()
                    ->searchable()
                    ->formatStateUsing(fn(string $state): string => __(Str::title($state)))
                    ->alignCenter()
                    ->tooltip(function (string $state): string {
                        return match ($state) {
                            'urgent' => 'High priority - requires immediate attention',
                            'normal' => 'Standard priority - handle in regular workflow',
                            'low' => 'Low priority - handle when resources available',
                            default => 'Priority not set',
                        };
                    }),

                // SOP Name
                Tables\Columns\TextColumn::make('sop.name')
                    ->label('SOP')
                    ->badge()
                    ->color(fn(string $state): string => match ($state) {
                        'Lapor SPT Tahunan Nihil' => 'gray',
                        default => 'gray',
                    })
                    ->searchable()
                    ->sortable()
                    ->placeholder('No SOP')
                    ->toggleable(),

                // Progress Bar
                ProgressBar::make('bar')
                    ->label('Progress')
                    ->getStateUsing(function ($record) {
                        // Get all steps for the project
                        $steps = $record->steps;

                        // Initialize counters for total and completed items
                        $totalItems = 0;
                        $completedItems = 0;

                        foreach ($steps as $step) {
                            // Count step itself
                            $totalItems++;
                            if ($step->status === 'completed') {
                                $completedItems++;
                            }

                            // Count and check tasks
                            $tasks = $step->tasks;
                            $totalItems += $tasks->count();
                            $completedItems += $tasks->where('status', 'completed')->count();

                            // Count and check required documents
                            $documents = $step->requiredDocuments;
                            $totalItems += $documents->count();
                            $completedItems += $documents->where('status', 'approved')->count();
                        }

                        return [
                            'total' => $totalItems ?: 1, // Prevent division by zero
                            'progress' => $completedItems,
                        ];
                    }),

                // Timestamps
                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                // Notes indicator
                Tables\Columns\IconColumn::make('notes_indicator')
                    ->label('')
                    ->icon(fn(Project $record): string => $record->notes()->exists() ? 'heroicon-s-chat-bubble-bottom-center-text' : '')
                    ->color(fn(Project $record): string => match (optional($record->notes()->latest()->first())->type) {
                        'blocker' => 'danger',
                        'important' => 'warning',
                        default => 'info',
                    })
                    ->tooltip(
                        fn(Project $record): ?string => $record->notes()->exists()
                        ? $record->notes()->count() . ' note(s) — Latest: ' . optional($record->notes()->latest()->first())->created_at?->diffForHumans()
                        : null
                    )
                    ->alignCenter()
                    ->sortable(false)
                    ->getStateUsing(fn(Project $record) => $record->notes()->exists()),
            ])
            // Filters
            ->filters([
                SelectFilter::make('status')
                    ->multiple()
                    ->options(fn () => \App\Models\ProjectStatus::ordered()->pluck('label', 'key')->toArray())
                    ->default(['draft', 'in_progress']),



                SelectFilter::make('pic_id')
                    ->label('Person in Charge')
                    ->options(fn () =>
                        User::where('status', 'active')
                            ->whereHas('roles', fn ($q) => $q->whereIn('name', ['project-manager', 'direktur', 'super-admin']))
                            ->pluck('name', 'id')
                    )
                    ->searchable()
                    ->preload(),
                SelectFilter::make('client_status')
                    ->label('Client Status')
                    ->query(function (Builder $query, array $data): Builder {
                        if (empty($data['values'])) {
                            return $query;
                        }

                        return $query->whereHas('client', function (Builder $query) use ($data) {
                            $query->whereIn('status', $data['values']);
                        });
                    })
                    ->options([
                        'Active' => 'Active',
                        'Inactive' => 'Inactive',
                    ])
                    ->multiple()
                    ->default(['Active']) // Default hanya tampilkan client dengan status Active
                    ->preload(),

                SelectFilter::make('client_id')
                    ->label('Client')
                    ->options(fn () => Client::whereIn('id', static::getEloquentQuery()->select('client_id'))->pluck('name', 'id'))
                    ->searchable()
                    ->preload()
                    ->query(function (Builder $query, array $data): Builder {
                        if (empty($data['value'])) {
                            return $query;
                        }

                        // Explicitly use projects.client_id to avoid ambiguity
                        return $query->where('projects.client_id', $data['value']);
                    }),

                DateRangeFilter::make('due_date'),
            ])
            // Row Actions
            ->actions([
                // Combined Notes action — history at top, add-note form at bottom
                Tables\Actions\Action::make('notes')
                    ->label('Notes')
                    ->icon('heroicon-o-chat-bubble-left-right')
                    ->color('info')
                    ->badge(fn(Project $record): ?string => ($count = $record->notes()->count()) ? (string) $count : null)
                    ->badgeColor('info')
                    ->slideOver()
                    ->modalWidth('2xl')
                    ->modalHeading(fn(Project $record) => 'Notes — ' . $record->name)
                    ->modalContent(function (Project $record) {
                        $notes = $record->notes()->with('user')->get();
                        return view('filament.modals.projects.project-notes', [
                            'notes' => $notes,
                            'project' => $record,
                        ]);
                    })
                    ->form([
                        Forms\Components\Select::make('type')
                            ->label('Note Type')
                            ->options([
                                'general' => '💬 Umum',
                                'important' => '⚠️ Penting',
                                'blocker' => '🚫 Penghambat',
                            ])
                            ->default('general')
                            ->required()
                            ->native(false),
                        Forms\Components\Textarea::make('content')
                            ->label('New Note')
                            ->placeholder('Write your note here...')
                            ->required()
                            ->minLength(3)
                            ->maxLength(2000)
                            ->rows(3)
                            ->columnSpanFull(),
                    ])
                    ->action(function (Project $record, array $data): void {
                        abort_unless(static::canEdit($record), 403);
                        ProjectNote::create([
                            'project_id' => $record->id,
                            'user_id' => auth()->id(),
                            'content' => $data['content'],
                            'type' => $data['type'],
                        ]);

                        Notification::make()
                            ->title('Note Added')
                            ->body('Your note has been saved.')
                            ->success()
                            ->send();
                    })
                    ->modalSubmitActionLabel('Add Note')
                    ->modalCancelActionLabel('Close'),
            ])

            ->recordUrl(
                fn(Project $record): string =>
                static::getUrl('view', ['record' => $record])
            )
            ->defaultSort('status', 'asc')
            ->groups([
                'client.name',
                'pic.name', // Add PIC grouping option
            ])
            ->deferLoading()
            // Bulk Actions
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\BulkAction::make('bulk_assign_pic')
                        ->label('Assign PIC to Projects')
                        ->icon('heroicon-o-user-plus')
                        ->color('info')
                        ->form([
                            Select::make('pic_id')
                                ->label('Select Person in Charge (PIC)')
                                ->options(fn () =>
                                    User::where('status', 'active')
                                        ->whereHas('roles', fn ($q) => $q->whereIn('name', ['project-manager', 'direktur', 'super-admin']))
                                        ->pluck('name', 'id')
                                )
                                ->searchable()
                                ->required()
                                ->native(false)
                                ->helperText('Only Project Managers, Directors, and Super Admins can be assigned as PIC'),
                        ])
                        ->action(function (Collection $records, array $data): void {
                            abort_unless($records->every(fn (Project $project) => static::canEdit($project)), 403);
                            $picUser = User::find($data['pic_id']);
                            $updatedCount = 0;

                            if (!$picUser) {
                                Notification::make()
                                    ->title('Error')
                                    ->body('Selected PIC tidak ditemukan.')
                                    ->danger()
                                    ->send();
                                return;
                            }

                            \DB::transaction(function () use ($records, $data, &$updatedCount) {
                                foreach ($records as $project) {
                                    $project->update(['pic_id' => $data['pic_id']]);
                                    $updatedCount++;
                                }
                            });

                            if ($updatedCount > 0) {
                                Notification::make()
                                    ->title('PIC Berhasil Ditugaskan')
                                    ->body("Berhasil menugaskan {$picUser->name} sebagai PIC untuk {$updatedCount} proyek.")
                                    ->success()
                                    ->send();

                                // Send notification to the assigned PIC
                                if ($picUser->id !== auth()->id()) {
                                    foreach ($records as $project) {
                                        WorkspaceNotification::forProject($project->id)
                                            ->title('Anda ditugaskan sebagai PIC')
                                            ->body(e($project->name))
                                            ->info()->deliver($picUser);
                                    }
                                }
                            } else {
                                Notification::make()
                                    ->title('Tidak Ada Proyek yang Diperbarui')
                                    ->body('Tidak ada proyek yang dapat diperbarui. Pastikan Anda memiliki akses ke proyek yang dipilih.')
                                    ->warning()
                                    ->send();
                            }
                        })
                        ->deselectRecordsAfterCompletion()
                        ->requiresConfirmation()
                        ->modalHeading('Assign PIC ke Multiple Projects')
                        ->modalDescription('Pilih Person in Charge yang akan ditugaskan ke semua proyek yang dipilih.')
                        ->modalSubmitActionLabel('Assign PIC'),
                    Tables\Actions\BulkAction::make('ubah_sop')
                        ->label('Ubah SOP')
                        ->icon('heroicon-o-arrow-path-rounded-square')
                        ->color('warning')
                        ->form([
                            Select::make('sop_id')
                                ->label('Pilih SOP Baru')
                                ->options(Sop::query()->pluck('name', 'id'))
                                ->searchable()->live()
                                ->required()
                                ->native(false)
                                ->helperText('Pilih SOP yang akan diterapkan ke proyek yang dipilih.'),
                            static::projectPaperYearField(),
                        ])
                        ->requiresConfirmation()
                        ->modalHeading('Ubah SOP Proyek')
                        ->modalDescription('⚠️ PERINGATAN: Tindakan ini akan menghapus semua langkah, tugas, dan dokumen yang ada pada proyek yang dipilih dan menggantinya dengan template dari SOP baru. Jika ada progress yang sudah berjalan, progress tersebut akan direset ke 0. Tindakan ini tidak dapat dibatalkan!')
                        ->modalSubmitActionLabel('Ubah SOP')
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records, array $data): void {
                            abort_unless($records->every(fn (Project $project) => static::canEdit($project)), 403);
                            $updatedCount = 0;
                            $projectsWithProgress = [];

                            // Find the selected SOP
                            $targetSop = Sop::with(['steps.tasks', 'steps.requiredDocuments'])
                                ->find($data['sop_id']);

                            if (!$targetSop) {
                                Notification::make()
                                    ->title('SOP Tidak Ditemukan')
                                    ->body('SOP yang dipilih tidak ditemukan di sistem.')
                                    ->danger()
                                    ->send();
                                return;
                            }

                            \DB::transaction(function () use ($records, $targetSop, $data, &$updatedCount, &$projectsWithProgress) {
                                foreach ($records as $project) {
                                    // Check if project has any progress
                                    $hasProgress = $project->steps()->whereHas('tasks', function ($q) {
                                        $q->where('status', 'completed');
                                    })->exists() || $project->steps()->whereHas('requiredDocuments', function ($q) {
                                        $q->whereIn('status', ['approved', 'uploaded', 'pending_review']);
                                    })->exists();

                                    if ($hasProgress) {
                                        $projectsWithProgress[] = $project->name;
                                    }

                                    // Update SOP
                                    $project->update([
                                        'sop_id' => $targetSop->id,
                                    ]);

                                    WorkingPaperSetup::applySop($project, $data['working_paper_year'] ?? null, auth()->id());

                                    // Delete existing steps (cascades to tasks and documents)
                                    $project->steps()->delete();

                                    // Copy steps from the target SOP
                                    foreach ($targetSop->steps as $sopStep) {
                                        $projectStep = $project->steps()->create([
                                            'name' => $sopStep->name,
                                            'description' => $sopStep->description,
                                            'order' => $sopStep->order,
                                            'status' => 'pending',
                                        ]);

                                        // Copy tasks from SOP step
                                        foreach ($sopStep->tasks as $sopTask) {
                                            $projectStep->tasks()->create([
                                                'title' => $sopTask->title,
                                                'description' => $sopTask->description,
                                                'status' => 'pending',
                                            ]);
                                        }

                                        // Copy required documents from SOP step
                                        foreach ($sopStep->requiredDocuments as $sopDoc) {
                                            $projectStep->requiredDocuments()->create([
                                                'name' => $sopDoc->name,
                                                'description' => $sopDoc->description,
                                                'is_required' => $sopDoc->is_required ?? true,
                                                'status' => 'draft',
                                            ]);
                                        }
                                    }

                                    $updatedCount++;
                                }
                            });

                            if ($updatedCount > 0) {
                                $message = "Berhasil mengubah SOP untuk {$updatedCount} proyek ke '{$targetSop->name}'.";

                                if (!empty($projectsWithProgress)) {
                                    $message .= " Progress pada " . count($projectsWithProgress) . " proyek telah direset.";
                                }

                                Notification::make()
                                    ->title('SOP Berhasil Diubah')
                                    ->body($message)
                                    ->success()
                                    ->send();
                            } else {
                                Notification::make()
                                    ->title('Tidak Ada Proyek yang Diperbarui')
                                    ->body('Tidak ada proyek yang berhasil diubah.')
                                    ->warning()
                                    ->send();
                            }
                        }),
                    Tables\Actions\BulkAction::make('export_projects')
                        ->label('Ekspor Proyek')
                        ->icon('heroicon-o-arrow-down-tray')
                        ->color('success')
                        ->deselectRecordsAfterCompletion()
                        ->form([
                            Select::make('group_by')
                                ->label('Kelompokkan Sheet Berdasarkan')
                                ->options([
                                    'none' => 'Tanpa Pengelompokan (1 Sheet)',
                                    'pic' => 'PIC (Person In Charge)',
                                    'status' => 'Status Proyek',
                                    'priority' => 'Prioritas',
                                    'sop' => 'SOP',
                                    'client' => 'Klien',
                                    'type' => 'Tipe Proyek',
                                ])
                                ->default('none')
                                ->native(false)
                                ->helperText('Pilih cara pengelompokan proyek menjadi sheet terpisah dalam file Excel.'),
                        ])
                        ->modalHeading('Ekspor Proyek')
                        ->modalDescription('Pilih opsi pengelompokan untuk ekspor data proyek.')
                        ->modalSubmitActionLabel('Ekspor')
                        ->modalIcon('heroicon-o-arrow-down-tray')
                        ->action(function (Collection $records, array $data) {
                            $selectedIds = $records->pluck('id')->toArray();
                            $groupBy = $data['group_by'] ?? 'none';
                            $fileName = 'proyek-' . now()->format('Y-m-d-His') . '.xlsx';

                            return Excel::download(new ProjectMultiSheetExport($selectedIds, $groupBy), $fileName);
                        }),
                    Tables\Actions\DeleteBulkAction::make()
                        ->before(fn (Collection $records) => abort_unless($records->every(fn (Project $project) => static::canDelete($project)), 403)),
                ]),
            ]);
    }


    public static function getRelations(): array
    {
        return [
                //
            StepsRelationManager::class,
            ClientRelationManager::class
        ];
    }

    public static function getGlobalSearchResultTitle(Model $record): string|Htmlable
    {
        return $record->name;
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return [
            'Client' => $record->client->name,
            'Status' => $record->status,
            'PIC' => $record->pic?->name ?? 'No PIC assigned', // Add PIC to search results
        ];
    }

    public static function shouldRegisterNavigation(): bool
    {
        return parent::shouldRegisterNavigation() && PathPermission::allows(auth()->user(), 'projects');
    }

    public static function getNavigationBadge(): ?string
    {
        return (string) static::openProjectsQuery()->count();
    }

    /** Projects counted in the sidebar badges: not completed, for active clients. */
    protected static function openProjectsQuery(): \Illuminate\Database\Eloquent\Builder
    {
        return static::getEloquentQuery()
            ->whereHas('client', fn ($query) => $query->where('status', 'Active'))
            ->where('status', '!=', 'completed');
    }

    /**
     * "Projects" plus its departments with open projects (including "Tanpa Departemen"),
     * each linking to the list pre-filtered with ?dept=. Filament shows the
     * children while the Projects section is the active one.
     */
    public static function getNavigationItems(): array
    {
        $items = parent::getNavigationItems();
        $parent = $items[0];

        $counts = static::openProjectsQuery()
            ->selectRaw('department_id, COUNT(*) AS total')
            ->groupBy('department_id')
            ->pluck('total', 'department_id');
        $unassignedCount = $counts->pull('', 0);

        $isIndex = fn () => request()->routeIs(static::getRouteBaseName() . '.index');
        $baseUrl = static::getUrl('index');

        $children = \App\Models\Department::query()
            ->whereKey($counts->keys()->all())
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn ($dept) => \Filament\Navigation\NavigationItem::make($dept->name)
                ->url($baseUrl . '?dept=' . $dept->id)
                ->badge((string) $counts[$dept->id], color: 'gray')
                ->isActiveWhen(fn () => $isIndex() && request()->query('dept') === (string) $dept->id))
            ->all();

        if ($unassignedCount > 0) {
            $children[] = \Filament\Navigation\NavigationItem::make('Tanpa Departemen')
                ->url($baseUrl . '?dept=none')
                ->badge((string) $unassignedCount, color: 'gray')
                ->isActiveWhen(fn () => $isIndex() && request()->query('dept') === 'none');
        }

        $parent->childItems($children);

        return $items;
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'pic.name']; // Add PIC name to searchable attributes
    }

    public static function getGlobalSearchResultUrl(Model $record): ?string
    {
        return static::canView($record) ? static::getUrl('view', ['record' => $record]) : null;
    }


    public static function sendProjectNotifications(string $title, string $body, $project, string $type = 'info', ?string $action = null): void
    {
        // Create the notification template
        $notificationTemplate = WorkspaceNotification::forProject($project->id)
            ->title($title)
            ->body($body)
            ->icon(match ($type) {
                'success' => 'heroicon-o-check-circle',
                'danger' => 'heroicon-o-x-circle',
                'warning' => 'heroicon-o-exclamation-triangle',
                default => 'heroicon-o-information-circle',
            })
            ->persistent();

        // Add action if provided
        if ($action) {
            $notificationTemplate->actions([
                \Filament\Notifications\Actions\Action::make('view')
                    ->label($action)
                    ->url(static::getUrl('view', ['record' => $project->id])),
                \Filament\Notifications\Actions\Action::make('Mark As Read')
                    ->markAsRead(),
            ]);
        }

        // Optimize recipient query - use a single query with joins instead of eager loading
        $recipients = \App\Models\User::select('users.*')
            ->join('user_projects', 'users.id', '=', 'user_projects.user_id')
            ->where('user_projects.project_id', $project->id)
            ->where('users.id', '!=', auth()->id()) // Exclude current user
            ->distinct()
            ->get();

        // Also notify the PIC if they exist and aren't already in the recipients
        if ($project->pic && !$recipients->contains('id', $project->pic->id) && $project->pic->id !== auth()->id()) {
            $recipients->push($project->pic);
        }

        // Use database transaction to ensure all notifications are created or none
        \DB::transaction(function () use ($recipients, $notificationTemplate, $type) {
            // Process in chunks for large recipient lists
            foreach ($recipients->chunk(50) as $chunk) {
                foreach ($chunk as $user) {
                    $notificationTemplate->deliver($user, broadcast: true);
                }
            }
        });

        // Send UI notification to current user
        Notification::make()
                    ->title($title)
                    ->body($body)
            ->{$type}()
                ->send();
    }


    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProjects::route('/'),
            'create' => Pages\CreateProject::route('/create'),
            'view' => Pages\ViewProject::route('/{record}'),
            'edit' => Pages\EditProject::route('/{record}/edit'),
            'activity' => Pages\ViewProjectActivity::route('/{record}/activity'),
        ];
    }
}
