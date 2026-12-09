<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Spatie\Activitylog\Traits\CausesActivity;
use Spatie\Activitylog\LogOptions;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use League\CommonMark\Node\Block\Document;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Filament\Models\Contracts\HasAvatar;
use Edwink\FilamentUserActivity\Traits\UserActivityTrait;

class User extends Authenticatable implements FilamentUser, HasAvatar
{
    use HasApiTokens, HasFactory, Notifiable, CausesActivity;
    use HasRoles;
    use UserActivityTrait;
    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'department_id',
        'position',
        'job_title',
        'status',
        'avatar_path',
        'avatar_url',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
    ];

    public function notifications()
    {
        $notifications = $this->morphMany(\Illuminate\Notifications\DatabaseNotification::class, 'notifiable')->latest();

        return $notifications->where(fn ($q) => $q->whereNull('data->workspace_project_id')
            ->orWhereIn('data->workspace_project_id', Project::readableByStaff($this)->select('id')))
            ->where(fn ($q) => $q->whereNull('data->workspace_event_id')
                ->when($this->canOpenCalendar(), fn ($q) => $q
                    ->orWhereIn('data->workspace_event_id', CalendarEvent::visibleTo($this)->select('id'))));
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function documents()
    {
        return $this->hasMany(Document::class);
    }

    public function getAvatarUrl()
    {
        return filament()->getUserAvatarUrl($this);
    }

    public function clientDocuments(): HasMany
    {
        return $this->hasMany(ClientDocument::class);
    }

    public function comments()
    {
        return $this->morphMany(Comment::class, 'commentable');
    }

    public function authoredComments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    public function submittedDocuments()
    {
        return $this->hasMany(SubmittedDocument::class);
    }

    public function userClients()
    {
        return $this->hasMany(UserClient::class);
    }

    public function chatThreads(): BelongsToMany
    {
        return $this->belongsToMany(ChatThread::class, 'chat_participants')
            ->withPivot(['role', 'last_read_at', 'muted_at'])
            ->withTimestamps();
    }

    public function chatParticipants(): HasMany
    {
        return $this->hasMany(ChatParticipant::class);
    }

    public function chatMessages(): HasMany
    {
        return $this->hasMany(ChatMessage::class);
    }

    public function createdChatThreads(): HasMany
    {
        return $this->hasMany(ChatThread::class, 'created_by_id');
    }

    public function userProjects()
    {
        return $this->hasMany(UserProject::class);
    }
    
    public function dailyTaskAssignments(): HasMany
    {
        return $this->hasMany(DailyTaskAssignment::class);
    }

    public function activities()
    {
        return $this->actions();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'email', 'password'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->setDescriptionForEvent(function(string $eventName) {
                return match ($eventName) {
                    'created' => "Akun pengguna baru dibuat: {$this->name}",
                    'updated' => "Detail akun pengguna diubah: {$this->name}",
                    'deleted' => "Akun pengguna dihapus: {$this->name}",
                    default => "Akun pengguna {$this->name} telah di{$eventName}"
                };
            });
    }

    public function getFilamentAvatarUrl(): ?string
    {
        return $this->avatar_url;
    }

    /**
     * Get the user's avatar URL or return a default
     */
    public function getAvatarAttribute(): string
    {
        // If there's an uploaded file, use that first
        if ($this->avatar_path && \Storage::disk('public')->exists($this->avatar_path)) {
            return \Storage::disk('public')->url($this->avatar_path);
        }
        
        // Otherwise use the URL if provided
        if ($this->avatar_url) {
            return $this->avatar_url;
        }
        
        // Fall back to generated avatar
        return 'https://ui-avatars.com/api/?name=' . urlencode($this->name) . '&color=7F9CF5&background=EBF4FF&size=300';
    }

    /**
     * Delete the old avatar file when updating
     */
    public function deleteOldAvatar(): void
    {
        if ($this->avatar_path && \Storage::disk('public')->exists($this->avatar_path)) {
            \Storage::disk('public')->delete($this->avatar_path);
        }
    }

    /**
     * Full title shown under a person's name, e.g. "Tax Manager".
     * Explicit job_title wins; otherwise it is derived from department +
     * position (a Director is shown without the department).
     */
    public function displayTitle(): ?string
    {
        if (filled($this->job_title)) {
            return $this->job_title;
        }

        $position = trim((string) $this->position);
        if ($position === '') {
            return null;
        }

        $department = trim((string) $this->department?->name);
        if ($department === '' || strcasecmp($position, 'Director') === 0) {
            return $position;
        }

        return "{$department} {$position}";
    }

    /**
     * Set avatar path and automatically populate avatar_url with storage/ prefix
     */
    public function setAvatarPathAttribute($value): void
    {
        $this->attributes['avatar_path'] = $value;
        
        // If we're setting a file path, also set the avatar_url with storage/ prefix
        if ($value) {
            $this->attributes['avatar_url'] = 'storage/' . $value;
        }
    }

    public function canOpenCalendar(): bool
    {
        return $this->status === 'active' && ! $this->hasRole('client')
            && $this->can('kalender.*') && \App\Support\Access\PathPermission::allows($this, 'kalender');
    }

    public function scopeInternalStaff(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('status', 'active')->whereDoesntHave('roles', fn ($role) => $role->where('name', 'client'));
    }

    public function workspaces(): BelongsToMany
    {
        return $this->belongsToMany(Workspace::class, 'workspace_user');
    }

    public function canManageWorkspaces(): bool
    {
        return $this->hasProjectWorkspace() && $this->hasAnyRole(['admin', 'super-admin']);
    }

    public function activeWorkspace(): ?Workspace
    {
        if (! $this->hasProjectWorkspace()) {
            return null;
        }

        if ($this->relationLoaded('recipientWorkspace')) {
            return $this->getRelation('recipientWorkspace');
        }

        // Navigation, lists and policies share this lookup only within one request.
        $key = 'workspace.active.'.$this->id.'.'.$this->active_workspace_id;
        $attributes = request()->attributes;
        if (! request()->route() || ! $attributes->has($key)) {
            $workspace = Workspace::availableTo($this)
                ->orderByRaw('CASE WHEN id = ? THEN 0 WHEN department_id = ? THEN 1 ELSE 2 END',
                    [$this->active_workspace_id, $this->department_id])
                ->orderBy('id')->first();
            if (! request()->route()) {
                return $workspace;
            }
            $attributes->set($key, $workspace);
        }

        return $attributes->get($key);
    }

    /** Evaluate delivery and invitations in the project workspace without switching the recipient. */
    public function asProjectRecipient(Project $project): ?self
    {
        $workspace = Workspace::availableTo($this)->where('department_id', $project->department_id)->first();

        return $workspace ? (clone $this)->setRelation('recipientWorkspace', $workspace) : null;
    }

    public function departmentBlocks(string $module): bool
    {
        if (! isset(Workspace::MENUS[$module])) {
            return false;
        }

        $workspace = $this->activeWorkspace();

        if (! $workspace) {
            return ! ($module === 'departments' && $this->canManageWorkspaces());
        }

        return in_array($module, $workspace->hidden_menus ?? [], true);
    }

    public function hasProjectWorkspace(): bool
    {
        return $this->status === 'active' && ! $this->hasRole('client');
    }

    public function sidebarWorkspaceLabel(): ?string
    {
        return $this->hasProjectWorkspace() ? ($this->activeWorkspace()?->name ?? 'Belum ditetapkan') : null;
    }

    public function canOwnNewProject(): bool
    {
        return $this->activeWorkspace() !== null && ! $this->departmentBlocks('projects');
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(\App\Support\Access\PathPermission::SUPER_ADMIN_ROLE);
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return true; // Or add your custom logic here
    }
}
