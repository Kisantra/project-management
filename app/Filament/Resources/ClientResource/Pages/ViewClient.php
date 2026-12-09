<?php

namespace App\Filament\Resources\ClientResource\Pages;

use App\Filament\Resources\ClientResource;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Url;
use Nben\FilamentRecordNav\Concerns\WithRecordNavigation;

class ViewClient extends ViewRecord
{
    use WithRecordNavigation;

    protected static string $resource = ClientResource::class;

    protected static string $view = 'filament.resources.client-resource.pages.view-clients';

    private const TABS = [
        'identitas' => 'Identitas',
        'relasi' => 'Relasi grup',
        'projek' => 'Proyek',
        'kontrak' => 'Kontrak',
        'dokumen' => 'Dokumen',
        'komunikasi' => 'Komunikasi',
        'compliance' => 'Kepatuhan',
        'karyawan' => 'Karyawan',
        'tim' => 'Tim konsultan',
    ];

    #[Url(as: 'tab', history: true, except: 'identitas')]
    public mixed $activeTab = 'identitas';

    protected function getViewData(): array
    {
        if (! is_string($this->activeTab) || ! isset(self::TABS[$this->activeTab])) {
            $this->activeTab = 'identitas';
        }

        return [...parent::getViewData(), 'tabs' => self::TABS];
    }

    public function getTitle(): string
    {
        return $this->record->name;
    }

    public function getHeader(): ?View
    {
        return view('filament.resources.client-resource.pages.client-header', ['client' => $this->record]);
    }

    protected function getRecordUrl(Model $record): string
    {
        $parameters = ['record' => $record];
        if (is_string($this->activeTab) && isset(self::TABS[$this->activeTab]) && $this->activeTab !== 'identitas') {
            $parameters['tab'] = $this->activeTab;
        }

        return ClientResource::getUrl('view', $parameters);
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->navigationAction('previous-record', $this->getPreviousRecord(), 'Klien sebelumnya', 'heroicon-o-chevron-left'),
            $this->navigationAction('next-record', $this->getNextRecord(), 'Klien berikutnya', 'heroicon-o-chevron-right'),
            EditAction::make()->label('Ubah profil')->icon('heroicon-m-pencil-square'),
        ];
    }

    private function navigationAction(string $name, ?Model $record, string $label, string $icon): Action
    {
        return Action::make($name)
            ->label($label)->hiddenLabel()->tooltip($label)
            ->extraAttributes(['aria-label' => $label])
            ->icon($icon)->outlined()->color('gray')
            ->disabled($record === null)
            ->url(fn () => $record ? $this->getRecordUrl($record) : null);
    }

    protected function getAllRelationManagers(): array
    {
        return [];
    }
}
