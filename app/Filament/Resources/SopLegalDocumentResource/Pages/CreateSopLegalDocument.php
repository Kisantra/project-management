<?php

namespace App\Filament\Resources\SopLegalDocumentResource\Pages;

use App\Filament\Resources\SopLegalDocumentResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;

class CreateSopLegalDocument extends CreateRecord
{
    protected static string $resource = SopLegalDocumentResource::class;
    protected static ?string $breadcrumb = 'Tambah';
    protected static ?string $title = 'Tambah dokumen legal';

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label('Simpan dokumen');
    }

    protected function getCreateAnotherFormAction(): Action
    {
        return parent::getCreateAnotherFormAction()->label('Simpan dan tambah lagi');
    }

    protected function getCancelFormAction(): Action
    {
        return parent::getCancelFormAction()->label('Batal');
    }
}
