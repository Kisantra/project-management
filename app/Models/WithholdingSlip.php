<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WithholdingSlip extends Model
{
    public $timestamps = false;

    protected $table = 'wp_withholding_slips';

    protected $casts = ['base_amount' => 'decimal:2', 'tax_amount' => 'decimal:2', 'rate' => 'decimal:4', 'month' => 'integer'];

    protected $fillable = ['month', 'tax_type', 'slip_number', 'withholder_name', 'withholder_npwp', 'base_amount', 'tax_amount', 'rate', 'bupot_id', 'source_label'];
}
