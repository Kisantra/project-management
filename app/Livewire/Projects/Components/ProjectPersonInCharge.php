<?php

namespace App\Livewire\Projects\Components;

use App\Support\Access\WorkspaceNotification;
use App\Models\Project;
use App\Models\User;
use App\Filament\Resources\ProjectResource;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Radio;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Livewire\Component;

class ProjectPersonInCharge extends Component implements HasActions, HasForms
{
    use InteractsWithActions, InteractsWithForms;

    public Project $project;

    protected $listeners = [
        'open-change-pic-modal' => 'openChangePicModal',
        'close-change-pic-modal' => 'closeChangePicModal',
    ];

    private function canManagePic(): bool
    {
        $user = auth()->user();

        return ProjectResource::canEdit($this->project) && ! $user->hasRole(['staff', 'client']);
    }

    public function openChangePicModal(): void
    {
        $this->mountAction('choosePic');
    }

    public function closeChangePicModal(): void
    {
        if ($this->getMountedAction()?->getName() === 'choosePic') {
            $this->unmountAction();
        }
    }

    public function choosePicAction(): Action
    {
        return Action::make('choosePic')->label($this->project->pic_id ? 'Ubah PIC' : 'Tugaskan PIC')
            ->visible(fn () => $this->canManagePic())
            ->modalDescription('Pilih penanggung jawab untuk '.$this->project->client->name.'.')
            ->modalWidth('lg')->modalFooterActionsAlignment('end')
            ->modalSubmitActionLabel('Simpan PIC')->modalCancelActionLabel('Batal')
            ->modalSubmitAction(fn ($action) => $action->disabled($this->availableUsers->isEmpty()))
            ->form([
                Radio::make('pic_id')->label('Penanggung jawab')->required()
                    ->default($this->project->pic_id)->options(fn () => $this->availableUsers->pluck('name', 'id'))
                    ->in(fn () => $this->availableUsers->modelKeys())
                    ->validationMessages(['required' => 'Pilih satu penanggung jawab.', 'in' => 'Pilih pengguna yang ditugaskan ke klien ini.'])
                    ->view('livewire.projects.components.project-team-picker',
                        fn () => ['people' => $this->availableUsers, 'multiple' => false]),
            ])
            ->action(function (array $data, Action $action): void {
                if (! $this->assignPic((int) $data['pic_id'])) {
                    $action->halt();
                }
            });
    }

    public function clearPicAction(): Action
    {
        return Action::make('clearPic')->label('Hapus PIC')->color('danger')
            ->visible(fn () => $this->canManagePic() && $this->project->pic_id)
            ->requiresConfirmation()->modalHeading('Hapus penanggung jawab?')
            ->modalDescription(fn () => $this->project->pic?->name.' akan dilepas dari tugas sebagai PIC proyek ini.')
            ->modalSubmitActionLabel('Hapus PIC')->modalCancelActionLabel('Batal')
            ->action(fn () => $this->removePic());
    }

    /**
     * Assign a new PIC to the project
     */
    public function assignPic(int $userId): bool
    {
        // Check permissions
        if (! $this->canManagePic()) {
            Notification::make()
                ->title('Akses Ditolak')
                ->body('Anda tidak memiliki izin untuk menugaskan PIC.')
                ->danger()
                ->send();
            return false;
        }

        try {
            $user = User::findOrFail($userId);
            
            // Verify user is assigned to this client
            if (!$user->userClients()->where('client_id', $this->project->client_id)->exists()) {
                Notification::make()
                    ->title('Pilihan Tidak Valid')
                    ->body('Pengguna yang dipilih tidak ditugaskan ke klien ini.')
                    ->danger()
                    ->send();
                return false;
            }

            $previousPic = $this->project->pic;
            
            if ($previousPic?->id === $user->id) {
                return true;
            }

            // Assign new PIC
            $this->project->update(['pic_id' => $userId]);

            $this->project->refresh();
            $this->dispatch('refresh');

            // Send notifications
            $this->sendPicChangeNotification($user, $previousPic, 'assigned');

            Notification::make()
                ->title('PIC Diperbarui')
                ->body("Berhasil menugaskan {$user->name} sebagai Penanggung Jawab.")
                ->success()
                ->send();

            return true;
        } catch (\Exception $e) {
            \Log::error('Failed to assign PIC', [
                'project_id' => $this->project->id,
                'user_id' => $userId,
                'error' => $e->getMessage(),
            ]);

            Notification::make()
                ->title('Kesalahan')
                ->body('Gagal menugaskan PIC. Silakan coba lagi.')
                ->danger()
                ->send();

            return false;
        }
    }

    /**
     * Remove PIC from the project
     */
    public function removePic()
    {
        // Check permissions
        if (! $this->canManagePic()) {
            Notification::make()
                ->title('Akses Ditolak')
                ->body('Anda tidak memiliki izin untuk menghapus PIC.')
                ->danger()
                ->send();
            return;
        }

        try {
            $previousPic = $this->project->pic;
            
            if (!$previousPic) {
                Notification::make()
                    ->title('Tidak Ada PIC yang Ditugaskan')
                    ->body('Proyek ini belum memiliki PIC yang ditugaskan.')
                    ->warning()
                    ->send();
                return;
            }

            // Remove PIC
            $this->project->update(['pic_id' => null]);

            $this->project->refresh();
            $this->dispatch('refresh');

            // Send notifications
            $this->sendPicChangeNotification(null, $previousPic, 'removed');

            Notification::make()
                ->title('PIC Dihapus')
                ->body("Berhasil menghapus {$previousPic->name} sebagai Penanggung Jawab.")
                ->success()
                ->send();

        } catch (\Exception $e) {
            \Log::error('Failed to remove PIC', [
                'project_id' => $this->project->id,
                'error' => $e->getMessage(),
            ]);

            Notification::make()
                ->title('Error')
                ->body('Failed to remove PIC. Please try again.')
                ->danger()
                ->send();
        }
    }

    /**
     * Get available users for PIC assignment
     */
    public function getAvailableUsersProperty()
    {
        abort_unless($this->canManagePic(), 403);

        return User::whereHas('userClients', function($query) {
            $query->where('client_id', $this->project->client_id);
        })->with('roles')->orderBy('name')->orderBy('id')->get(['id', 'name', 'email', 'avatar_url']);
    }

    /**
     * Send notifications when PIC changes
     */
    private function sendPicChangeNotification($newPic, $previousPic, $action)
    {
        $projectName = $this->project->name;
        $clientName = $this->project->client->name;
        
        switch ($action) {
            case 'assigned':
                $title = 'Penugasan PIC';
                if ($previousPic) {
                    $body = "PIC untuk proyek '{$projectName}' telah diubah dari {$previousPic->name} ke {$newPic->name}.";
                } else {
                    $body = "{$newPic->name} telah ditugaskan sebagai PIC untuk proyek '{$projectName}'.";
                }
                
                // Notify the new PIC
                if ($newPic && $newPic->id !== auth()->id()) {
                    WorkspaceNotification::forProject($this->project->id)
                        ->title($title)
                        ->body("Anda telah ditugaskan sebagai Penanggung Jawab untuk proyek '{$projectName}' ({$clientName}).")
                        ->success()
                        ->deliver($newPic, broadcast: true);
                }
                
                // Notify the previous PIC if there was one
                if ($previousPic && $previousPic->id !== auth()->id()) {
                    WorkspaceNotification::forProject($this->project->id)
                        ->title($title)
                        ->body("Anda tidak lagi menjadi PIC untuk proyek '{$projectName}'. {$newPic->name} telah ditugaskan sebagai PIC yang baru.")
                        ->warning()
                        ->deliver($previousPic, broadcast: true);
                }
                break;
                
            case 'removed':
                $title = 'PIC Dihapus';
                $body = "PIC untuk proyek '{$projectName}' telah dihapus.";
                
                // Notify the removed PIC
                if ($previousPic && $previousPic->id !== auth()->id()) {
                    WorkspaceNotification::forProject($this->project->id)
                        ->title($title)
                        ->body("Anda tidak lagi menjadi Penanggung Jawab untuk proyek '{$projectName}' ({$clientName}).")
                        ->warning()
                        ->deliver($previousPic, broadcast: true);
                }
                break;
        }
        
        // Notify all project team members
        $teamMembers = $this->project->users()
            ->where('users.id', '!=', auth()->id())
            ->when($newPic, fn($query) => $query->where('users.id', '!=', $newPic->id))
            ->when($previousPic, fn($query) => $query->where('users.id', '!=', $previousPic->id))
            ->get();
        
        foreach ($teamMembers as $member) {
            WorkspaceNotification::forProject($this->project->id)
                ->title($title)
                ->body($body)
                ->info()
                ->actions([
                    \Filament\Notifications\Actions\Action::make('view')
                        ->label('View Project')
                        ->url(route('filament.admin.resources.projects.view', ['record' => $this->project->id])),
                ])
                ->deliver($member, broadcast: true);
        }
        
        // Log activity
        activity()
            ->performedOn($this->project)
            ->causedBy(auth()->user())
            ->withProperties([
                'action' => $action,
                'new_pic' => $newPic ? [
                    'id' => $newPic->id,
                    'name' => $newPic->name,
                    'email' => $newPic->email
                ] : null,
                'previous_pic' => $previousPic ? [
                    'id' => $previousPic->id,
                    'name' => $previousPic->name,
                    'email' => $previousPic->email
                ] : null,
            ])
            ->log($action === 'assigned' 
                ? ($previousPic ? 'PIC changed' : 'PIC assigned')
                : 'PIC removed'
            );
    }
    
    public function render()
    {
        return view('livewire.projects.components.project-person-in-charge', ['canManagePic' => $this->canManagePic()]);
    }
}
