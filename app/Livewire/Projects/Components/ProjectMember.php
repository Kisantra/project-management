<?php

namespace App\Livewire\Projects\Components;

use App\Support\Access\WorkspaceNotification;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Filament\Resources\ProjectResource;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Component;

class ProjectMember extends Component implements HasActions, HasForms
{
    use InteractsWithActions, InteractsWithForms;

    public Project $project;

    private function canManage(): bool
    {
        $user = auth()->user();

        return ProjectResource::canEdit($this->project) && ! $user->hasRole(['staff', 'client']);
    }

    private function assignableUsers(): Builder
    {
        $actor = auth()->user();

        return User::query()->where('status', 'active')
            ->whereDoesntHave('roles', fn ($roles) => $roles->where('name', 'client'))
            ->when(! $actor->hasRole('super-admin'), fn ($users) => $users->whereHas('userClients',
                fn ($clients) => $clients->whereIn('client_id', $actor->userClients()->select('client_id'))));
    }

    #[Computed]
    public function candidates(): Collection
    {
        abort_unless($this->canManage(), 403);

        return $this->assignableUsers()
            ->whereDoesntHave('userProjects', fn ($assignments) => $assignments->where('project_id', $this->project->id))
            ->orderBy('name')->orderBy('id')->get(['id', 'name', 'email', 'avatar_url']);
    }

    public function addMembersAction(): Action
    {
        return Action::make('addMembers')
            ->label('Tambah anggota')->icon('heroicon-m-user-plus')
            ->visible(fn () => $this->canManage())
            ->modalHeading('Tambah anggota tim')->modalDescription($this->project->name)
            ->modalWidth('lg')->modalSubmitActionLabel('Tambahkan')->modalCancelActionLabel('Batal')
            ->modalSubmitAction(fn ($action) => $action->disabled($this->candidates->isEmpty()))
            ->modalFooterActionsAlignment('end')
            ->form([
                CheckboxList::make('user_ids')->label('Pilih anggota')->required()
                    ->validationMessages(['required' => 'Pilih setidaknya satu anggota.'])
                    ->nestedRecursiveRules(['integer', 'distinct'])
                    ->options(fn () => $this->candidates->pluck('name', 'id')->all())
                    ->view('livewire.projects.components.project-team-picker',
                        fn () => ['people' => $this->candidates, 'multiple' => true]),
            ])
            ->action(function (array $data): void {
                $added = DB::transaction(function () use ($data) {
                    $project = Project::lockForUpdate()->findOrFail($this->project->id);
                    $users = $this->assignableUsers()->whereKey($data['user_ids'])->get();
                    if ($users->count() !== count($data['user_ids'])) {
                        throw ValidationException::withMessages([
                            'mountedActionsData.0.user_ids' => 'Pilihan anggota sudah berubah. Periksa kembali daftar pengguna.',
                        ]);
                    }

                    $newMembers = $users->filter(fn (User $user) => $project->userProject()->firstOrCreate(
                        ['user_id' => $user->id], ['assigned_date' => today()]
                    )->wasRecentlyCreated);
                    $this->notifyMembers($newMembers, true);

                    return $newMembers->count();
                });

                Notification::make()->success()->title($added === 0
                    ? 'Anggota yang dipilih sudah ada di tim'
                    : $added.' anggota ditambahkan')->send();
                $this->dispatch('refresh');
            });
    }

    public function removeMemberAction(): Action
    {
        return Action::make('removeMember')->label('Keluarkan dari tim')->color('danger')
            ->visible(fn () => $this->canManage())
            ->requiresConfirmation()->modalHeading('Keluarkan anggota tim?')
            ->modalDescription(fn (array $arguments) => $this->project->users()->whereKey($arguments['user'] ?? 0)->value('name').' akan dikeluarkan dari tim proyek ini.')
            ->modalSubmitActionLabel('Keluarkan')->modalCancelActionLabel('Batal')
            ->databaseTransaction()
            ->action(function (array $arguments): void {
                $user = $this->project->users()->whereKey($arguments['user'] ?? 0)->first();
                if ($user && $this->project->userProject()->where('user_id', $user->id)->delete()) {
                    $this->notifyMembers(collect([$user]), false);
                    Notification::make()->title('Anggota dikeluarkan dari tim')->success()->send();
                }
                $this->dispatch('refresh');
            });
    }

    private function notifyMembers(Collection $users, bool $added): void
    {
        WorkspaceNotification::forProject($this->project->id)
            ->title($added ? 'Penugasan Proyek' : 'Penghapusan dari Proyek')
            ->status($added ? 'success' : 'warning')
            ->body(e(auth()->user()->name).($added ? ' menambahkan Anda ke proyek ' : ' mengeluarkan Anda dari proyek ')
                .e($this->project->name).' ('.e($this->project->client?->name).').')
            ->deliver($users, broadcast: true);
    }

    public function render(): View
    {
        $comments = fn (Builder $query) => $query->whereHasMorph('commentable', [Task::class],
            fn ($tasks) => $tasks->whereIn('project_step_id', $this->project->steps()->select('id')));
        $members = $this->project->teamMembers()->with('department:id,name')
            ->withCount(['authoredComments as comments_count' => $comments,
                'submittedDocuments' => fn ($docs) => $docs->whereHas('requiredDocument.projectStep',
                    fn ($steps) => $steps->where('project_id', $this->project->id))])
            ->withMax(['authoredComments as last_comment_at' => $comments], 'created_at')
            ->withCasts(['last_comment_at' => 'datetime'])
            ->orderBy('users.name')->orderBy('users.id')->get()->groupBy('id');

        return view('livewire.projects.components.project-member', ['members' => $members, 'canManage' => $this->canManage()]);
    }
}
