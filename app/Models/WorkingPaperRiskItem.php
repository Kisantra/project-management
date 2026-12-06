<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkingPaperRiskItem extends Model
{
    public $timestamps = false;

    protected $table = 'wp_risk_items';

    protected $fillable = ['case_issue_id', 'title', 'potential_principal', 'potential_penalty', 'survival_chance', 'recommendation'];

    protected $casts = ['potential_principal' => 'decimal:2', 'potential_penalty' => 'decimal:2'];
}
