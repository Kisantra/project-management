<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkingPaperIssueExplanation extends Model
{
    public const FIELDS = [
        'facts' => 'Fakta menurut dokumen', 'source_note' => 'Sumber data',
        'assumptions' => 'Asumsi yang dipakai', 'client_explanation' => 'Penjelasan untuk klien',
        'preliminary_conclusion' => 'Simpulan sementara', 'client_needs' => 'Data yang masih dibutuhkan',
    ];

    public const GROUPS = [
        'Dasar analisis' => ['facts', 'source_note'],
        'Penilaian sementara' => ['assumptions', 'preliminary_conclusion'],
        'Tindak lanjut klien' => ['client_explanation', 'client_needs'],
    ];

    protected $table = 'wp_issue_explanations';

    protected $fillable = ['working_paper_id', 'case_issue_id', 'facts', 'source_note', 'assumptions', 'client_explanation', 'preliminary_conclusion', 'client_needs', 'analysis_markup', 'supporting_table'];

    protected $casts = ['supporting_table' => 'array', 'analysis_markup' => 'array'];

    public function issue(): BelongsTo
    {
        return $this->belongsTo(CaseIssue::class, 'case_issue_id');
    }
}
