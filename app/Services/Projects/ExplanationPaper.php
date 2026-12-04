<?php

namespace App\Services\Projects;

use App\Models\CaseEvidence;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkingPaper;
use App\Models\WorkingPaperIssueExplanation;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class ExplanationPaper
{
    public const HEADER_FIELDS = ['tax_year', 'objective', 'procedures', 'data_sources', 'conclusion'];

    public const VERIFY_ROLES = ['verificator', 'super-admin'];

    public const APPROVE_ROLES = ['project-manager', 'direktur', 'super-admin'];

    public static function canWrite(Project $project, User $user): bool
    {
        return $user->hasAnyRole([...self::APPROVE_ROLES, 'verificator'])
            || $user->id == $project->pic_id
            || $project->userProject()->where('user_id', $user->id)->exists();
    }

    /** The same representation drives the live worksheet and every submitted revision. */
    public static function contents(WorkingPaper $paper, bool $archive = false): array
    {
        $paper->loadMissing('explanations.issue.evidence.clientDocument', 'explanations.issue.evidence.submittedDocument');
        $points = [];
        foreach ($paper->explanations as $row) {
            $issue = $row->issue;
            $evidence = [];
            foreach ($issue->evidence as $file) {
                $item = $file->only(['id', 'index_code', 'name', 'proves', 'origin', 'pages']);
                if ($archive) {
                    $item['archive'] = self::archive($paper, $file);
                }
                $evidence[] = $item;
            }
            $points[] = $issue->only(['id', 'number', 'title', 'djp_question', 'amount_type', 'disputed_amount'])
                + $row->only([...array_keys(WorkingPaperIssueExplanation::FIELDS), 'analysis_markup', 'supporting_table'])
                + ['evidence' => $evidence];
        }

        return [
            'header' => $paper->only(self::HEADER_FIELDS) + ['case_summary' => $paper->content['case_summary'] ?? ''],
            'points' => $points,
        ];
    }

    public static function archive(WorkingPaper $paper, CaseEvidence $evidence): array
    {
        [$disk, $path] = $evidence->location();

        return self::archiveFile($paper, $disk, $path, $evidence->index_code);
    }

    public static function archiveFile(WorkingPaper $paper, string $disk, ?string $path, string $label): array
    {
        $storage = Storage::disk('local');
        $directory = 'working-papers/'.$paper->project_id.'/archive';
        File::ensureDirectoryExists($storage->path($directory));
        $tmp = tempnam($storage->path($directory), 'wp-');
        try {
            if (! $path || ! Storage::disk($disk)->exists($path) || ! copy(Storage::disk($disk)->path($path), $tmp)) {
                throw ValidationException::withMessages(['paper' => "Berkas {$label} belum tersedia untuk diarsipkan."]);
            }
            $key = $directory.'/'.hash_file('sha256', $tmp);
            if (! $storage->exists($key) && ! rename($tmp, $storage->path($key))) {
                throw ValidationException::withMessages(['paper' => 'Gagal menyimpan salinan bukti. Coba lagi.']);
            }

            return ['path' => $key, 'extension' => pathinfo($path, PATHINFO_EXTENSION)];
        } finally {
            if (is_file($tmp)) {
                unlink($tmp);
            }
        }
    }

    public static function submit(WorkingPaper $paper, User $user): void
    {
        if ($paper->type === 'evidence_index') {
            $snapshot = EvidenceIndex::contents($paper->project, $paper);
            if (! $snapshot['items']) {
                throw ValidationException::withMessages(['paper' => 'Tambahkan setidaknya satu bukti sebelum mengajukan register.']);
            }
        } elseif ($paper->type === 'data_request') {
            $snapshot = DataRequestPaper::contents($paper, true);
            if (! $snapshot['rows']) {
                throw ValidationException::withMessages(['paper' => 'Tambahkan permintaan dokumen sebelum mengajukan D-1.']);
            }
        } elseif ($paper->type === 'coretax') {
            $snapshot = CoretaxPaper::contents($paper, true);
            if (! $snapshot['months'] && ! $snapshot['slips']) {
                throw ValidationException::withMessages(['paper' => 'Catat setidaknya satu masa atau bukti potong sebelum mengajukan C-1.']);
            }
        } else {
            $snapshot = self::contents($paper, true);
            if (! $snapshot['points']) {
                throw ValidationException::withMessages(['paper' => 'Tambahkan setidaknya satu poin sebelum mengajukan lembar.']);
            }
        }
        $paper->revisions()->create([
            'revision_number' => $paper->revision_number, 'snapshot' => $snapshot,
            'submitted_by' => $user->id, 'submitted_at' => now(),
        ]);
        $paper->status = 'submitted';
    }

    public static function review(WorkingPaper $paper, User $user, bool $return, ?string $note): void
    {
        $first = $paper->status === 'submitted';
        abort_unless(($first || $paper->status === 'reviewed') && $user->hasAnyRole($first ? self::VERIFY_ROLES : self::APPROVE_ROLES), 403);
        $result = $return ? 'returned' : ($first ? 'reviewed' : 'approved');
        $paper->revisions()->where('revision_number', $paper->revision_number)->firstOrFail()->reviews()->create([
            'step_number' => $first ? 1 : 2, 'reviewer_id' => $user->id,
            'action' => $result, 'note' => $note, 'acted_at' => now(),
        ]);
        $paper->status = $result;
        if ($return) {
            $paper->revision_number++;
        }
    }
}
