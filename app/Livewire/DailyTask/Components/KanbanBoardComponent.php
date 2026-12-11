<?php
// app/Livewire/DailyTask/Components/KanbanBoardComponent.php

namespace App\Livewire\DailyTask\Components;

use App\Models\DailyTask;
use App\Services\DailyTask\DailyTaskList\TaskFilterService;
use App\Models\User;
use App\Models\Project;
use Livewire\Component;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\DatePicker;

class KanbanBoardComponent extends Component implements HasForms
{
    use InteractsWithForms;
    // Filter state (synced with parent component)
    public array $currentFilters = [];

    // Column configuration
    public array $columns = [
        'pending' => [
            'title' => 'Menunggu',
            'icon' => 'heroicon-o-queue-list',
            'color' => 'gray',
            'limit' => null
        ],
        'in_progress' => [
            'title' => 'Dikerjakan',
            'icon' => 'heroicon-o-arrow-path',
            'color' => 'blue',
            'limit' => 5 // WIP limit
        ],
        'completed' => [
            'title' => 'Selesai',
            'icon' => 'heroicon-o-check-circle',
            'color' => 'green',
            'limit' => null
        ],
        'cancelled' => [
            'title' => 'Dibatalkan',
            'icon' => 'heroicon-o-no-symbol',
            'color' => 'gray',
            'limit' => null,
        ],
    ];

    // State for inline task creation
    public array $creatingInColumn = [];
    public array $newTaskData = [];
    public ?string $currentFormStatus = null;

    // Drag & drop state
    public bool $isDragging = false;
    public ?string $draggedTaskId = null;

    // Lazy loading state
    public array $loadedTasksPerColumn = [
        'pending' => 10,
        'in_progress' => 10,
        'completed' => 10,
        'cancelled' => 10,
    ];

    public int $tasksPerLoad = 10;
    public array $loadingMore = [];

    // Loading state
    public bool $isInitialLoading = true;

    // Performance optimization
    public int $maxCardsPerColumn = 100;
    public bool $showCompletedTasks = true;

    protected $listeners = [
        'taskUpdated' => 'handleRefresh',
        'task-created' => 'handleRefresh',
        'taskStatusChanged' => 'handleRefresh',
        'taskDeleted' => 'handleRefresh',
        'filtersUpdated' => 'updateFilters',
        'taskMoved' => 'handleTaskMoved',
        'loadMoreTasks' => 'loadMoreTasksInColumn',
    ];

    public function mount(array $initialFilters = []): void
    {
        $this->currentFilters = $initialFilters;

        // Pre-initialize newTaskData for every column so Livewire can always
        // resolve statePath('newTaskData.{status}.*') without entangle errors.
        $this->initNewTaskData();

        // Simulate initial loading
        $this->dispatch('initialLoadComplete');
    }

    /**
     * Pre-populate newTaskData with blank entries for all column statuses.
     * This prevents "Livewire Entangle Error: property cannot be found" when
     * Alpine initialises $watch on creatingInColumn before a column is activated.
     */
    protected function initNewTaskData(): void
    {
        foreach (array_keys($this->columns) as $status) {
            if (!isset($this->newTaskData[$status])) {
                $this->newTaskData[$status] = [
                    'title' => '',
                    'description' => '',
                    'status' => $status,
                    'priority' => 'normal',
                    'task_date' => today()->format('Y-m-d'),
                    'start_task_date' => null,
                    'project_id' => null,
                    'assigned_users' => [],
                ];
            }
        }
    }

    /**
     * Mark initial loading as complete
     */
    public function completeInitialLoad(): void
    {
        $this->isInitialLoading = false;
    }

    /**
     * Update filters from parent component or dashboard
     */
    public function updateFilters(array $filters): void
    {
        $this->currentFilters = array_merge($this->currentFilters, $filters);
        $this->creatingInColumn = [];
        $this->currentFormStatus = null;

        // Reset loaded tasks count when filters change
        $this->loadedTasksPerColumn = [
            'pending' => 10,
            'in_progress' => 10,
            'completed' => 10,
            'cancelled' => 10,
        ];

        // Clear computed property cache
        unset($this->kanbanTasks, $this->columnTotals);


    }

    /**
     * Handle refresh without resetting filters
     */
    public function handleRefresh(): void
    {
        unset($this->kanbanTasks, $this->columnTotals);

    }

    /**
     * Load more tasks in a specific column
     */
    public function loadMoreTasksInColumn(string $status): void
    {
        $this->loadingMore[$status] = true;


        $this->loadedTasksPerColumn[$status] += $this->tasksPerLoad;

        $this->loadingMore[$status] = false;

        // Clear cache to reload
        unset($this->kanbanTasks, $this->columnTotals);
    }

    /**
     * Get filtered tasks query
     */
    protected function getTasksQuery()
    {
        $query = DailyTask::inProjectWorkspace(auth()->user())
            ->with([
                'project:id,name,client_id',
                'project.client:id,name',
                'creator:id,name,avatar_url',
                'assignedUsers:id,name,avatar_url,department_id,position',
                'subtasks:id,daily_task_id,title,status'
            ])
            ->select([
                'id',
                'title',
                'description',
                'status',
                'priority',
                'task_date',
                'start_task_date',
                'project_id',
                'created_by',
                'created_at',
                'updated_at'
            ]);

        $filters = $this->currentFilters;
        $service = app(TaskFilterService::class);
        $service->apply($query, $filters);
        if (! $this->showCompletedTasks) {
            $query->where('status', '!=', 'completed');
        }
        $service->applySorting($query, $filters['sort_by'] ?? 'priority', $filters['sort_direction'] ?? 'desc');

        return $query;
    }

    /**
     * Get tasks grouped by status for Kanban columns with lazy loading
     */
    #[Computed]
    public function kanbanTasks(): Collection
    {
        $result = collect();
        foreach (array_keys($this->visibleColumns()) as $status) {
            $limit = $this->loadedTasksPerColumn[$status] ?? $this->tasksPerLoad;
            $result->put($status, $this->getTasksQuery()->withCount('comments')->where('status', $status)
                ->orderBy('id')->limit($limit)->get());
        }

        return $result;
    }

    #[Computed]
    public function columnTotals(): Collection
    {
        return $this->getTasksQuery()->toBase()->reorder()->select('status')
            ->selectRaw('COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
    }

    private function visibleColumns(): array
    {
        $selected = $this->currentFilters['status'] ?? [];

        return array_filter($this->columns, function (string $status) use ($selected): bool {
            if ($selected) {
                return in_array($status, $selected, true);
            }

            return $status !== 'cancelled' || $this->columnTotals->get($status, 0) > 0;
        }, ARRAY_FILTER_USE_KEY);
    }

    /**
     * Get total tasks count per column (before lazy loading)
     */
    public function getTotalTasksCount(string $status): int
    {
        return $this->getTasksQuery()
            ->where('status', $status)
            ->count();
    }

    /**
     * Check if there are more tasks to load
     */
    public function hasMoreTasks(string $status): bool
    {
        $loaded = $this->loadedTasksPerColumn[$status] ?? $this->tasksPerLoad;
        $total = $this->getTotalTasksCount($status);

        return $loaded < $total;
    }

    /**
     * Get column statistics
     */
    public function getColumnStats(string $status): array
    {
        // Get total count from database
        $total = $this->getTasksQuery()->where('status', $status)->count();

        // Get actually loaded count (minimum of loaded limit or total)
        $loadedLimit = $this->loadedTasksPerColumn[$status] ?? $this->tasksPerLoad;
        $actualLoaded = min($loadedLimit, $total);

        // Get all tasks for other stats
        $allTasks = $this->getTasksQuery()->where('status', $status)->get();

        return [
            'total' => $total,
            'loaded' => $actualLoaded,  // ← Fixed: now shows min(limit, total)
            'urgent' => $allTasks->where('priority', 'urgent')->count(),
            'high' => $allTasks->where('priority', 'high')->count(),
            'overdue' => $allTasks->filter(function ($task) {
                return $task->task_date && $task->task_date->isPast() && $task->status !== 'completed';
            })->count(),
            'limit' => $this->columns[$status]['limit'] ?? null,
            'isAtLimit' => $this->columns[$status]['limit']
                ? $total >= $this->columns[$status]['limit']
                : false
        ];
    }

    /**
     * Handle task moved between columns
     */
    #[On('taskMoved')]
    public function handleTaskMoved(int $taskId, string $newStatus, int $newPosition): void
    {
        try {
            $task = DailyTask::inProjectWorkspace(auth()->user())->find($taskId);

            if (!$task) {
                throw new \Exception('Task not found');
            }

            // Check WIP limit
            if ($this->columns[$newStatus]['limit'] ?? null) {
                $currentCount = $this->getTotalTasksCount($newStatus);
                if ($currentCount >= $this->columns[$newStatus]['limit']) {
                    Notification::make()
                        ->title('WIP Limit Reached')
                        ->body("Column '{$this->columns[$newStatus]['title']}' has reached its work-in-progress limit")
                        ->warning()
                        ->duration(5000)
                        ->send();

                    $this->dispatch('revertTaskMove', taskId: $taskId);
                    return;
                }
            }

            $task->update(['status' => $newStatus]);

            // Auto-set start_task_date when moved to in_progress
            if ($newStatus === 'in_progress' && !$task->start_task_date) {
                $task->update(['start_task_date' => now()]);
            }

            Notification::make()
                ->title('Tugas dipindahkan')
                ->body($task->title.' · '.$this->columns[$newStatus]['title'])
                ->success()
                ->send();

            $this->handleRefresh();
            $this->dispatch('taskUpdated')->to(DailyTaskListComponent::class);

        } catch (\Exception $e) {
            Notification::make()
                ->title('Error Moving Task')
                ->body($e->getMessage())
                ->danger()
                ->send();

            $this->dispatch('revertTaskMove', taskId: $taskId);
        }
    }

    /**
     * Start creating new task in column
     */
    public function startCreatingKanbanTask(string $status): void
    {
        // Check WIP limit
        if ($this->columns[$status]['limit'] ?? null) {
            $currentCount = $this->getTotalTasksCount($status);
            if ($currentCount >= $this->columns[$status]['limit']) {
                Notification::make()
                    ->title('Batas WIP Tercapai')
                    ->body("Tidak dapat menambah tugas ke kolom '{$this->columns[$status]['title']}'")
                    ->warning()
                    ->send();
                return;
            }
        }

        $this->currentFormStatus = $status;
        $this->creatingInColumn = [$status => true];
        $this->newTaskData[$status] = [
            'title' => '',
            'description' => '',
            'status' => $status,
            'priority' => 'normal',
            'task_date' => today(),
            'start_task_date' => $status === 'in_progress' ? today() : null,
            'project_id' => null,
            'assigned_users' => !empty($this->currentFilters['assignee'])
                ? $this->currentFilters['assignee']
                : [auth()->id()],
        ];
    }

    /**
     * Save new task
     */
    public function saveKanbanTask(string $status): void
    {
        // Validate using Filament form
        $validated = $this->form->getState();

        if (empty($validated['title'])) {
            Notification::make()
                ->title('Error')
                ->body('Judul tugas wajib diisi')
                ->danger()
                ->send();
            return;
        }

        $data = $this->newTaskData[$status];

        Project::authorizeSelection(auth()->user(), $data['project_id'] ?? null);

        $task = DailyTask::create([
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'status' => $status,
            'priority' => $validated['priority'],
            'task_date' => $validated['task_date'],
            'start_task_date' => $status === 'in_progress' ? today() : null,
            'project_id' => $data['project_id'] ?? null,
            'created_by' => auth()->id(),
        ]);

        if (!empty($data['assigned_users'])) {
            $task->assignedUsers()->sync($data['assigned_users']);
        }

        unset($this->creatingInColumn[$status]);
        $this->initNewTaskData();   // restore blank stub so entangle stays valid
        $this->currentFormStatus = null;

        Notification::make()
            ->title('Tugas Dibuat')
            ->body("Tugas '{$task->title}' berhasil dibuat")
            ->success()
            ->send();

        $this->handleRefresh();
        $this->dispatch('task-created')->to(DailyTaskListComponent::class);
    }

    /**
     * Cancel task creation
     */
    public function cancelKanbanTask(string $status): void
    {
        unset($this->creatingInColumn[$status]);
        $this->initNewTaskData();   // restore blank stub so entangle stays valid
        $this->currentFormStatus = null;
    }

    /**
     * Get task creation form schema
     */
    public function getTaskFormSchema(string $status): array
    {
        return [
            TextInput::make('title')
                ->label('Judul Tugas')
                ->placeholder('Masukkan judul tugas...')
                ->required()
                ->maxLength(255)
                ->autofocus()
                ->columnSpanFull(),

            Textarea::make('description')
                ->label('Deskripsi')
                ->placeholder('Deskripsi tugas (opsional)...')
                ->rows(2)
                ->maxLength(1000)
                ->columnSpanFull(),

            Select::make('priority')
                ->label('Prioritas')
                ->options([
                    'low' => 'Rendah',
                    'normal' => 'Normal',
                    'high' => 'Tinggi',
                    'urgent' => 'Mendesak',
                ])
                ->default('normal')
                ->required()
                ->native(false),

            DatePicker::make('task_date')
                ->label('Tanggal')
                ->default(today())
                ->required()
                ->native(false)
                ->displayFormat('d/m/Y'),
        ];
    }

    /**
     * Create form instance for specific status
     */
    public function form(Form $form): Form
    {
        $status = $this->currentFormStatus ?? 'pending';

        return $form
            ->schema($this->getTaskFormSchema($status))
            ->statePath('newTaskData.' . $status)
            ->model(DailyTask::class);
    }

    /**
     * Assign a user to a task
     */
    public function assignUser(int $taskId, int $userId): void
    {
        $task = DailyTask::inProjectWorkspace(auth()->user())->find($taskId);
        if (!$task)
            return;

        if (!$task->assignedUsers->contains($userId)) {
            $task->assignedUsers()->attach($userId);

            $userName = User::find($userId)?->name ?? 'User';

            Notification::make()
                ->title('User Ditambahkan')
                ->body("Ditugaskan ke {$userName}")
                ->success()
                ->duration(2000)
                ->send();

            $this->handleRefresh();
            $this->dispatch('taskUpdated')->to(DailyTaskListComponent::class);
        }
    }

    /**
     * Unassign a user from a task
     */
    public function unassignUser(int $taskId, int $userId): void
    {
        $task = DailyTask::inProjectWorkspace(auth()->user())->find($taskId);
        if (!$task)
            return;

        $task->assignedUsers()->detach($userId);

        $userName = User::find($userId)?->name ?? 'User';

        Notification::make()
            ->title('User Dihapus')
            ->body("Dihapus dari penugasan {$userName}")
            ->success()
            ->duration(2000)
            ->send();

        $this->handleRefresh();
        $this->dispatch('taskUpdated')->to(DailyTaskListComponent::class);
    }

    /**
     * Get available users for assignment
     */
    public function getUserOptions(): array
    {
        return cache()->remember(
            'assignable_users_list',
            600,
            fn() => User::whereDoesntHave('roles', function ($query) {
                $query->where('name', 'client');
            })
                ->where('status', 'active')
                ->orderBy('name')
                ->pluck('name', 'id')
                ->toArray()
        );
    }

    /**
     * Toggle show completed tasks
     */
    public function toggleCompletedTasks(): void
    {
        $this->showCompletedTasks = !$this->showCompletedTasks;
        $this->handleRefresh();
    }

    /**
     * Open task detail modal
     */
    public function openTaskDetail(int $taskId): void
    {
        $this->dispatch('openTaskDetailModal', taskId: $taskId);
    }

    public function render()
    {
        // Mark loading complete after first render
        if ($this->isInitialLoading) {
            $this->isInitialLoading = false;
        }

        return view('livewire.daily-task.components.kanban-board-component', [
            'kanbanTasks' => $this->kanbanTasks,
            'visibleColumns' => $this->visibleColumns(),
            'columnTotals' => $this->columnTotals,
            'assignableUsers' => $this->getUserOptions(),
        ]);
    }
}
