<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkingPaperGridRow extends Model
{
    public $timestamps = false;

    protected $table = 'wp_grid_rows';

    protected $fillable = ['section', 'row_key', 'sort', 'assignee_id', 'cells'];

    protected $casts = ['cells' => 'array'];

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }
}
