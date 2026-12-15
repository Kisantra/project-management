<?php

declare(strict_types=1);

namespace App\Services\Projects;

use App\Models\CaseEvidence;
use App\Models\CaseIssue;
use App\Models\Project;
use App\Models\Sp2dkImport;
use App\Models\User;
use App\Models\WorkingPaper;
use App\Services\AI\Sp2dkExtractor;
use App\Services\AI\Sp2dkPdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

final class Sp2dkIntake
{
    public function stage(Project $project, User $user, string $bytes): Sp2dkImport
    {
        abort_unless(Sp2dkImport::allowed($project, $user), 403);
        $hash = hash('sha256', $bytes);
        $this->preventDuplicate($project, $hash);
        $pages = app(Sp2dkPdf::class)->pages($bytes);
        $draft = Sp2dkImport::create([
            'project_id' => $project->id, 'user_id' => $user->id, 'sha256' => $hash,
            'version' => Sp2dkImport::version($project), 'pages' => $pages,
            'expires_at' => now()->addMinutes(30), 'status' => 'ready',
        ]);
        try {
            throw_unless(Storage::disk('local')->put($draft->path(), $bytes, 'private'), \RuntimeException::class);
        } catch (Throwable) {
            $draft->discard();
            throw ValidationException::withMessages(['pdf' => 'Penyimpanan sementara gagal. Coba unggah kembali.']);
        }

        return $draft;
    }

    public function save(int $projectId, User $user, string $draftId, array $form, bool $response, bool $risk, bool $requests): int
    {
        return DB::transaction(function () use ($projectId, $user, $draftId, $form, $response, $risk, $requests) {
            $project = Project::lockForUpdate()->findOrFail($projectId);
            abort_unless(Sp2dkImport::allowed($project, $user), 403);
            $draft = Sp2dkImport::where('project_id', $projectId)->where('user_id', $user->id)
                ->lockForUpdate()->findOrFail($draftId);
            if ($draft->status !== 'review' || ! $draft->expires_at?->isFuture()) {
                throw ValidationException::withMessages(['pdf' => 'Draf sudah kedaluwarsa atau sudah disimpan.']);
            }
            $values = Sp2dkExtractor::validateDraft($form, $draft->pages);
            $number = trim($values['number']);
            $numberHash = hash('sha256', preg_replace('/\s+/u', '', mb_strtoupper($number)));
            $this->preventDuplicate($project, $draft->sha256, $numberHash);
            if ($draft->version !== Sp2dkImport::version($project)) {
                throw ValidationException::withMessages(['pdf' => 'Lembar berubah selama peninjauan. Muat ulang dan unggah kembali PDF.']);
            }
            $draft->bytes();
            $year = (int) $values['year'];
            $sheets = [];
            foreach (['A' => true, 'B' => true, 'T' => $response, 'X' => $risk, 'D' => $requests] as $code => $selected) {
                if ($selected) {
                    $sheets[$code] = $this->prepareSheet($project, $user, $code, $year);
                }
            }

            $a = $sheets['A'];
            $summary = "SP2DK {$number} · {$values['date']} · {$values['taxpayer']} · Tahun pajak {$year}";
            $combined = trim(($a->content['case_summary'] ?? '')."\n\n".$summary."\n".$values['summary']);
            if (mb_strlen($combined) > 15000) {
                throw ValidationException::withMessages(['form.summary' => 'Ringkasan gabungan melebihi 15.000 karakter. Persingkat ringkasan surat.']);
            }
            $a->content = array_merge($a->content ?? [], ['case_summary' => $combined]);
            $a->save();
            $next = 1 + CaseEvidence::where('project_id', $projectId)->pluck('index_code')
                ->map(fn ($code) => (int) substr($code, 2))->max();
            $evidence = CaseEvidence::create([
                'project_id' => $projectId, 'index_code' => 'B-'.$next, 'origin' => 'djp',
                'name' => 'SP2DK '.str_replace(['/', '\\'], '-', $number).'.pdf', 'pages' => $draft->pages,
                'proves' => $summary, 'file_path' => $draft->path(),
            ]);
            $group = $requests ? DataRequestPaper::group($sheets['D'], $user->id) : null;
            $sequence = (int) CaseIssue::where('project_id', $projectId)->max('number');
            foreach ($values['points'] as $point) {
                $issue = CaseIssue::create([
                    'project_id' => $projectId, 'number' => ++$sequence, 'title' => $point['title'],
                    'djp_question' => $point['question'], 'amount_type' => $point['type'] ?: 'unspecified',
                    'disputed_amount' => filled($point['amount']) ? $point['amount'] : null,
                ]);
                $issue->evidence()->attach($evidence->id);
                $source = implode(' · ', array_filter([
                    $evidence->index_code, 'SP2DK '.$number, $point['tax'], $point['period'],
                    'hlm. '.$point['page'], $point['detail_page'] ? 'rincian hlm. '.$point['detail_page'] : null,
                ]));
                $a->explanations()->create([
                    'case_issue_id' => $issue->id, 'facts' => $point['facts'],
                    'source_note' => $source."\n“".$point['quote'].'”', 'assumptions' => $point['hypothesis'],
                    'client_needs' => implode("\n", $point['documents']),
                    'preliminary_conclusion' => implode("\n\n", array_filter([
                        $point['risk'] ? 'Indikasi risiko — '.$point['risk'] : null,
                        $point['procedure'] ? 'Langkah pemeriksaan — '.$point['procedure'] : null,
                    ])),
                    'supporting_table' => ! $point['rows'] ? null : [
                        'title' => 'Rincian SP2DK', 'columns' => ['Uraian', 'Nilai'],
                        'rows' => array_values(array_map(fn ($row) => [$row['label'], $row['value']], $point['rows'])),
                    ],
                ]);
                if ($response) {
                    $sheets['T']->responses()->create([
                        'case_issue_id' => $issue->id, 'stance' => 'under_review', 'internal_note' => $point['procedure'],
                    ]);
                }
                if ($risk) {
                    $sheets['X']->riskItems()->create(['case_issue_id' => $issue->id, 'title' => $issue->title]);
                }
                if ($group) {
                    foreach ($point['documents'] as $document) {
                        $group->requirements()->firstOrCreate(['name' => trim($document)], [
                            'client_id' => $project->client_id, 'created_by' => $user->id, 'is_required' => true,
                            'status' => 'pending', 'receipt_status' => 'pending', 'due_date' => $group->due_date,
                        ]);
                    }
                }
            }
            if (! $response) {
                $project->workingPapers()->where('index_code', 'T-1')->whereIn('status', ['draft', 'returned'])
                    ->increment('lock_version');
            }
            $draft->forceFill(['number_hash' => $numberHash, 'status' => 'saved', 'expires_at' => null, 'result' => null])->save();
            $project->logActivity('working_paper_updated', 'Impor SP2DK · '.count($values['points']).' poin · '.collect($sheets)->pluck('index_code')->implode(', '));

            return $evidence->id;
        });
    }

    private function preventDuplicate(Project $project, string $hash, ?string $numberHash = null): void
    {
        if (Sp2dkImport::where('project_id', $project->id)->where('status', 'saved')
            ->where(fn ($query) => $query->where('sha256', $hash)
                ->when($numberHash, fn ($query) => $query->orWhere('number_hash', $numberHash)))->exists()) {
            throw ValidationException::withMessages(['pdf' => 'PDF atau nomor surat ini sudah diimpor ke proyek.']);
        }
    }

    private function prepareSheet(Project $project, User $user, string $code, int $year): WorkingPaper
    {
        $paper = WorkingPaperSetup::initialize($project, $code, $year, $user->id)->refresh();
        if (! $paper->editable()) {
            throw ValidationException::withMessages(['pdf' => "Lembar {$paper->index_code} terkunci. Periksa status verifikasinya."]);
        }
        if ((int) $paper->tax_year !== $year) {
            $empty = $paper->status === 'draft' && $paper->revision_number == 1
                && ! array_filter($paper->only(['objective', 'procedures', 'data_sources', 'conclusion', 'content']))
                && match ($code) {
                    'A' => ! $paper->explanations()->exists(),
                    'B' => ! CaseEvidence::where('project_id', $project->id)->exists(),
                    'X' => ! $paper->riskItems()->exists(),
                    'T' => ! $paper->responses()->exists(),
                    default => false,
                };
            if (! $empty) {
                throw ValidationException::withMessages(['form.year' => "Lembar {$paper->index_code} sudah memakai tahun {$paper->tax_year}. Gunakan proyek sesuai tahun surat."]);
            }
            $paper->tax_year = $year;
        }
        $paper->prepared_by ??= $user->id;
        $paper->is_listed = true;
        $paper->lock_version++;
        $paper->save();
        if ($code === 'X' && ! $paper->wasRecentlyCreated) {
            RiskPaper::touchSummary($paper);
        }

        return $paper;
    }
}
