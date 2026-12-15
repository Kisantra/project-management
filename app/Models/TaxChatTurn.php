<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class TaxChatTurn extends Model
{
    protected $fillable = ['question', 'answer', 'sources', 'model'];

    protected $casts = ['question' => 'encrypted', 'answer' => 'encrypted', 'sources' => 'encrypted:array'];
}
