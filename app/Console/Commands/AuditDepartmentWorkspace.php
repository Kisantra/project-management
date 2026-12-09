<?php

namespace App\Console\Commands;

use App\Models\Workspace;
use App\Models\Project;
use App\Models\User;
use App\Support\Access\PathPermission;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class AuditDepartmentWorkspace extends Command
{
    protected $signature = 'workspace:audit
        {--details : Tampilkan ID dan nama untuk pemetaan oleh admin}
        {--user= : Simulasikan batas departemen untuk satu ID pengguna}';

    protected $description = 'Periksa kesiapan data workspace departemen tanpa mengubah hak akses atau data.';

    public function handle(): int
    {
        $userId = $this->option('user');
        if ($userId !== null) {
            $user = ctype_digit($userId) ? User::find($userId) : null;
            if (! $user) {
                $this->error('ID pengguna tidak ditemukan.');

                return self::FAILURE;
            }

            $projects = Project::inStaffWorkspace($user);
            $this->line("Simulasi akun #{$user->id} · {$projects->count()} proyek dalam cakupan departemen.");
            $this->line('Jumlah ini dihitung sebelum izin baca per proyek dan filter daftar. Akun portal memakai aturan portal tersendiri.');
            if ($this->option('details')) {
                $this->listRecords($projects, 'Proyek dalam cakupan');
            }

            return self::SUCCESS;
        }

        $staff = User::query()->where('status', 'active')->whereDoesntHave(
            'roles', fn (Builder $roles) => $roles->whereIn('name', ['client', PathPermission::SUPER_ADMIN_ROLE])
        );
        $projects = Project::selectRaw('department_id, count(*) as total')->groupBy('department_id')->pluck('total', 'department_id');
        $workspaces = Workspace::with('department:id,name')->withCount([
            'members as active_members' => fn (Builder $query) => $query->internalStaff(),
        ])->orderBy('name')->get();
        $this->table(['Workspace', 'Departemen', 'Anggota aktif', 'Proyek'], $workspaces->map(fn (Workspace $workspace) => [
            $workspace->name, $workspace->department->name, $workspace->active_members, $projects[$workspace->department_id] ?? 0,
        ]));

        $missingUsers = $staff->whereDoesntHave('workspaces');
        $missingProjects = Project::whereNull('department_id')->orWhereNotIn('department_id', Workspace::select('department_id'));
        $unavailableAssignments = DB::table('user_projects as team')
            ->join('projects as p', 'p.id', '=', 'team.project_id')->join('users as u', 'u.id', '=', 'team.user_id')
            ->whereIn('u.id', User::internalStaff()->whereDoesntHave('roles', fn ($q) => $q->where('name', PathPermission::SUPER_ADMIN_ROLE))->select('users.id'))
            ->whereNotExists(fn ($q) => $q->from('workspace_user as wu')->join('workspaces as w', 'w.id', '=', 'wu.workspace_id')
                ->whereColumn('wu.user_id', 'team.user_id')->whereColumn('w.department_id', 'p.department_id'));
        $this->line('Staf aktif tanpa workspace: '.$missingUsers->count());
        $this->line('Proyek tanpa workspace: '.$missingProjects->count());
        $this->line('Penugasan tim tanpa keanggotaan workspace proyek: '.$unavailableAssignments->count());

        if ($this->option('details')) {
            $this->listRecords($missingProjects, 'Proyek yang perlu pemetaan');
            $this->listRecords($missingUsers, 'Staf yang perlu workspace');
            $this->table(['ID proyek', 'Nama proyek', 'ID staf', 'Nama staf'], $unavailableAssignments
                ->orderBy('p.id')->orderBy('u.id')->get(['p.id', 'p.name', 'u.id as user_id', 'u.name as user_name'])
                ->map(fn ($row) => [$row->id, $row->name, $row->user_id, $row->user_name]));
        }

        return self::SUCCESS;
    }

    private function listRecords(Builder $query, string $title): void
    {
        $this->info($title);
        $this->table(['ID', 'Nama'], $query->orderBy('id')->get(['id', 'name'])
            ->map(fn ($record) => [$record->id, $record->name]));
    }
}
