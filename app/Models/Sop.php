<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Sop extends Model
{
    use HasFactory;

    protected $casts = [
        'sort_order' => 'integer',
        'working_paper_codes' => 'array',
    ];

    protected static function booted(): void
    {
        static::saving(function (Sop $sop) {
            if ($sop->isDirty('working_paper_codes') && ! in_array('L', $sop->working_paper_codes ?? [], true)) {
                $sop->working_paper_framework = null;
            }
        });

        // New SOPs join the end of the admin-defined order.
        static::creating(function (Sop $sop) {
            if (! $sop->sort_order) {
                $sop->sort_order = (int) static::query()->max('sort_order') + 1;
            }
        });
    }

    /** Admin-defined order (SOP page), then name for equal positions. */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    public function latestProject(): HasOne
    {
        return $this->hasOne(Project::class)->latestOfMany('created_at');
    }

    public function workingPaperDefinitions(): array
    {
        return array_intersect_key(WorkingPaper::SHEETS, array_flip($this->working_paper_codes ?? []));
    }

    public function projectChecklist(): array
    {
        $this->loadMissing('steps.tasks', 'steps.requiredDocuments');

        return $this->steps->map(fn (SopStep $step) => [
            'name' => $step->name,
            'tasks' => $step->tasks->map->only(['title'])->values()->all(),
            'requiredDocuments' => $step->requiredDocuments->map->only(['name'])->values()->all(),
        ])->values()->all();
    }

    public function steps(): HasMany
    {
        return $this->hasMany(SopStep::class, 'sop_id')->orderBy('order');
    }
}
