<?php

declare(strict_types=1);

namespace App\Services\Projects;

use App\Models\Project;
use App\Models\User;
use App\Models\WorkingPaper;
use App\Services\AI\DataRequestAssistant;
use App\Services\AI\DataRequestContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SaveDataRequestPlan
{
    public static function save(int $paperId, User $user, string $hash, array $suggestions, array $selected, array $edits): int
    {
        $projectId = WorkingPaper::findOrFail($paperId)->project_id;

        return DB::transaction(function () use ($projectId, $paperId, $user, $hash, $suggestions, $selected, $edits) {
            // Take the project lock before opening a consistent read on MySQL.
            $project = Project::lockForUpdate()->findOrFail($projectId);
            $all = $project->workingPapers()->orderBy('id')->lockForUpdate()->get();
            $d = $all->find($paperId) ?? abort(404);
            $d->setRelation('project', $project);
            $d->requestGroup()->lockForUpdate()->first();
            DataRequestPaper::lockRequestSources($d);
            $context = new DataRequestContext($paperId, $user);
            $snapshot = $context->snapshot();
            if (! $snapshot['available'] || ! hash_equals($hash, $snapshot['hash'])) {
                throw ValidationException::withMessages(['selection' => 'Data berubah. Periksa kembali penerimaan dokumen dan ulangi analisis.']);
            }
            $items = DataRequestPlan::classify($snapshot, $suggestions);
            $list = DataRequestPlan::select($snapshot, $items, $selected, $edits);
            $new = array_filter($list, fn ($item) => $item['mode'] === 'new');
            if (! $new) {
                throw ValidationException::withMessages(['selection' => 'Tidak ada permintaan baru yang dipilih.']);
            }
            $paper = $context->paper;
            $group = DataRequestPaper::group($paper, $user->id);
            $content = $paper->content ?? [];
            foreach ($new as $item) {
                $request = $group->requirements()->create([
                    'client_id' => $project->client_id, 'created_by' => $user->id,
                    'name' => $item['name'], 'description' => $item['period']."\n".$item['description'],
                    'status' => 'pending', 'receipt_status' => 'pending', 'is_required' => $item['required'], 'due_date' => $group->due_date,
                ]);
                $content['request_reviews'][$request->id] = [
                    'priority' => DataRequestAssistant::PRIORITIES[$item['priority']],
                    'points' => 'Poin '.implode(', ', array_map(fn ($key) => substr($key, 1), $item['points'])),
                    'reason' => $item['reason'],
                ];
            }
            $paper->content = $content;
            $paper->prepared_by ??= $user->id;
            $paper->lock_version++;
            $paper->save();
            $project->logActivity('working_paper_updated', 'D-1 · Menyetujui '.count($new).' permintaan data baru untuk portal klien.');
            DataRequestPaper::refreshPortalAfterCommit($group);

            return count($new);
        });
    }
}
