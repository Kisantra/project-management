<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkingPaperComparison extends Model
{
    public $timestamps = false;

    protected $table = 'wp_comparison_rows';

    protected $fillable = ['section', 'label', 'month', 'amount_a', 'amount_b', 'source_a', 'source_b', 'note'];

    protected $casts = ['month' => 'integer', 'amount_a' => 'decimal:2', 'amount_b' => 'decimal:2'];

    public function breakdowns(): HasMany
    {
        return $this->hasMany(WorkingPaperBreakdown::class, 'comparison_row_id')->orderBy('id');
    }
}
