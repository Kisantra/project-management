<?php

namespace App\Filament\Resources\SopLegalDocumentResource\Pages;

use App\Filament\Resources\SopLegalDocumentResource;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditSopLegalDocument extends EditRecord
{
    protected static string $resource = SopLegalDocumentResource::class;
    protected static ?string $breadcrumb = 'Edit';
    protected static ?string $title = 'Edit dokumen legal';

    public function getSubheading(): string
    {
        return $this->getRecord()->name;
    }

    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make([DeleteAction::make()->label('Hapus dokumen')])
                ->label('Opsi')->button()->color('gray')->icon('heroicon-m-ellipsis-horizontal'),
        ];
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->label('Simpan perubahan');
    }

    protected function getCancelFormAction(): Action
    {
        return parent::getCancelFormAction()->label('Batal');
    }
}
