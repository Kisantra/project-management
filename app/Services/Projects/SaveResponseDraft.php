<?php

declare(strict_types=1);

namespace App\Services\Projects;

use App\Models\Project;
use App\Models\User;
use App\Models\WorkingPaper;
use App\Services\AI\ResponseDraftContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SaveResponseDraft
{
    public static function save(int $paperId, User $user, int $issueId, array $selection, string $hash, string $argument, ?string $notes, bool $replace): void
    {
        DB::transaction(function () use ($paperId, $user, $issueId, $selection, $hash, $argument, $notes, $replace) {
            $project = Project::lockForUpdate()->findOrFail(WorkingPaper::findOrFail($paperId)->project_id);
            $project->workingPapers()->whereIn('index_code', ['T-1', 'A-1', 'B', 'E-1', 'K-1'])->lockForUpdate()->get();
            $context = new ResponseDraftContext($paperId, $user);
            $paper = $context->paper;
            $source = $context->sources($issueId);
            $packet = ResponseDraftContext::packet($source, $selection['codes'], $selection['amounts'], (int) $paper->tax_year);
            if (! hash_equals($hash, $packet['hash'])) {
                throw ValidationException::withMessages(['source' => 'Sumber berubah. Periksa versi terbaru sebelum menyusun ulang.']);
            }
            $response = ResponsePaper::responses($paper)->where('case_issue_id', $issueId)->lockForUpdate()->sole();
            if (filled($response->argument) && ! $replace) {
                throw ValidationException::withMessages(['replace' => 'Konfirmasi penggantian argumentasi yang lama.']);
            }
            $response->argument = trim($argument);
            if ($notes !== null) {
                $addition = trim($notes);
                $combined = trim($response->internal_note."\n\n".$addition);
                if (blank($addition) || mb_strlen($combined) > 15000 || str_contains((string) $response->internal_note, $addition)) {
                    throw ValidationException::withMessages(['notes' => 'Periksa catatan internal. Hindari duplikasi dan batasi gabungan catatan hingga 15.000 karakter.']);
                }
                $response->internal_note = $combined;
            }
            $response->save();
            $paper->prepared_by ??= $user->id;
            $paper->lock_version++;
            $paper->save();
            $project->logActivity('working_paper_updated', 'T-1 · Draf tanggapan poin '.$source['row']['number'].' diperiksa dan disimpan. Sumber '.implode(', ', array_keys($packet['input']['sumber'])).'.');
        });
    }
}
