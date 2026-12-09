<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class Department extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'blocked_modules', 'workspace_label'];

    protected $casts = ['blocked_modules' => 'array'];

    protected static function booted(): void
    {
        static::saving(function (Department $department) {
            if (! $department->isDirty('name')) {
                return;
            }

            $reserved = ['tax audit' => 'tax_audit', 'tax compliance' => 'tax_compliance', 'tax complience' => 'tax_compliance'];
            $key = $reserved[strtolower(trim((string) $department->name))] ?? null;
            if ($key !== null && $key !== $department->workspace_key) {
                throw ValidationException::withMessages(['name' => 'Nama ini sudah digunakan untuk workspace pajak khusus.']);
            }
        });
        static::deleting(function (Department $department) {
            if ($department->workspace()->exists()) {
                throw ValidationException::withMessages(['name' => 'Hapus workspace departemen ini terlebih dahulu.']);
            }
            if ($department->workspace_key !== null) {
                throw ValidationException::withMessages(['name' => 'Departemen pemilik workspace pajak khusus harus tetap tersedia.']);
            }
        });
    }

    public function scopeForProjectReader(Builder $query, User $user): Builder
    {
        return $query->whereKey($user->activeWorkspace()?->department_id ?? 0);
    }

    public function workspace(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Workspace::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
