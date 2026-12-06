<?php

namespace App\Filament\Resources\ProjectResource\Pages;

use App\Filament\Resources\ProjectResource;
use App\Http\Middleware\UseIndonesianLocale;
use App\Services\Projects\WorkingPaperSetup;
use Illuminate\Database\Eloquent\Model;
use Filament\Actions;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;

class EditProject extends EditRecord
{
    protected static string $resource = ProjectResource::class;
    protected static string|array $routeMiddleware = [UseIndonesianLocale::class];
    protected static ?string $title = 'Edit proyek';
    protected ?bool $hasDatabaseTransactions = true;

    public function getSubheading(): string
    {
        return $this->getRecord()->name;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $year = $data['working_paper_year'] ?? null;
        unset($data['working_paper_year']);
        $record = parent::handleRecordUpdate($record, $data);
        if ($record->wasChanged('sop_id')) {
            WorkingPaperSetup::applySop($record, $year, auth()->id());
        }

        return $record;
    }

    protected function afterSave(): void
    {
        $project = $this->record;
        $client = $project->client;

        ProjectResource::sendProjectNotifications(
            "Project Updated",
            sprintf(
                "<strong>Client:</strong> %s<br><strong>Project:</strong> %s<br><strong>Type:</strong> %s<br><strong>Due Date:</strong> %s<br><strong>Updated by:</strong> %s",
                $client->name,
                $project->name,
                ucwords($project->type),
                $project->due_date->format('d M Y'),
                auth()->user()->name
            ),
            $project,
            'info',
            'View Project'
        );
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\ViewAction::make()->label('Lihat proyek'),
            Actions\ActionGroup::make([Actions\DeleteAction::make()->label('Hapus')])
                ->label('Opsi')->button()->color('gray')->icon('heroicon-m-ellipsis-horizontal'),
        ];
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->label('Simpan perubahan');
    }
}
