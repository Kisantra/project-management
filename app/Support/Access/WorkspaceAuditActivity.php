<?php

namespace App\Support\Access;

use App\Models\ClientCommunication;
use App\Models\ClientDocumentRequirement;
use App\Models\DailyTask;
use App\Models\Project;
use App\Models\ProjectStep;
use App\Models\RequiredDocument;
use App\Models\SubmittedDocument;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkingPaper;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Activitylog\Models\Activity;

final class WorkspaceAuditActivity
{
    /** Raw audit entries can embed project names or document contents in their properties. */
    public static function query(User $viewer): Builder
    {
        $logs = Activity::query();
        if (! $viewer->hasProjectWorkspace()) {
            return $logs->whereRaw('1 = 0');
        }

        $projects = Project::readableByStaff($viewer)->select('projects.id');
        $subjects = [
            Project::class => $projects,
            ProjectStep::class => ProjectStep::whereIn('project_id', $projects),
            Task::class => Task::whereHas('projectStep', fn ($steps) => $steps->whereIn('project_id', $projects)),
            ClientCommunication::class => ClientCommunication::whereIn('project_id', $projects),
            DailyTask::class => DailyTask::whereIn('project_id', $projects),
            RequiredDocument::class => RequiredDocument::whereHas('projectStep', fn ($steps) => $steps->whereIn('project_id', $projects)),
            SubmittedDocument::class => SubmittedDocument::whereHas('requiredDocument.projectStep', fn ($steps) => $steps->whereIn('project_id', $projects)),
            ClientDocumentRequirement::class => ClientDocumentRequirement::whereHas('group', fn ($groups) => $groups
                ->whereIn('working_paper_id', WorkingPaper::whereIn('project_id', $projects)->select('id'))),
        ];

        return $logs->where(function ($rows) use ($subjects) {
            foreach ($subjects as $subject => $query) {
                $rows->orWhere(fn ($type) => $type->where('subject_type', (new $subject)->getMorphClass())
                    ->whereIn('subject_id', $query->select('id')));
            }
        });
    }
}
