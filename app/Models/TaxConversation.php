<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class TaxConversation extends Model
{
    use HasUuids;

    protected $fillable = ['workspace_id', 'user_id', 'scope', 'project_map', 'title', 'pinned', 'archived', 'version'];

    protected $casts = [
        'title' => 'encrypted', 'project_map' => 'array', 'pinned' => 'boolean',
        'archived' => 'boolean', 'version' => 'integer',
    ];

    public function turns(): HasMany
    {
        return $this->hasMany(TaxChatTurn::class, 'conversation_id');
    }
}
