<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class CaseIssue extends Model
{
    public const AMOUNTS = [
        'turnover' => 'Peredaran usaha', 'tax_base' => 'Dasar pengenaan pajak',
        'tax_principal' => 'Pokok pajak', 'unspecified' => 'Belum teridentifikasi',
    ];

    protected $fillable = ['project_id', 'number', 'title', 'djp_question', 'amount_type', 'disputed_amount'];

    protected $casts = ['disputed_amount' => 'decimal:2'];

    public static function rupiah($value): string
    {
        if ($value === null || $value === '') {
            return 'Belum disebutkan';
        }
        [$integer, $decimal] = array_pad(explode('.', (string) $value, 2), 2, '00');

        return 'Rp'.preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $integer).((int) $decimal ? ','.$decimal : '');
    }

    public function evidence(): BelongsToMany
    {
        return $this->belongsToMany(CaseEvidence::class, 'case_evidence_issue')->orderBy('case_evidence.id');
    }
}
