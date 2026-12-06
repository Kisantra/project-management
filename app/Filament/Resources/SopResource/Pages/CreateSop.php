<?php

namespace App\Filament\Resources\SopResource\Pages;

use App\Filament\Resources\SopResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;

class CreateSop extends CreateRecord
{
    protected static string $resource = SopResource::class;
    protected static ?string $title = 'Buat SOP';
    protected ?bool $hasDatabaseTransactions = true;

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label('Buat SOP');
    }

    protected function getCreateAnotherFormAction(): Action
    {
        return parent::getCreateAnotherFormAction()->label('Simpan dan buat lagi');
    }
}
