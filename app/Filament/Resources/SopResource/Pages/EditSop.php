<?php

namespace App\Filament\Resources\SopResource\Pages;

use App\Filament\Resources\SopResource;
use Filament\Actions;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;

class EditSop extends EditRecord
{
    protected static string $resource = SopResource::class;
    protected static ?string $title = 'Edit SOP';
    protected ?bool $hasDatabaseTransactions = true;

    public function getSubheading(): string
    {
        return $this->getRecord()->name;
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\ActionGroup::make([Actions\DeleteAction::make()->label('Hapus')])
                ->label('Opsi')->button()->color('gray')->icon('heroicon-m-ellipsis-horizontal'),
        ];
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->label('Simpan perubahan');
    }
}
