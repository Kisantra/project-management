<?php

declare(strict_types=1);

namespace App\Services\Projects;

use App\Models\Project;
use App\Models\User;
use App\Models\WorkingPaper;
use App\Services\AI\RiskReviewContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SaveRiskReview
{
    public static function save(int $paperId, User $user, int $issueId, array $selection, string $hash, array $result, array $decision): void
    {
        DB::transaction(function () use ($paperId, $user, $issueId, $selection, $hash, $result, $decision) {
            $projectId = WorkingPaper::whereKey($paperId)->value('project_id');
            $project = Project::lockForUpdate()->findOrFail($projectId);
            $project->workingPapers()->whereIn('index_code', ['X-1', 'A-1', 'B', 'D-1', 'E-1', 'K-1', 'T-1', 'S-1', 'R-1'])
                ->orderBy('id')->lockForUpdate()->get();
            $context = new RiskReviewContext($paperId, $user);
            $paper = $context->paper;
            $source = $context->sources($issueId);
            $packet = $context->packet($source, $selection);
            if (! hash_equals($hash, $packet['hash'])) {
                throw ValidationException::withMessages(['source' => 'Data berubah. Muat ulang sumber sebelum melanjutkan.']);
            }
            $target = $decision['target'];
            if ($source['existing']) {
                if (! isset($source['existing'][$target]) || ! $decision['replace']) {
                    throw ValidationException::withMessages(['replace' => 'Pilih dan konfirmasikan risiko yang akan diperbarui.']);
                }
                $record = $paper->riskItems()->where('case_issue_id', $issueId)->lockForUpdate()->findOrFail($target);
            } else {
                abort_if($target !== null, 403);
                $record = $paper->riskItems()->make(['case_issue_id' => $issueId]);
            }
            $selected = $decision['selected'];
            $simulations = RiskSimulation::verified($source, $decision['scenarios'], $selected);
            if ($selected !== '') {
                $record->potential_principal = $simulations[$selected]['potential_principal'];
                $record->potential_penalty = $simulations[$selected]['potential_penalty'];
            }
            $record->title = $source['row']['title'];
            $record->recommendation = $decision['strategy'];
            $record->survival_chance = $decision['chance'] ?: null;
            $impact = ! $record->exists || $record->isDirty(['potential_principal', 'potential_penalty']);
            $record->save();

            $content = $paper->content ?? [];
            $content['risk_reviews'][$record->id] = [
                'issue_id' => $issueId, 'date' => now()->format('d/m/Y'), 'analysis' => $result,
                'figures' => $packet['input']['angka'], 'scenarios' => $simulations, 'selected' => $selected,
            ];
            $paper->content = $content;
            $paper->prepared_by ??= $user->id;
            $paper->lock_version++;
            $paper->save();
            if ($impact) {
                RiskPaper::touchSummary($paper);
            }
            $project->logActivity('working_paper_updated', 'X-1 · Tinjauan risiko poin '.$source['row']['number'].' disimpan. Sumber '.implode(', ', array_keys($packet['input']['sumber'])).'.');
        });
    }
}
