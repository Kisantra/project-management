<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Activitylog\LogOptions;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use App\Traits\Trackable;
use App\Support\Access\PathPermission;
use Illuminate\Support\Str;
use App\Support\Ui\Tone;
use Carbon\CarbonInterface;

class Project extends Model
{
    use HasFactory;

    use Trackable;

    use LogsActivity;

    protected $fillable = ['client_id', 'parent_project_id', 'department_id', 'name', 'description', 'status'];

    protected $casts = [
        'due_date' => 'date',
        'deliverable_files' => 'array', // Make sure this is present
    ];

    // Auto-logging events
    protected static function booted()
    {
        static::created(function ($project) {
            $project->logActivity(
                'project_created',
                "Proyek '{$project->name}' telah dibuat untuk klien {$project->client->name}"
            );
        });

        static::updated(function ($project) {
            if ($project->wasChanged('status')) {
                $project->logActivity(
                    'project_status_changed',
                    "Status proyek '{$project->name}' diubah dari {$project->getOriginal('status')} menjadi {$project->status}"
                );

                // Sync status to linked daily tasks based on the project status
                // category (so any user-created status still routes correctly).
                $taskStatus = match ($project->statusRecord?->category) {
                    'not_started' => 'pending',
                    'active'      => 'in_progress',
                    'done'        => 'completed',
                    'closed'      => 'cancelled',
                    default       => null,
                };

                if ($taskStatus) {
                    $project->dailyTasks()
                        ->whereNotIn('status', ['completed', 'cancelled'])
                        ->update(['status' => $taskStatus]);
                }
            }

            if ($project->wasChanged('priority')) {
                $project->logActivity(
                    'project_priority_changed',
                    "Prioritas proyek '{$project->name}' diubah dari {$project->getOriginal('priority')} menjadi {$project->priority}"
                );
            }
        });

        static::deleted(function ($project) {
            $project->logActivity(
                'project_deleted',
                "Proyek '{$project->name}' telah dihapus"
            );
        });
    }

    public function calendarEvents(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(CalendarEvent::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'description', 'priority', 'type', 'due_date', 'status'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->setDescriptionForEvent(function (string $eventName) {
                $clientName = $this->client->name ?? 'Klien';

                return match ($eventName) {
                    'created' => "[{$clientName}] 📂 PROYEK BARU: {$this->name} | Prioritas: {$this->priority}",
                    'updated' => match ($this->statusRecord?->category) {
                            'done'        => "[{$clientName}] ✅ PROYEK SELESAI: {$this->name}",
                            'active'      => "[{$clientName}] ⚡ PROYEK AKTIF: {$this->name}",
                            'closed'      => "[{$clientName}] ❌ PROYEK DIBATALKAN: {$this->name}",
                            'not_started' => "[{$clientName}] 📋 PROYEK BARU: {$this->name}",
                            default       => "[{$clientName}] Proyek {$this->name} diperbarui"
                        },
                    'deleted' => "[{$clientName}] 🗑️ PROYEK DIHAPUS: {$this->name}",
                    default => "[{$clientName}] Proyek {$this->name} telah di{$eventName}"
                };
            });
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function parentProject(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'parent_project_id');
    }

    public function childProjects(): HasMany
    {
        return $this->hasMany(Project::class, 'parent_project_id');
    }

    /** Department boundary for internal project reads. Module and action permissions apply separately. */
    public function scopeInStaffWorkspace(Builder $query, ?User $user): Builder
    {
        $department = $user?->activeWorkspace()?->department_id;
        if (! $department || $user->departmentBlocks('projects')) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where($query->qualifyColumn('department_id'), $department);
    }

    /** Visible project details, including roles granted access to individual records. */
    public function scopeReadableByStaff(Builder $query, ?User $user): Builder
    {
        $query->inStaffWorkspace($user);
        if (! $user?->hasProjectWorkspace() || $user->isSuperAdmin()) {
            return $query;
        }

        $patterns = $user->getAllPermissions()->flatMap(fn ($p) => PathPermission::patterns($p->http_path))->unique();
        $ids = [];
        foreach ($patterns as $pattern) {
            if (str_ends_with($pattern, '/*')) {
                if (Str::is(substr($pattern, 0, -2), 'projects')) {
                    return $query;
                }
                continue;
            }
            if (in_array($pattern, ['projects*', '*'], true)) {
                return $query;
            }
            if (preg_match('~^projects/([0-9]+)$~D', $pattern, $match)) {
                $ids[] = $match[1];
            } elseif (str_contains($pattern, '*') && substr_count($pattern, '/') <= 1 && Str::is(explode('/', $pattern)[0], 'projects')) {
                // Custom globs use the same matcher as opening a project directly.
                $ids = self::inStaffWorkspace($user)->pluck('id')
                    ->filter(fn ($id) => $patterns->contains(fn ($p) => PathPermission::matches($p, "projects/$id")))
                    ->all();
                break;
            }
        }

        return $query->whereIntegerInRaw($query->qualifyColumn('id'), $ids);
    }

    /** Validate an optional project selected in another module before saving its record. */
    public static function authorizeSelection(?User $viewer, ?int $projectId): void
    {
        if ($projectId !== null) {
            abort_unless(static::readableByStaff($viewer)->whereKey($projectId)->exists(), 404);
        }
    }

    public function isReadableBy(?User $user): bool
    {
        return $this->isInStaffWorkspace($user) && PathPermission::allows($user, 'projects/'.$this->getKey());
    }

    public function isInStaffWorkspace(?User $user): bool
    {
        return $this->department_id !== null
            && $this->department_id == $user?->activeWorkspace()?->department_id
            && ! $user->departmentBlocks('projects');
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * The full status definition row (label, color, shape, category).
     * Joined by string key — see project_statuses.key.
     */
    public function statusRecord()
    {
        return $this->belongsTo(ProjectStatus::class, 'status', 'key');
    }

    /**
     * Is this project's current status in the given category?
     * Pass one of ProjectStatus::CATEGORY_* constants.
     */
    public function isInStatusCategory(string $category): bool
    {
        return $this->statusRecord?->category === $category;
    }

    public function steps()
    {
        return $this->hasMany(ProjectStep::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_projects')
            ->withPivot('role')
            ->withTimestamps();
    }

    public function userProject(): HasMany
    {
        return $this->hasMany(UserProject::class);
    }

    public function workingPapers(): HasMany
    {
        return $this->hasMany(WorkingPaper::class);
    }

    public function dailyTasks(): HasMany
    {
        return $this->hasMany(DailyTask::class);
    }

    public function notes(): HasMany
    {
        return $this->hasMany(ProjectNote::class)->latest();
    }

    public function chatThreads(): HasMany
    {
        return $this->hasMany(ChatThread::class);
    }

    public function sop(): BelongsTo
    {
        return $this->belongsTo(Sop::class);
    }

    public function pic(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pic_id');
    }

    public function userProjects()
    {
        return $this->hasMany(UserProject::class);
    }

    public function teamMembers()
    {
        return $this->belongsToMany(User::class, 'user_projects')
            ->withPivot('role', 'specializations', 'assigned_date')
            ->withTimestamps();
    }

    /**
     * Get formatted deliverable files with full URLs
     */
    public function getDeliverableFilesWithUrlsAttribute(): array
    {
        if (!$this->deliverable_files) {
            return [];
        }

        return collect($this->deliverable_files)->map(function ($file) {
            return [
                'name' => $file['name'] ?? basename($file['path'] ?? ''),
                'path' => $file['path'] ?? null,
                'url' => isset($file['path']) ? \Storage::disk('public')->url($file['path']) : null,
                'size' => $file['size'] ?? null,
                'type' => $file['type'] ?? null,
                'uploaded_at' => $file['uploaded_at'] ?? null,
            ];
        })->toArray();
    }

    /**
     * Client-facing status label (Bahasa Indonesia).
     *
     * Known seeded statuses keep their specific phrasing for continuity.
     * Anything else (a user-created status) falls back to the category label.
     */
    public function getClientStatusLabelAttribute(): string
    {
        $specific = match ($this->status) {
            'draft'              => 'Belum Dimulai',
            'analysis'           => 'Sedang Dianalisis',
            'in_progress'        => 'Sedang Dikerjakan',
            'review'             => 'Dalam Review',
            'completed'          => 'Selesai',
            'completed_not_paid' => 'Selesai (Belum Dibayar)',
            'canceled'           => 'Dibatalkan',
            default              => null,
        };
        if ($specific !== null) return $specific;

        return match ($this->statusRecord?->category) {
            'not_started' => 'Belum Dimulai',
            'active'      => 'Sedang Dikerjakan',
            'done'        => 'Selesai',
            'closed'      => 'Dibatalkan',
            default       => $this->statusRecord?->label ?? ucfirst($this->status),
        };
    }

    public function getStatusToneAttribute(): string
    {
        return Tone::forProjectStatus($this->statusRecord, $this->status);
    }

    public function getStatusLabelAttribute(): string
    {
        return $this->statusRecord?->label ?? ucwords(str_replace('_', ' ', (string) $this->status));
    }

    public function getClientStatusColorAttribute(): string
    {
        return match ($this->status_tone) {
            Tone::NEUTRAL => 'gray',
            Tone::OUTLINE => 'blue',
            default => $this->status_tone,
        };
    }

    /**
     * A project is "active" when its status is not in the done or closed bucket.
     * Works for any user-created status in the active / not_started buckets.
     */
    public function isActive(): bool
    {
        $cat = $this->statusRecord?->category;
        return $cat !== 'done' && $cat !== 'closed';
    }

    /**
     * Get days until due date
     */
    public function getDaysUntilDueAttribute(): ?int
    {
        return $this->daysUntilDue(today());
    }

    public function daysUntilDue(CarbonInterface $asOf): ?int
    {
        // due_date is a calendar date. Time spent today must not shorten the interval.
        return $this->due_date ? (int) $asOf->copy()->startOfDay()->diffInDays($this->due_date, false) : null;
    }

    /**
     * Check if project has deliverables
     */
    public function hasDeliverables(): bool
    {
        return !empty($this->deliverable_files);
    }

    /**
     * Get deliverables count
     */
    public function getDeliverablesCountAttribute(): int
    {
        return count($this->deliverable_files ?? []);
    }

}
