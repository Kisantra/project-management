<?php

namespace App\Filament\Resources\ProjectResource\Pages;

use App\Filament\Resources\ProjectResource;
use App\Http\Middleware\UseIndonesianLocale;
use App\Services\Projects\ProjectCreator;
use App\Models\Sop;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateProject extends CreateRecord
{
    protected static string $resource = ProjectResource::class;
    protected static string|array $routeMiddleware = [UseIndonesianLocale::class];
    protected static ?string $title = 'Buat proyek';
    protected ?bool $hasDatabaseTransactions = true;
    protected array $userProjectData = [];
    private array $assignmentSummary;
    private ?int $paperYear = null;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // Store user project data for use after creation
        $this->userProjectData = $data['userProject'] ?? [];
        $this->paperYear = $data['working_paper_year'] ?? null;

        // Only keep the fields that belong to the projects table
        return ProjectCreator::attributes($data);
    }

    protected function afterFill(): void
    {
        $sopId = request()->query('sop');
        if (is_string($sopId) && ctype_digit($sopId) && ($sop = Sop::find($sopId))) {
            $this->data['sop_id'] = $sop->id;
            $this->data['steps'] = $sop->projectChecklist();
        }
    }

    protected function afterCreate(): void
    {
        $this->assignmentSummary = app(ProjectCreator::class)->afterCreate($this->record, $this->userProjectData, $this->paperYear);
    }

    protected function getCreatedNotification(): Notification
    {
        $message = $this->assignmentSummary['assigned'].' anggota terhubung ke proyek.';
        if ($roles = $this->assignmentSummary['roles']) {
            $message .= ' Peran otomatis mencakup '.$roles.'.';
        }

        return Notification::make()->success()->title('Proyek berhasil dibuat')->body($message);
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label('Buat proyek');
    }

    protected function getCreateAnotherFormAction(): Action
    {
        return parent::getCreateAnotherFormAction()->label('Simpan dan buat lagi');
    }
}
