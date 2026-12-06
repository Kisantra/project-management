<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkingPaperBreakdown extends Model
{
    public $timestamps = false;

    protected $table = 'wp_comparison_breakdowns';

    protected $fillable = ['cause', 'amount', 'note'];

    protected $casts = ['amount' => 'decimal:2'];
}
