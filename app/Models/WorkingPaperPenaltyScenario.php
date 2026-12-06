<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkingPaperPenaltyScenario extends Model
{
    public $timestamps = false;

    protected $table = 'wp_penalty_scenarios';

    protected $fillable = ['name', 'legal_basis', 'tax_period', 'principal', 'basis_date', 'assumed_end_date', 'interest_rate_id', 'monthly_rate'];

    protected $casts = ['principal' => 'decimal:2', 'monthly_rate' => 'decimal:4'];

    public function interestRate(): BelongsTo
    {
        return $this->belongsTo(TaxInterestRate::class);
    }
}
