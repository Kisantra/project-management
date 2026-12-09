<?php

namespace App\Traits;

use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

trait ScopesLinkedProject
{
    /** Keep the module's own access rules for records created without a project. */
    public function scopeInProjectWorkspace(Builder $query, ?User $viewer): Builder
    {
        $column = $query->qualifyColumn('project_id');

        return $query->where(fn ($rows) => $rows->whereNull($column)
            ->orWhereIn($column, Project::readableByStaff($viewer)->select('projects.id')));
    }
}
