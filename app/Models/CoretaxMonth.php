<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CoretaxMonth extends Model
{
    public $timestamps = false;

    protected $table = 'wp_coretax_monthly';

    protected $casts = ['base_amount' => 'decimal:2', 'tax_amount' => 'decimal:2', 'reported_base' => 'decimal:2', 'reported_tax' => 'decimal:2', 'creditable_amount' => 'decimal:2', 'month' => 'integer', 'doc_count' => 'integer'];

    protected $fillable = ['stream', 'month', 'tax_type', 'doc_count', 'base_amount', 'tax_amount', 'creditable_amount', 'reported_base', 'reported_tax', 'note', 'source_label'];
}
