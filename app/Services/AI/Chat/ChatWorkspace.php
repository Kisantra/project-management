<?php

declare(strict_types=1);

namespace App\Services\AI\Chat;

use App\Models\Project;
use App\Models\TaxConversation;
use App\Models\User;
use App\Models\WorkingPaper;
use App\Services\AI\WorkingPaperContext;
use App\Services\Projects\ExplanationPaper;
use App\Support\Access\PathPermission;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

final class ChatWorkspace
{
    public readonly int $id;

    public readonly CarbonImmutable $today;

    /** @var Collection<int, Project> */
    public readonly Collection $projects;

    private array $projectLabels = [];

    /** @var array<string, array{label:string, group:string, project?:int, client?:int, sheet?:string}> */
    public array $options = [
        'auto' => ['label' => 'Otomatis', 'group' => 'Pencarian', 'detail' => 'Cari di proyek yang dapat Anda akses.'],
        'general' => ['label' => 'Umum', 'group' => 'Umum'],
    ];

    public static function allowed(?User $user): bool
    {
        return WorkingPaperContext::enabled() && $user?->hasProjectWorkspace() && $user->activeWorkspace()
            && PathPermission::allows($user, 'tax-chat')
            && ($user->isSuperAdmin() || $user->can('tax-chat.*'));
    }

    public function __construct(public readonly User $user)
    {
        abort_unless(self::allowed($user), 403);
        $this->id = $user->activeWorkspace()->id;
        $this->today = today(config('app.timezone'))->toImmutable();

        // Only projects this staff member can both read and use with the working-paper assistants.
        $query = Project::readableByStaff($user)->whereHas('client', fn ($q) => $q->where('status', '!=', 'Inactive'));
        if (! $user->hasAnyRole([...ExplanationPaper::APPROVE_ROLES, 'verificator'])) {
            $query->where(fn ($q) => $q->where('pic_id', $user->id)
                ->orWhereHas('userProject', fn ($member) => $member->where('user_id', $user->id)));
        }
        $this->projects = $query->with(['client:id,name', 'statusRecord', 'workingPapers' => fn ($q) => $q->where('is_listed', true)
            ->select(['id', 'project_id', 'type', 'index_code', 'tax_year', 'status', 'revision_number', 'lock_version'])])
            ->orderBy('id')->get(['id', 'client_id', 'department_id', 'status', 'name', 'due_date', 'priority', 'pic_id', 'updated_at'])->keyBy('id');

        if ($this->projects->isNotEmpty()) {
            $this->options['all'] = ['label' => 'Semua proyek saya', 'group' => 'Portofolio'];
        }
        $names = $this->projects->countBy('name');
        foreach ($this->projects as $project) {
            $client = $project->client;
            $this->projectLabels[$project->id] = $names[$project->name] > 1
                ? $project->name.' · '.$client->name : $project->name;
            $this->options["client:$client->id"] = ['label' => $client->name, 'client' => $client->id, 'group' => 'Klien'];
            $this->options["project:$project->id"] = ['label' => $project->name, 'project' => $project->id,
                'group' => 'Proyek', 'detail' => $client->name];
            foreach (WorkingPaper::inWorkspaceOrder($project->workingPapers) as $code => $paper) {
                $this->options["sheet:$project->id:$code"] = ['label' => $paper->index_code.' · '.WorkingPaper::SHEETS[$code]['label'],
                    'project' => $project->id, 'sheet' => $code, 'group' => 'Kertas kerja', 'detail' => $project->name.' · '.$paper->tax_year];
            }
        }
    }

    public function projectLabel(Project $project): string
    {
        return $this->projectLabels[$project->id];
    }

    public function selected(string $scope): Collection
    {
        $option = $this->options[$scope] ?? null;
        abort_unless($option, 403);

        return match (true) {
            $scope === 'general' => collect(),
            $scope === 'auto', $scope === 'all' => $this->projects,
            isset($option['client']) => $this->projects->where('client_id', $option['client']),
            default => $this->projects->only([$option['project']]),
        };
    }

    public function projectMap(string $scope): array
    {
        return $this->selected($scope)->pluck('client_id', 'id')->all();
    }

    public function conversations(): Builder
    {
        return TaxConversation::where('workspace_id', $this->id)->where('user_id', $this->user->id);
    }

    // A prior portfolio chat may contain material from projects no longer accessible.
    public function visible(TaxConversation $chat): bool
    {
        if (! isset($this->options[$chat->scope])) {
            return false;
        }
        foreach ($chat->project_map as $projectId => $clientId) {
            if ($this->projects->get($projectId)?->client_id !== $clientId) {
                return false;
            }
        }

        return true;
    }

    public function find(string $id, bool $lock = false): TaxConversation
    {
        $chat = $this->conversations()->when($lock, fn ($q) => $q->lockForUpdate())->findOrFail($id);
        abort_unless($this->visible($chat), 404);

        return $chat;
    }
}
