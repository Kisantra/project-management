<?php

namespace App\Filament\Resources\WorkspaceResource\Pages;

use App\Filament\Resources\WorkspaceResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageWorkspaces extends ManageRecords
{
    protected static string $resource = WorkspaceResource::class;
    protected static string|array $routeMiddleware = [\App\Http\Middleware\UseIndonesianLocale::class];
    protected static ?string $title = 'Atur Workspace';
    protected ?string $subheading = 'Kelola anggota dan menu untuk setiap departemen.';

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Buat workspace')->modalHeading('Buat workspace')->modalWidth('2xl')
                ->modalSubmitActionLabel('Buat workspace')->modalCancelActionLabel('Batal')
                ->createAnother(false)->databaseTransaction()->successRedirectUrl(fn () => static::getUrl()),
        ];
    }
}
