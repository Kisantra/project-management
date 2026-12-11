<?php

namespace App\Services\Projects;

use App\Models\Department;
use App\Models\Project;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ProjectDepartmentAssignment
{
    private function activeClientProjects(): Builder
    {
        return Project::query()
            ->join('clients', 'clients.id', '=', 'projects.client_id')
            ->where('clients.status', 'Active');
    }

    public function groups(): Collection
    {
        return $this->activeClientProjects()
            ->leftJoin('sops', 'sops.id', '=', 'projects.sop_id')
            ->orderByRaw('sops.id IS NULL')
            ->orderBy('sops.sort_order')->orderBy('sops.name')
            ->orderBy('clients.name')->orderBy('projects.name')->orderBy('projects.id')
            ->get(['projects.id', 'projects.name', 'projects.sop_id', 'projects.department_id',
                'clients.name as client_name', 'sops.name as sop_name'])
            ->groupBy('sop_id');
    }

    public function apply(array $changes): void
    {
        DB::transaction(function () use ($changes) {
            // The locking join also protects client eligibility until the batch commits.
            $projects = $this->activeClientProjects()
                ->whereIn('projects.id', array_column($changes, 'id'))
                ->orderBy('projects.id')->lockForUpdate()->get(['projects.*'])->keyBy('id');
            abort_if($projects->count() !== count($changes), 409, 'Daftar proyek klien aktif telah berubah. Muat ulang halaman.');

            $targets = collect($changes)->pluck('department_id')->filter()->unique();
            $available = Department::whereKey($targets->all())->orderBy('id')->sharedLock()->pluck('id');
            abort_if($targets->diff($available)->isNotEmpty(), 409, 'Daftar departemen telah berubah. Muat ulang halaman.');

            foreach ($changes as $change) {
                $project = $projects->get($change['id']);
                $current = $project->department_id === null ? null : (int) $project->department_id;
                $target = $change['department_id'] === null ? null : (int) $change['department_id'];
                $original = $change['original_department_id'] === null ? null : (int) $change['original_department_id'];
                if ($current === $target) {
                    continue;
                }
                abort_if($current !== $original, 409, "Departemen proyek #{$project->id} telah berubah. Muat ulang halaman.");

                $project->update(['department_id' => $target]);
                activity()->performedOn($project)->event('department_changed')
                    ->withProperties(['old' => ['department_id' => $current], 'attributes' => ['department_id' => $target]])
                    ->log('Departemen proyek diubah melalui halaman pembagian departemen.');
            }
        }, 3);
    }
}
