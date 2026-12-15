<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Services\AI\Chat\ChatWorkspace;
use Filament\Pages\Page;
use Filament\Support\Enums\MaxWidth;

class TaxChat extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-sparkles';

    protected static ?string $title = 'Kisantra AI';

    protected static ?int $navigationSort = -1;

    protected static string $view = 'filament.pages.tax-chat';

    protected ?string $heading = '';

    public static function canAccess(): bool
    {
        return ChatWorkspace::allowed(auth()->user());
    }

    public function getMaxContentWidth(): MaxWidth
    {
        return MaxWidth::Full;
    }
}
