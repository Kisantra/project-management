<?php

namespace App\Models;

use App\Services\Projects\CashTestPaper;
use App\Services\Projects\CoretaxPaper;
use App\Services\Projects\DataRequestPaper;
use App\Services\Projects\EvidenceIndex;
use App\Services\Projects\ExplanationPaper;
use App\Services\Projects\EqualizationPaper;
use App\Services\Projects\FinancialStatementsPaper;
use App\Services\Projects\InventoryPaper;
use App\Services\Projects\PenaltyPaper;
use App\Services\Projects\ResponsePaper;
use App\Services\Projects\RiskPaper;
use App\Services\Projects\ExecutiveSummaryPaper;
use App\Services\Projects\ReconciliationPaper;
use App\Support\Access\PathPermission;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class WorkingPaper extends Model
{
    public const SHEETS = [
        'A' => ['index' => 'A-1', 'type' => 'explanation', 'label' => 'Penjelasan kasus', 'title' => 'Lembar Penjelasan Kasus'],
        'B' => ['index' => 'B', 'type' => 'evidence_index', 'label' => 'Daftar bukti', 'title' => EvidenceIndex::TITLE],
        'C' => ['index' => 'C-1', 'type' => 'coretax', 'label' => 'Data Coretax', 'title' => CoretaxPaper::TITLE],
        'D' => ['index' => 'D-1', 'type' => 'data_request', 'label' => 'Permintaan data', 'title' => DataRequestPaper::TITLE],
        'E' => ['index' => 'E-1', 'type' => 'equalization', 'label' => 'Ekualisasi', 'title' => EqualizationPaper::TITLE],
        'K' => ['index' => 'K-1', 'type' => 'spt_fs_reconciliation', 'label' => 'Rekonsiliasi SPT', 'title' => ReconciliationPaper::TITLE],
        'L' => ['index' => 'L-1', 'type' => 'financial_statements', 'label' => 'Penyusunan LK', 'title' => FinancialStatementsPaper::TITLE],
        'P' => ['index' => 'P-1', 'type' => 'inventory_test', 'label' => 'Arus barang', 'title' => InventoryPaper::TITLE],
        'R' => ['index' => 'R-1', 'type' => 'summary', 'label' => 'Ringkasan kasus', 'title' => ExecutiveSummaryPaper::TITLE],
        'S' => ['index' => 'S-1', 'type' => 'penalty', 'label' => 'Simulasi sanksi', 'title' => PenaltyPaper::TITLE],
        'T' => ['index' => 'T-1', 'type' => 'response', 'label' => 'Tanggapan', 'title' => ResponsePaper::TITLE],
        'U' => ['index' => 'U-1', 'type' => 'cash_test', 'label' => 'Arus kas & bank', 'title' => CashTestPaper::TITLE],
        'X' => ['index' => 'X-1', 'type' => 'risk', 'label' => 'Peta risiko', 'title' => RiskPaper::TITLE],
    ];

    public const STATUSES = [
        'draft' => 'Draf', 'submitted' => 'Menunggu verifikasi', 'reviewed' => 'Menunggu persetujuan',
        'returned' => 'Dikembalikan', 'approved' => 'Disetujui',
    ];

    protected $fillable = ['project_id', 'project_step_id', 'type', 'index_code', 'title', 'tax_year', 'prepared_by', 'objective', 'procedures', 'data_sources', 'conclusion', 'content'];

    protected $casts = ['is_listed' => 'boolean', 'content' => 'array', 'lock_version' => 'integer', 'revision_number' => 'integer'];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function preparer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by');
    }

    public function explanations(): HasMany
    {
        return $this->hasMany(WorkingPaperIssueExplanation::class)->orderBy('id');
    }

    public function responses(): HasMany
    {
        return $this->hasMany(WorkingPaperIssueResponse::class);
    }

    public function penaltyScenarios(): HasMany
    {
        return $this->hasMany(WorkingPaperPenaltyScenario::class);
    }

    public function riskItems(): HasMany
    {
        return $this->hasMany(WorkingPaperRiskItem::class);
    }

    public function gridRows(): HasMany
    {
        return $this->hasMany(WorkingPaperGridRow::class);
    }

    public function comparisons(): HasMany
    {
        return $this->hasMany(WorkingPaperComparison::class);
    }

    public function coretaxMonths(): HasMany
    {
        return $this->hasMany(CoretaxMonth::class);
    }

    public function withholdingSlips(): HasMany
    {
        return $this->hasMany(WithholdingSlip::class);
    }

    public function sources(): HasMany
    {
        return $this->hasMany(WorkingPaperSource::class);
    }

    public function linkedRequestGroups(): BelongsToMany
    {
        return $this->belongsToMany(ClientRequirementGroup::class, 'wp_linked_request_groups', 'working_paper_id', 'group_id');
    }

    public function linkedProjectDocuments(): BelongsToMany
    {
        return $this->belongsToMany(RequiredDocument::class, 'wp_linked_project_documents', 'working_paper_id', 'required_document_id');
    }

    public function linkedRequirements(): BelongsToMany
    {
        return $this->belongsToMany(ClientDocumentRequirement::class, 'wp_linked_requirements', 'working_paper_id', 'requirement_id');
    }

    public function requestGroup(): HasOne
    {
        return $this->hasOne(ClientRequirementGroup::class);
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(WorkingPaperRevision::class)->orderByDesc('revision_number');
    }

    /** Match the project navigation by both index and type, in catalog order. */
    public static function inWorkspaceOrder(Collection $papers): Collection
    {
        $byIndex = $papers->keyBy('index_code');

        return collect(self::SHEETS)->map(fn ($definition) => $byIndex->get($definition['index']))
            ->filter(fn ($record, $code) => $record && $record->type === self::SHEETS[$code]['type']);
    }

    public function liveContents(): array
    {
        return match ($this->type) {
            'explanation' => ExplanationPaper::contents($this),
            'evidence_index' => EvidenceIndex::contents($this->project),
            'coretax' => CoretaxPaper::contents($this),
            'data_request' => DataRequestPaper::contents($this),
            'equalization' => EqualizationPaper::contents($this),
            'spt_fs_reconciliation' => ReconciliationPaper::contents($this),
            'financial_statements' => FinancialStatementsPaper::contents($this),
            'inventory_test' => InventoryPaper::contents($this),
            'summary' => ExecutiveSummaryPaper::contents($this),
            'penalty' => PenaltyPaper::contents($this),
            'response' => ResponsePaper::contents($this),
            'cash_test' => CashTestPaper::contents($this),
            'risk' => RiskPaper::contents($this),
        };
    }

    public function editable(): bool
    {
        return in_array($this->status, ['draft', 'returned'], true);
    }

    public static function canView(Project $project, ?User $user): bool
    {
        return $user && ! $user->hasRole('client') && PathPermission::allows($user, 'projects/'.$project->id);
    }

    public function visibleRevision(?int $id): ?WorkingPaperRevision
    {
        if ($id !== null) {
            return $this->revisions()->findOrFail($id);
        }

        return $this->editable() ? null : $this->revisions()->where('revision_number', $this->revision_number)->firstOrFail();
    }
}
