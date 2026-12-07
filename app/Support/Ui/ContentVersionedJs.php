<?php

namespace App\Support\Ui;

use Filament\Support\Assets\Js;

final class ContentVersionedJs extends Js
{
    public function getVersion(): string
    {
        return substr(hash_file('sha256', $this->getPath()), 0, 16);
    }
}
