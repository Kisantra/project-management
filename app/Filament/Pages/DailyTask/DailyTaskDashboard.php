<?php

namespace App\Filament\Pages\DailyTask;

use App\Support\Access\PathPermission;
use Filament\Pages\Page;

class DailyTaskDashboard extends Page
{
    protected static ?string $navigationGroup = 'Tugas Harian';
    
    protected static ?string $title = 'Dashboard tugas harian';
    protected ?string $heading = '';
    
    protected static ?string $navigationLabel = 'Dashboard';

    protected static ?int $navigationSort = 1;
    protected static ?string $navigationIcon = 'heroicon-o-document-text';

    protected static string $view = 'filament.pages.daily-task.daily-task-dashboard';

    public static function shouldRegisterNavigation(): bool
    {
        $user = auth()->user();

        return $user?->hasAnyRole(['admin', 'super-admin']) && PathPermission::allows($user, static::getSlug());
    }
    
    public static function canAccess(): bool
    {
        return auth()->user()->can('daily-task.dashboard.*');
    }
}
