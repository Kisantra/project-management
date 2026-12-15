<?php

namespace App\Livewire\Projects\Components;

use App\Models\CaseEvidence;
use App\Models\CaseIssue;
use App\Models\ClientDocument;
use App\Models\Project;
use App\Models\SubmittedDocument;
use App\Models\WorkingPaper;
use App\Services\Projects\AnalysisNotes;
use App\Services\Projects\EvidenceIndex;
use App\Services\Projects\ExplanationPaper;
use App\Services\Projects\WorkingPaperSetup;
use Closure;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProjectWorkingPaper extends Component implements HasForms
{
    use CashTestPaperForms, CoretaxPaperForms, DataRequestPaperForms, EqualizationPaperForms, EvidenceIndexForms, ExecutiveSummaryPaperForms, FinancialStatementsPaperForms, InteractsWithForms, InventoryPaperForms, PenaltyPaperForms, ReconciliationPaperForms, ResponsePaperForms, RiskPaperForms, WorkingPaperForms, WorkingPaperPicker;

    #[Locked]
    public string $sheet = 'A';

    #[Locked]
    public bool $directSheet = false;

    #[Locked]
    public Project $project;

    #[Locked]
    public ?int $issueId = null;

    #[Locked]
    public ?int $editingIssueId = null;

    #[Locked]
    public ?int $revisionId = null;

    #[Locked]
    public int $version = 0;

    #[Locked]
    public string $editor = '';

    public array $form = [];

    public string $reviewNote = '';

    public string $notice = '';

    protected function getForms(): array
    {
        return ['paperEditor', 'reviewEditor'];
    }

    public function mount(Project $project, string $sheet = ''): void
    {
        $this->project = $project;
        $this->switchSheet($sheet);
    }

    public function switchSheet(string $code = ''): void
    {
        $this->authorizeView();
        abort_unless($code === '' || isset(WorkingPaper::SHEETS[$code]), 404);
        $next = $code !== '' ? $code : ($this->projectSheets($this->project)->where('is_listed', true)->keys()->first() ?? 'A');
        $this->activateSheet($next, $code !== '');
    }

    private function activateSheet(string $code, bool $direct): void
    {
        if ($this->initialSheets !== null) {
            $this->closeSheetPicker();
        }
        $this->sheet = $code;
        $this->directSheet = $direct;
        $this->reset('ctTab', 'filterIssue', 'notice');
        $this->resetSelection();
    }

    private function authorizeView(): void
    {
        abort_unless(WorkingPaper::canView($this->project, auth()->user()), 403);
    }

    private function paperQuery(): HasMany
    {
        return $this->project->workingPapers()->where('index_code', WorkingPaper::SHEETS[$this->sheet]['index'])
            ->where('type', WorkingPaper::SHEETS[$this->sheet]['type']);
    }

    private function resetSelection(): void
    {
        $paper = $this->paperQuery()->first(['id', 'lock_version']);
        $this->version = $paper?->lock_version ?? 0;
        $this->issueId = $this->sheet === 'A' ? $paper?->explanations()->value('case_issue_id') : null;
        $this->revisionId = null;
        $this->dismiss();
    }

    #[On('sp2dk-imported')]
    public function showImportedPoints(int $evidenceId): void
    {
        $this->switchSheet('A');
        $issues = CaseEvidence::where('project_id', $this->project->id)->findOrFail($evidenceId)
            ->issues()->where('case_issues.project_id', $this->project->id)->pluck('case_issues.id');
        $this->issueId = $issues->first();
        $this->notice = $issues->count().' poin SP2DK ditambahkan ke A-1. PDF tersimpan di B.';
        $this->dispatch('worksheet-selected', code: 'A');
    }

    #[On('incoming-reviewed')]
    public function refreshIncomingReview(int $paperId): void
    {
        $this->authorizeView();
        if ($this->sheet === 'D' && ! $this->revisionId && $this->paperQuery()->whereKey($paperId)->exists()) {
            $this->reloadPaper();
            $this->notice = 'Pemeriksaan unggahan dicatat di D-1. Tidak ada pesan yang dikirim.';
        }
    }

    #[On('data-requests-added')]
    public function refreshDataRequests(int $paperId, int $count): void
    {
        $this->authorizeView();
        if ($this->sheet === 'D' && ! $this->revisionId && $this->paperQuery()->whereKey($paperId)->exists()) {
            $this->reloadPaper();
            $this->notice = "$count permintaan baru ditambahkan ke D-1 dan portal klien. Tidak ada pesan yang dikirim.";
        }
    }

    #[On('risk-reviewed')]
    public function refreshRiskReview(int $paperId): void
    {
        $this->authorizeView();
        if ($this->sheet === 'X' && ! $this->revisionId && $this->paperQuery()->whereKey($paperId)->exists()) {
            $this->reloadPaper();
            $this->notice = 'Tinjauan risiko disimpan di X-1. Buka catatan penilaian untuk melihat rujukan dan simulasi.';
        }
    }

    #[On('response-draft-saved')]
    public function refreshResponseDraft(int $paperId): void
    {
        $this->authorizeView();
        if ($this->sheet === 'T' && ! $this->revisionId && $this->paperQuery()->whereKey($paperId)->exists()) {
            $this->reloadPaper();
            $this->notice = 'Argumentasi disimpan di T-1. Sikap dan nilai diakui tetap sama.';
        }
    }

    #[On('reconciliation-applied')]
    public function refreshReconciliation(int $paperId, int $count): void
    {
        $this->authorizeView();
        if (in_array($this->sheet, ['E', 'K'], true) && ! $this->revisionId && $this->paperQuery()->whereKey($paperId)->exists()) {
            $this->reloadPaper();
            $this->notice = "Hasil rekonsiliasi ditambahkan ke $count ".($this->sheet === 'E' ? 'masa.' : 'pos.');
        }
    }

    #[On('evidence-reviewed')]
    public function refreshEvidence(int $paperId): void
    {
        $this->authorizeView();
        if ($this->sheet === 'B' && ! $this->revisionId && $this->paperQuery()->whereKey($paperId)->exists()) {
            $this->reloadPaper();
            $this->notice = 'Catatan pemeriksaan ditambahkan dan bukti ditautkan ke poin.';
        }
    }

    public function reloadPaper(): void
    {
        $this->authorizeView();
        $this->resetSelection();
        $this->notice = '';
    }

    public function dismiss(): void
    {
        if ($this->editor !== '') {
            $this->dispatch('close-modal', id: 'working-paper-'.$this->getId());
        }
        $this->editor = '';
        $this->form = [];
        $this->editingIssueId = null;
        $this->editingEvidenceId = null;
        $this->ctEditId = null;
        $this->requestEditId = null;
        $this->equalizationMonth = null;
        $this->positionId = null;
        $this->financialRowId = null;
        $this->inventoryRowId = null;
        $this->cashRowId = null;
        $this->riskItemId = null;
        $this->penaltyScenarioId = null;
        $this->responseId = null;
        $this->reviewNote = '';
        $this->resetValidation();
    }

    public function selectPoint(int $id): void
    {
        $this->authorizeView();
        $this->issueId = $id;
        $this->dismiss();
    }

    public function showRevision(?int $id = null): void
    {
        $this->authorizeView();
        if ($id !== null) {
            $this->paperQuery()->firstOrFail()->revisions()->findOrFail($id);
        }
        $this->resetSelection();
        $this->revisionId = $id;
    }

    private function authorizeWrite(Project $project): void
    {
        $this->authorizeView();
        abort_if($project->status === 'completed' || $project->client?->status === 'Inactive', 403);
        abort_unless(ExplanationPaper::canWrite($project, auth()->user()) && $this->revisionId === null, 403);
    }

    public function createPaper(): void
    {
        if ($this->sheet === 'C') {
            $this->prepareCoretax();

            return;
        }
        if ($this->sheet === 'E') {
            $this->editEqualization('year');

            return;
        }
        if ($this->sheet === 'K') {
            $this->editReconciliation('year');

            return;
        }
        if ($this->sheet === 'L') {
            $this->editFinancial('setup');

            return;
        }
        if ($this->sheet === 'R') {
            $this->editSummary();

            return;
        }
        if ($this->sheet === 'T') {
            $this->editResponseOpening();

            return;
        }
        if ($this->sheet === 'S') {
            $this->preparePenalty();

            return;
        }
        if ($this->sheet === 'X') {
            $this->prepareRisk();

            return;
        }
        if ($this->sheet === 'U') {
            $this->editCashTest('year');

            return;
        }
        if ($this->sheet === 'P') {
            $this->prepareInventory();

            return;
        }
        $this->createSheet();
    }

    private function createSheet(?int $taxYear = null, ?array $content = null): void
    {
        DB::transaction(function () use ($taxYear, $content) {
            $project = Project::lockForUpdate()->findOrFail($this->project->id);
            $this->authorizeWrite($project);
            $year = $taxYear ?? $project->workingPapers()->where('index_code', 'A-1')->value('tax_year') ?? now()->year;
            WorkingPaperSetup::initialize($project, $this->sheet, $year, auth()->id(), $content);
        });
        $this->resetSelection();
        if ($this->sheet === 'A') {
            $this->editHeader();
        } elseif ($this->sheet === 'D' && $this->paperQuery()->firstOrFail()->editable()) {
            $this->editRequest('schedule');
        }
    }

    private function editablePaper(): WorkingPaper
    {
        $this->authorizeWrite($this->project);
        $paper = $this->paperQuery()->firstOrFail();
        abort_unless($paper->editable(), 403);

        return $paper;
    }

    public function editHeader(): void
    {
        abort_unless($this->sheet === 'A', 403);
        $paper = $this->editablePaper();
        $this->dismiss();
        $this->version = $paper->lock_version;
        $this->editor = 'header';
        $this->paperEditor->fill($paper->only(ExplanationPaper::HEADER_FIELDS) + ['case_summary' => $paper->content['case_summary'] ?? '']);
        $this->dispatch('open-modal', id: 'working-paper-'.$this->getId());
    }

    public function editPoint(?int $id = null): void
    {
        abort_unless($this->sheet === 'A', 403);
        $paper = $this->editablePaper();
        $this->dismiss();
        $this->version = $paper->lock_version;
        $this->editingIssueId = $id;
        $this->editor = 'point';
        $point = $id === null ? [] : collect(ExplanationPaper::contents($paper)['points'])->where('id', $id)->firstOrFail();
        $this->paperEditor->fill(Arr::only($point, ['title', 'djp_question', 'disputed_amount', 'amount_type'])
            + app(AnalysisNotes::class)->forDisplay($point)
            + ['amount_type' => 'turnover', 'evidence' => collect($point['evidence'] ?? [])->pluck('id')->all(),
                'supporting_table' => $point['supporting_table'] ?? null]);
        $this->dispatch('open-modal', id: 'working-paper-'.$this->getId());
    }

    private function supportingTable(?array $table): ?array
    {
        if ($table === null) {
            return null;
        }
        $checked = Validator::make(['table' => $table], [
            'table' => 'required|array:title,columns,rows',
            'table.title' => 'nullable|string|max:255',
            'table.columns' => 'required|array|min:1',
            'table.columns.*' => 'required|string|max:255',
            'table.rows' => 'required|array|min:1',
            'table.rows.*' => 'required|array|size:'.count((array) ($table['columns'] ?? [])),
            'table.rows.*.*' => 'nullable|string',
        ]);
        if ($checked->fails()) {
            throw ValidationException::withMessages(['form.supporting_table' => 'Lengkapi nama setiap kolom dan minimal satu baris dengan jumlah sel yang sesuai.']);
        }

        return ['title' => trim($table['title'] ?? ''), 'columns' => array_values(array_map('trim', $table['columns'])),
            'rows' => array_values(array_map(fn ($row) => array_values(array_map(fn ($cell) => trim($cell ?? ''), $row)), $table['rows']))];
    }

    private function mutate(Closure $change, string $message, bool $draftOnly = true): void
    {
        DB::transaction(function () use ($change, $message, $draftOnly) {
            $project = Project::lockForUpdate()->findOrFail($this->project->id);
            $this->authorizeWrite($project);
            $paper = $this->paperQuery()->lockForUpdate()->firstOrFail();
            if ($paper->lock_version !== $this->version) {
                throw ValidationException::withMessages(['paper' => 'Lembar telah berubah. Muat ulang untuk melihat versi terbaru.']);
            }
            abort_if($draftOnly && ! $paper->editable(), 403);
            if ($paper->editable() && ! $paper->prepared_by) {
                $paper->prepared_by = auth()->id();
            }
            $previousStatus = $paper->status;
            if ($change($paper) === false) {
                return;
            }
            $paper->lock_version++;
            $paper->save();
            if ($paper->status !== $previousStatus) {
                \App\Jobs\SendWorkingPaperPush::forTransition($paper, auth()->id());
            }
            $project->logActivity('working_paper_updated', $paper->index_code.' · '.$message);
            $this->version = $paper->lock_version;
        });
        $this->dismiss();
        $this->notice = $message;
    }

    public function saveHeader(): void
    {
        abort_unless($this->editor === 'header', 403);
        $values = $this->paperEditor->getState();
        $this->mutate(function ($paper) use ($values) {
            $paper->fill(Arr::only($values, ExplanationPaper::HEADER_FIELDS));
            $paper->content = array_merge($paper->content ?? [], ['case_summary' => $values['case_summary'] ?? '']);
        }, 'Identitas dan pengujian disimpan.');
    }

    public function savePoint(): void
    {
        abort_unless($this->editor === 'point', 403);
        $values = $this->paperEditor->getState();
        Validator::make(['form' => $values], [
            'form.attachment' => 'nullable|file|mimes:pdf,jpg,jpeg,png,xlsx,xls,csv,doc,docx,txt|max:10240',
            'form.evidence' => 'nullable|array|max:200',
            'form.evidence.*' => 'integer|distinct',
            'form.supporting_table' => 'nullable|array',
        ])->validate();
        $attachment = $values['attachment'] ?? null;
        $table = $this->supportingTable($values['supporting_table'] ?? null);
        $notes = app(AnalysisNotes::class)->forStorage($values);
        $newFile = null;
        try {
            $this->mutate(function ($paper) use ($values, $table, $notes, $attachment, &$newFile) {
                $issue = $this->editingIssueId === null ? new CaseIssue([
                    'project_id' => $paper->project_id, 'number' => 1 + CaseIssue::where('project_id', $paper->project_id)->max('number'),
                ]) : $paper->explanations()->where('case_issue_id', $this->editingIssueId)->firstOrFail()->issue;
                $issue->fill(Arr::only($values, ['title', 'djp_question', 'amount_type', 'disputed_amount']))->save();
                $paper->explanations()->updateOrCreate(['case_issue_id' => $issue->id],
                    $notes + ['supporting_table' => $table]);
                $ids = $values['evidence'] ?? [];
                abort_unless(CaseEvidence::where('project_id', $paper->project_id)->whereIn('id', $ids)->count() === count($ids), 403);
                if (! empty($values['source'])) {
                    $ids[] = $this->registerDocument($values['source'], $values)->id;
                }
                if ($attachment instanceof TemporaryUploadedFile) {
                    $newFile = $attachment->store('working-papers/'.$paper->project_id.'/uploads', 'local');
                    throw_unless($newFile, \RuntimeException::class, 'Unggahan bukti gagal disimpan.');
                    $ids[] = $this->newEvidence([
                        'name' => $attachment->getClientOriginalName(), 'origin' => 'office',
                        'file_path' => $newFile,
                    ], $values)->id;
                }
                $issue->evidence()->sync(array_unique($ids));
                $this->touchOtherDraft('B');
                if ($issue->wasRecentlyCreated || $issue->wasChanged(['disputed_amount', 'title', 'amount_type'])) {
                    $this->touchOtherDraft('T-1');
                }
                if ($issue->wasChanged('title')) {
                    $this->project->workingPapers()->where('type', 'risk')->where('tax_year', $paper->tax_year)
                        ->whereIn('status', ['draft', 'returned'])->whereHas('riskItems', fn ($q) => $q->where('case_issue_id', $issue->id))
                        ->increment('lock_version');
                }
                $this->issueId = $issue->id;
            }, 'Poin kasus disimpan.');
        } catch (\Throwable $exception) {
            if ($newFile) {
                Storage::disk('local')->delete($newFile);
            }
            throw $exception;
        }
    }

    private function touchOtherDraft(string $index): void
    {
        $this->project->workingPapers()->where('index_code', $index)
            ->whereIn('status', ['draft', 'returned'])->increment('lock_version');
    }

    private function documents(string $kind): Builder
    {
        return $kind === 'client'
            ? ClientDocument::where('client_id', $this->project->client_id)->whereNotNull('file_path')
            : SubmittedDocument::whereHas('requiredDocument.projectStep', fn ($q) => $q->where('project_id', $this->project->id))->whereNotNull('file_path');
    }

    private function documentReference(string $source): array
    {
        [$kind, $id] = explode(':', $source);
        $document = $this->documents($kind)->find($id);
        if (! $document) {
            throw ValidationException::withMessages(['form.source' => 'Dokumen tidak tersedia untuk proyek ini. Pilih dokumen lain.']);
        }
        $field = $kind === 'client' ? 'client_document_id' : 'submitted_document_id';

        return [$field, $document];
    }

    private function registerDocument(string $source, array $values): CaseEvidence
    {
        [$field, $document] = $this->documentReference($source);
        $id = $document->id;
        $evidence = CaseEvidence::where('project_id', $this->project->id);
        $existing = (clone $evidence)->where($field, $id)->first();
        if ($existing) {
            return $existing;
        }

        return $this->newEvidence([
            'origin' => $field === 'client_document_id' ? 'client' : 'office',
            'name' => $document->original_filename ?: basename($document->file_path), $field => $document->id,
        ], $values);
    }

    private function newEvidence(array $source, array $values): CaseEvidence
    {
        $indices = CaseEvidence::where('project_id', $this->project->id)->pluck('index_code');
        $next = 1 + (int) $indices->map(fn ($code) => (int) substr($code, 2))->max();

        return CaseEvidence::create($source + [
            'project_id' => $this->project->id, 'index_code' => 'B-'.$next,
            'pages' => $values['pages'] ?? null, 'proves' => $values['proves'] ?? null,
        ]);
    }

    public function submit(): void
    {
        $this->mutate(fn ($paper) => ExplanationPaper::submit($paper, auth()->user()), 'Lembar diajukan untuk verifikasi.');
    }

    public function editReview(bool $return = false): void
    {
        $this->authorizeWrite($this->project);
        $paper = $this->paperQuery()->firstOrFail();
        $roles = match ($paper->status) {
            'submitted' => ExplanationPaper::VERIFY_ROLES,
            'reviewed' => ExplanationPaper::APPROVE_ROLES,
            default => [],
        };
        abort_unless(auth()->user()->hasAnyRole($roles), 403);
        $this->dismiss();
        $this->editor = $return ? 'return' : 'review';
        $this->reviewEditor->fill(['reviewNote' => '']);
        $this->dispatch('open-modal', id: 'working-paper-'.$this->getId());
    }

    public function review(bool $return = false): void
    {
        $this->validate(['reviewNote' => ($return ? 'required' : 'nullable').'|string|max:3000'], [
            'reviewNote.required' => 'Tulis alasan pengembalian agar penyusun dapat memperbaiki lembar.',
        ]);
        $this->mutate(fn ($paper) => ExplanationPaper::review($paper, auth()->user(), $return, $this->reviewNote),
            $return ? 'Lembar dikembalikan untuk perbaikan.' : 'Review lembar disimpan.', false);
        $this->reviewNote = '';
    }

    public function revise(): void
    {
        $this->mutate(function ($paper) {
            abort_unless($paper->status === 'approved', 403);
            $paper->revision_number++;
            $paper->status = 'draft';
        }, 'Revisi baru dibuka.', false);
    }

    public function download(int $id): StreamedResponse
    {
        abort_if(in_array($this->sheet, ['D', 'E', 'K', 'L', 'P', 'R', 'S', 'T', 'U', 'X'], true), 404);
        $this->authorizeView();
        $paper = $this->paperQuery()->first();
        abort_if(! $paper && $this->sheet !== 'B', 404);
        $revision = $paper?->visibleRevision($this->revisionId);
        if ($this->sheet === 'C' && ! $revision) {
            abort_unless($paper->sources()->where('case_evidence_id', $id)->exists(), 404);
        }
        [$disk, $path, $filename] = EvidenceIndex::attachment($this->project, $id, $revision);

        return Storage::disk($disk)->download($path, $filename);
    }

    public function render(): View
    {
        $this->authorizeView();
        $records = $this->projectSheets($this->project);
        $listedSheets = $records->where('is_listed', true)->keys()->all();
        $showSheet = $records->has($this->sheet) && ($this->directSheet || in_array($this->sheet, $listedSheets, true));
        // A-1 can register evidence before B is created. Keep those documents accessible from a direct link.
        if (! $showSheet && $this->directSheet && $this->sheet === 'B') {
            $showSheet = CaseEvidence::where('project_id', $this->project->id)->exists();
        }
        $paper = $showSheet ? $this->paperQuery()->with('preparer:id,name')->first() : null;
        $revision = $paper?->visibleRevision($this->revisionId);
        $data = $revision?->snapshot ?? $paper?->liveContents()
            ?? ($showSheet && $this->sheet === 'B' ? EvidenceIndex::contents($this->project) : []);
        $points = collect($data['points'] ?? []);
        $canWrite = ! $this->revisionId && $this->project->status !== 'completed' && $this->project->client?->status !== 'Inactive'
            && ExplanationPaper::canWrite($this->project, auth()->user());

        return view('livewire.projects.components.project-working-paper', [
            'listedSheets' => $listedSheets, 'existingSheets' => $records->keys()->all(), 'showSheet' => $showSheet,
            'risk' => $this->sheet === 'X' ? $data : [],
            'cash' => $this->sheet === 'U' ? $data : [],
            'response' => $this->sheet === 'T' ? $data : [],
            'penalty' => $this->sheet === 'S' ? $data : [],
            'summary' => $this->sheet === 'R' ? $data : [],
            'inventory' => $this->sheet === 'P' ? $data : [],
            'financial' => $this->sheet === 'L' ? $data : [],
            'reconciliation' => $this->sheet === 'K' ? $data : [],
            'equalization' => $this->sheet === 'E' ? $data : [],
            'requests' => $this->sheet === 'D' ? $data : [],
            'coretax' => $this->sheet === 'C' ? $data : [],
            'paper' => $paper, 'header' => $data['header'] ?? [], 'points' => $points,
            'register' => $data['items'] ?? [], 'issues' => collect($data['issues'] ?? [])->keyBy('id'),
            'point' => $points->firstWhere('id', $this->issueId) ?? $points->first(), 'revision' => $revision,
            'canWrite' => $canWrite, 'editable' => $canWrite && $paper?->editable(),
            'history' => $paper?->revisions()->select(['id', 'working_paper_id', 'revision_number', 'submitted_at'])->with('reviews.reviewer:id,name')->get() ?? collect(),
        ]);
    }
}
