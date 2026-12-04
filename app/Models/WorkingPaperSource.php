<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkingPaperSource extends Model
{
    public $timestamps = false;

    protected $table = 'wp_sources';

    protected $fillable = ['stream', 'method', 'source_label', 'as_of_date', 'case_evidence_id'];

    public function evidence(): BelongsTo
    {
        return $this->belongsTo(CaseEvidence::class, 'case_evidence_id');
    }
}
