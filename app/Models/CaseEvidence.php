<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class CaseEvidence extends Model
{
    public const ORIGINS = ['client' => 'Klien', 'office' => 'Kantor', 'djp' => 'DJP', 'third_party' => 'Pihak ketiga'];

    protected $table = 'case_evidence';

    protected $fillable = ['project_id', 'index_code', 'name', 'origin', 'pages', 'proves', 'file_path', 'client_document_id', 'submitted_document_id'];

    public function issues(): BelongsToMany
    {
        return $this->belongsToMany(CaseIssue::class, 'case_evidence_issue')->orderBy('case_issues.number');
    }

    public function clientDocument(): BelongsTo
    {
        return $this->belongsTo(ClientDocument::class);
    }

    public function submittedDocument(): BelongsTo
    {
        return $this->belongsTo(SubmittedDocument::class);
    }

    /** @return array{string, ?string} Filesystem disk and object key. */
    public function location(): array
    {
        if ($this->file_path) {
            return ['local', $this->file_path];
        }

        return ['public', $this->clientDocument?->file_path ?? $this->submittedDocument?->file_path];
    }
}
