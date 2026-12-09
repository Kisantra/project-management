<?php

namespace App\Services\Projects;

use App\Models\CaseEvidence;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkingPaper;
use App\Models\WorkingPaperIssueExplanation;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use League\Flysystem\FilesystemException;
use League\Flysystem\UnableToWriteFile;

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
        $source = $path ? Storage::disk($disk)->readStream($path) : null;
        if (! is_resource($source)) {
            throw ValidationException::withMessages(['paper' => "Berkas {$label} belum tersedia untuk diarsipkan."]);
        }

        $storage = Storage::disk('local');
        $archive = $storage->getDriver();
        $directory = 'working-papers/'.$paper->project_id.'/archive';
        $pending = $directory.'/.wp-'.Str::uuid();
        try {
            $size = fstat($source)['size'];
            $archive->writeStream($pending, $source, ['visibility' => 'private', 'directory_visibility' => 'private']);
            if ($archive->fileSize($pending) !== $size) {
                throw UnableToWriteFile::atLocation($pending, 'Ukuran salinan berbeda dari berkas sumber.');
            }
            $key = $directory.'/'.$archive->checksum($pending, ['checksum_algo' => 'sha256']);
            if (! $archive->fileExists($key)) {
                $archive->move($pending, $key);
            }

            return ['path' => $key, 'extension' => pathinfo($path, PATHINFO_EXTENSION)];
        } catch (FilesystemException $e) {
            Log::error('Gagal mengarsipkan lampiran kertas kerja.', [
                'paper_id' => $paper->id, 'directory' => $storage->path($directory), 'reason' => $e->getMessage(),
            ]);
            throw ValidationException::withMessages(['paper' => 'Pengajuan belum tersimpan. Minta admin memeriksa izin tulis dan ruang penyimpanan folder arsip proyek, lalu ajukan kembali.']);
        } finally {
            fclose($source);
            $storage->delete($pending);
        }
    }

    public static function submit(WorkingPaper $paper, User $user): void
    {
        if ($paper->type === 'evidence_index') {
            $snapshot = EvidenceIndex::contents($paper->project, $paper);
            if (! $snapshot['items']) {
                throw ValidationException::withMessages(['paper' => 'Tambahkan setidaknya satu bukti sebelum mengajukan register.']);
            }
        } elseif ($paper->type === 'response') {
            $snapshot = ResponsePaper::contents($paper);
            if (! $snapshot['responses']) {
                throw ValidationException::withMessages(['paper' => 'Tarik setidaknya satu poin dari A-1 sebelum mengajukan T-1.']);
            }
            if (collect($snapshot['responses'])->contains('needs_confirmation', true)) {
                throw ValidationException::withMessages(['paper' => 'Periksa kembali sikap kantor pada poin yang nilai DJP-nya berubah.']);
            }
        } elseif ($paper->type === 'penalty') {
            $snapshot = PenaltyPaper::contents($paper);
            if (! $snapshot['scenarios']) {
                throw ValidationException::withMessages(['paper' => 'Tambahkan satu skenario sebelum mengajukan S-1.']);
            }
        } elseif ($paper->type === 'summary') {
            $snapshot = ExecutiveSummaryPaper::contents($paper);
            if (! $snapshot['points']) {
                throw ValidationException::withMessages(['paper' => 'Lengkapi setidaknya satu poin di lembar penjelasan sebelum mengajukan R-1.']);
            }
            $paper->content = array_merge($paper->content ?? [], [
                'sources' => array_map(fn (?array $source) => $source['id'] ?? null, $snapshot['sources']),
            ]);
        } elseif ($paper->type === 'risk') {
            $snapshot = RiskPaper::contents($paper);
            if (! $snapshot['items']) {
                throw ValidationException::withMessages(['paper' => 'Tambahkan minimal satu risiko sebelum mengajukan X-1.']);
            }
        } elseif ($paper->type === 'cash_test') {
            $snapshot = CashTestPaper::contents($paper);
            if (! $snapshot['counts']['turnover']) {
                throw ValidationException::withMessages(['paper' => 'Lengkapi mutasi masuk dan nilai bukan omzet untuk minimal satu rekening sebelum mengajukan U-1.']);
            }
        } elseif ($paper->type === 'inventory_test') {
            $snapshot = InventoryPaper::contents($paper);
            if (! $snapshot['compared']) {
                throw ValidationException::withMessages(['paper' => 'Lengkapi kuantitas untuk minimal satu barang sebelum mengajukan P-1.']);
            }
        } elseif ($paper->type === 'financial_statements') {
            $snapshot = FinancialStatementsPaper::contents($paper);
            if (! $snapshot['assessed'] && ! $snapshot['compared'] && collect($snapshot['program'])->every(fn ($row) => $row['status'] === 'not_started')) {
                throw ValidationException::withMessages(['paper' => 'Catat progres langkah, nilai kelengkapan bukti, atau bandingkan saldo sebelum mengajukan L-1.']);
            }
        } elseif ($paper->type === 'spt_fs_reconciliation') {
            $snapshot = ReconciliationPaper::contents($paper);
            if (! $snapshot['compared']) {
                throw ValidationException::withMessages(['paper' => 'Isi angka LK dan SPT untuk minimal satu pos sebelum mengajukan K-1.']);
            }
        } elseif ($paper->type === 'equalization') {
            $snapshot = EqualizationPaper::contents($paper);
            if (! $snapshot['compared']) {
                throw ValidationException::withMessages(['paper' => 'Lengkapi peredaran buku dan DPP untuk minimal satu masa sebelum mengajukan E-1.']);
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
