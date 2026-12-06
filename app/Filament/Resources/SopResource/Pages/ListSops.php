<?php

namespace App\Filament\Resources\SopResource\Pages;

use App\Filament\Resources\SopResource;
use Filament\Actions;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListSops extends ListRecords
{
    protected static string $resource = SopResource::class;
    protected static ?string $title = 'Prosedur proyek';
    protected ?string $subheading = 'Atur tahapan, tugas, dokumen, dan kertas kerja yang disiapkan untuk proyek.';

    protected function getHeaderActions(): array
    {
        return [Actions\CreateAction::make()->label('Buat SOP')->icon('heroicon-m-plus')];
    }

    public function updatedActiveTab(): void
    {
        $this->isTableReordering = false;
        parent::updatedActiveTab();
    }

    public function getTabs(): array
    {
        $total = SopResource::getEloquentQuery()->count();
        $used = SopResource::getEloquentQuery()->has('projects')->count();

        return [
            'semua' => Tab::make('Semua SOP')->badge($total),
            'digunakan' => Tab::make('Sudah digunakan')->badge($used)->modifyQueryUsing(fn (Builder $query) => $query->has('projects')),
            'tersedia' => Tab::make('Belum digunakan')->badge($total - $used)->modifyQueryUsing(fn (Builder $query) => $query->doesntHave('projects')),
        ];
    }
}
