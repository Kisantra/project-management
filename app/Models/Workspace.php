<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Storage;

class Workspace extends Model
{
    public const AVATAR_DISK = 'workspace-avatars';

    protected $fillable = ['department_id', 'name', 'hidden_menus', 'avatar_path'];
    protected $casts = ['hidden_menus' => 'array'];

    public const MENUS = [
        'projects' => 'Proyek', 'kalender' => 'Kalender', 'tax-reports' => 'Laporan pajak',
        'tax-chat' => 'Kisantra AI', 'daily-task-list' => 'Daftar tugas harian', 'daily-task-dashboard' => 'Dashboard tugas harian',
        'clients' => 'Klien', 'klien-masuk' => 'Klien masuk', 'client-communication' => 'Komunikasi klien',
        'client-chat' => 'Percakapan klien', 'client-groups' => 'Grup klien', 'user-clients' => 'Pengguna (penugasan klien)',
        'sops' => 'SOP', 'sop-legal-documents' => 'Dokumen legal SOP', 'departments' => 'Departemen',
        'project-statuses' => 'Status proyek', 'account-representatives' => 'Account Representative',
        'applications' => 'Aplikasi', 'pics' => 'Penanggung jawab', 'peran-izin' => 'Peran & izin',
        'active-users' => 'Currently Active Users', 'user-logs' => 'Pengguna Aktif', 'user-activities' => 'Log aktivitas', 'banner-manager' => 'Banner',
        'patch-notes' => 'Catatan pembaruan', 'suggestions' => 'Pengembangan Sistem', 'settings-hub' => 'Pengaturan aplikasi',
    ];

    protected static function booted(): void
    {
        static::updated(function (Workspace $workspace) {
            if ($workspace->wasChanged('avatar_path')) {
                $workspace->discardAvatarAfterCommit($workspace->getRawOriginal('avatar_path'));
            }
        });
        static::deleted(fn (Workspace $workspace) => $workspace->discardAvatarAfterCommit($workspace->avatar_path));
    }

    private function discardAvatarAfterCommit(?string $path): void
    {
        if ($path) {
            $this->getConnection()->afterCommit(fn () => Storage::disk(self::AVATAR_DISK)->delete($path));
        }
    }

    public static function menuForPath(string $path): string
    {
        $root = explode('/', trim($path, '/'))[0];

        return match ($root) {
            'project-details', 'project-steps', 'tasks', 'required-documents', 'project-dashboard' => 'projects',
            'dashboard-tax-report' => 'tax-reports',
            'client-communication.create' => 'client-communication',
            'site-settings', 'social-menu-settings', 'location-settings', 'pwa-settings-page' => 'settings-hub',
            default => $root,
        };
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'workspace_user');
    }

    public function scopeAvailableTo(Builder $query, User $user): Builder
    {
        if (! $user->hasProjectWorkspace()) {
            return $query->whereRaw('1 = 0');
        }

        return $query->when(! $user->isSuperAdmin(),
            fn ($workspaces) => $workspaces->whereHas('members', fn ($members) => $members->whereKey($user->id)));
    }
}
