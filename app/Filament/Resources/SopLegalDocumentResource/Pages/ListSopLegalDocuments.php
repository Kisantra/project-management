<?php

namespace App\Filament\Resources\SopLegalDocumentResource\Pages;

use App\Filament\Resources\SopLegalDocumentResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;

class ListSopLegalDocuments extends ListRecords
{
    protected static string $resource = SopLegalDocumentResource::class;
    protected static ?string $breadcrumb = 'Daftar';
    protected static ?string $title = 'Dokumen legal SOP';
    protected ?string $subheading = 'Atur jenis dokumen dan ketentuan yang berlaku di checklist legal klien.';

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Tambah dokumen')->icon('heroicon-m-plus')];
    }

    #[Computed]
    public function statusCounts(): Collection
    {
        return SopLegalDocumentResource::getEloquentQuery()->selectRaw('is_active, count(*) as total')
            ->groupBy('is_active')->pluck('total', 'is_active');
    }

    public function getTabs(): array
    {
        return [
            'semua' => Tab::make('Semua')->badge(fn () => $this->statusCounts->sum()),
            'aktif' => Tab::make('Aktif')->badge(fn () => $this->statusCounts->get(1, 0))
                ->modifyQueryUsing(fn (Builder $query) => $query->active()),
            'nonaktif' => Tab::make('Nonaktif')->badge(fn () => $this->statusCounts->get(0, 0))
                ->modifyQueryUsing(fn (Builder $query) => $query->where('is_active', false)),
        ];
    }
}
