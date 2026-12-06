<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkingPaperIssueResponse extends Model
{
    public $timestamps = false;

    public const STANCES = [
        'reject' => 'Tolak', 'partial' => 'Terima sebagian', 'accept' => 'Terima', 'under_review' => 'Dalam kajian',
    ];

    protected $table = 'wp_issue_responses';

    protected $fillable = ['case_issue_id', 'stance', 'accepted_amount', 'legal_basis', 'argument', 'internal_note'];

    protected $casts = ['accepted_amount' => 'decimal:2'];

    public function issue(): BelongsTo
    {
        return $this->belongsTo(CaseIssue::class, 'case_issue_id');
    }
}
