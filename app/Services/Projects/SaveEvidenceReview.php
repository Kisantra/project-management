<?php

declare(strict_types=1);

namespace App\Services\Projects;

use App\Models\Project;
use App\Models\User;
use App\Models\WorkingPaper;
use App\Services\AI\EvidenceContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SaveEvidenceReview
{
    public static function save(int $paperId, User $user, int $issueId, array $fileIds, string $fingerprint, array $notes): void
    {
        DB::transaction(function () use ($paperId, $user, $issueId, $fileIds, $fingerprint, $notes) {
            $projectId = WorkingPaper::findOrFail($paperId)->project_id;
            $project = Project::lockForUpdate()->findOrFail($projectId);
            $project->workingPapers()->whereIn('index_code', ['B', 'A-1'])->lockForUpdate()->get();
            $context = new EvidenceContext($paperId, $user);
            $packet = $context->packet($issueId, $fileIds, false);
            if (! hash_equals($fingerprint, $packet['fingerprint'])) {
                throw ValidationException::withMessages(['files' => 'Sumber berubah. Periksa kembali poin dan lampiran sebelum menganalisis ulang.']);
            }
            $files = $context->files->only($fileIds)->keyBy('index_code');
            abort_unless($notes && ! array_diff_key($notes, $files->all()), 403);
            foreach ($notes as $code => $text) {
                $file = $files->get($code);
                $addition = trim($text);
                $combined = trim($file->proves."\n\n".$addition);
                if ($addition === '' || mb_strlen($combined) > 3000 || str_contains((string) $file->proves, $addition)) {
                    throw ValidationException::withMessages(['notes' => "Periksa catatan $code. Hindari catatan kosong atau duplikat dan batasi hingga 3.000 karakter termasuk catatan lama."]);
                }
                $file->update(['proves' => $combined]);
                $file->issues()->syncWithoutDetaching([$issueId]);
            }
            $paper = $context->paper;
            $paper->prepared_by ??= $user->id;
            $paper->lock_version++;
            $paper->save();
            if ($context->source->editable()) {
                $context->source->increment('lock_version');
            }
            $project->logActivity('working_paper_updated', 'B · Menambahkan hasil tinjauan bukti ke '.implode(', ', array_keys($notes)).' untuk poin '.$packet['case']['poin']);
        });
    }
}
