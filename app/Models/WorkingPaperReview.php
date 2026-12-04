<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkingPaperReview extends Model
{
    public $timestamps = false;

    protected $fillable = ['step_number', 'reviewer_id', 'action', 'note', 'acted_at'];

    protected $casts = ['acted_at' => 'datetime'];

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }
}
