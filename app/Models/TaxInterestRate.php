<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TaxInterestRate extends Model
{
    public $timestamps = false;

    protected $casts = ['monthly_rate' => 'decimal:4'];
}
