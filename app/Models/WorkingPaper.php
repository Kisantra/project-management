<?php

namespace App\Models;

use App\Services\Projects\CoretaxPaper;
use App\Services\Projects\DataRequestPaper;
use App\Services\Projects\EvidenceIndex;
use App\Support\Access\PathPermission;
use Illuminate\Database\Eloquent\Model;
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
    ];

    public const STATUSES = [
        'draft' => 'Draf', 'submitted' => 'Menunggu verifikasi', 'reviewed' => 'Menunggu persetujuan',
        'returned' => 'Dikembalikan', 'approved' => 'Disetujui',
    ];

    protected $fillable = ['project_id', 'project_step_id', 'type', 'index_code', 'title', 'tax_year', 'prepared_by', 'objective', 'procedures', 'data_sources', 'conclusion', 'content'];

    protected $casts = ['content' => 'array', 'lock_version' => 'integer', 'revision_number' => 'integer'];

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
