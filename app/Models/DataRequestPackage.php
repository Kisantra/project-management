<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DataRequestPackage extends Model
{
    public $timestamps = false;

    public function items(): HasMany
    {
        return $this->hasMany(DataRequestPackageItem::class, 'package_id')->orderBy('id');
    }
}
