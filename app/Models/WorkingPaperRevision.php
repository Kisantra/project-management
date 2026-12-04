<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkingPaperRevision extends Model
{
    public $timestamps = false;

    protected $fillable = ['revision_number', 'snapshot', 'submitted_by', 'submitted_at'];

    protected $casts = ['snapshot' => 'array', 'submitted_at' => 'datetime'];

    public function reviews(): HasMany
    {
        return $this->hasMany(WorkingPaperReview::class)->orderBy('step_number');
    }
}
