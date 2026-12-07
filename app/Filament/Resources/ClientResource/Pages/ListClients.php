<?php

namespace App\Filament\Resources\ClientResource\Pages;

use App\Filament\Resources\ClientResource;
use App\Models\Client;
use Filament\Actions;
use Filament\Resources\Pages\Page;

class ListClients extends Page
{
    protected static string $resource = ClientResource::class;

    protected static string $view = 'filament.resources.client-resource.pages.list-clients-clickup';

    public function getTitle(): string
    {
        return 'Clients';
    }

    public function getSubheading(): ?string
    {
        $counts = Client::query()->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status');
        $parts = [
            number_format($counts['Active'] ?? 0, 0, ',', '.') . ' klien aktif',
            number_format($counts['Inactive'] ?? 0, 0, ',', '.') . ' nonaktif',
        ];
        if ($counts->get('')) {
            $parts[] = number_format($counts->get(''), 0, ',', '.') . ' tanpa status';
        }

        return implode(' · ', $parts);
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\ActionGroup::make([
                Actions\Action::make('export_simple')
                    ->label('Simple Export')
                    ->icon('heroicon-o-document-arrow-down')
                    ->dispatchTo('clients.client-list-clickup', 'export-client-list', ['format' => 'simple']),

                Actions\Action::make('export_detailed')
                    ->label('Detailed Export (Multi-Sheet)')
                    ->icon('heroicon-o-document-chart-bar')
                    ->dispatchTo('clients.client-list-clickup', 'export-client-list', ['format' => 'detailed']),
            ])
                ->label('Export')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->button(),

            Actions\CreateAction::make()
                ->url(fn () => ClientResource::getUrl('create'))
                ->label('Tambah Client Baru')
                ->icon('heroicon-o-plus'),
        ];
    }
}
