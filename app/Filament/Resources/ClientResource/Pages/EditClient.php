<?php

namespace App\Filament\Resources\ClientResource\Pages;

use App\Filament\Resources\ClientResource;
use App\Models\Client;
use App\Models\Pic;
use App\Services\Clients\CoretaxPic;
use Filament\Actions;
use Filament\Forms\Components\Radio;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Resources\RelationManagers\RelationGroup;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Arr;
use Livewire\Attributes\Locked;

class EditClient extends EditRecord
{
    protected static string $resource = ClientResource::class;

    protected ?bool $hasDatabaseTransactions = true;

    #[Locked]
    public bool $creatingPic = false;

    /** Keep unselected application accounts out of the Livewire snapshot. */
    private ?array $coretaxChoices = null;

    public function getTitle(): string
    {
        return 'Ubah profil · '.$this->getRecord()->name;
    }

    public function getHeader(): View
    {
        return view('filament.resources.client-resource.pages.client-header', [
            'client' => $this->getRecord(), 'editing' => true,
        ]);
    }

    protected function getAllRelationManagers(): array
    {
        return [RelationGroup::make('Data terkait', parent::getAllRelationManagers())];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['pic_is_self'] = $data['client_type'] === 'Pribadi' && filled($data['pic_id']) ? 'yes' : 'no';

        return $data;
    }

    public function changePicChoice(?string $choice): void
    {
        if ($choice !== 'yes') {
            $this->discardNewPic();
            $this->data['pic_id'] = null;
        } elseif ($this->accounts()) {
            $this->mountAction('useCoretax');
        }
    }

    private function accounts(): array
    {
        if (($this->data['client_type'] ?? null) !== 'Pribadi') {
            return [];
        }

        return $this->coretaxChoices ??= CoretaxPic::choices($this->getRecord(), trim((string) ($this->data['name'] ?? '')));
    }

    public function hasCoretaxAccount(): bool
    {
        return (bool) $this->accounts();
    }

    public function useCoretaxAction(): Actions\Action
    {
        return Actions\Action::make('useCoretax')
            ->label('Isi dari Coretax')->icon('heroicon-m-arrow-down-tray')->link()
            ->disabled(fn () => ($this->data['pic_is_self'] ?? null) !== 'yes' || $this->creatingPic || ! $this->accounts())
            ->modalHeading('Gunakan akun Coretax untuk PIC?')
            ->modalDescription(fn () => 'Periksa akun milik '.($this->data['name'] ?: 'klien ini').'. '
                .(filled($this->data['pic_id']) ? 'Pilihan PIC saat ini akan diganti. ' : '')
                .'Perubahan berlaku setelah profil disimpan.')
            ->modalWidth('md')
            ->modalSubmitActionLabel('Gunakan akun ini')
            ->modalCancelActionLabel('Batal')
            ->form(fn () => [
                Radio::make('account')->label('Akun Coretax')->hiddenLabel()->required()
                    ->options(collect($this->accounts())->map->label()->all())
                    ->descriptions(collect($this->accounts())->map->description()->all())
                    ->default(count($this->accounts()) === 1 ? array_key_first($this->accounts()) : null)
                    ->in(array_keys($this->accounts()))
                    ->validationMessages(['required' => 'Pilih akun Coretax.', 'in' => 'Data akun berubah. Buka kembali konfirmasi.']),
            ])
            ->action(function (array $data): void {
                $this->authorizeAccess();
                $source = $this->accounts()[$data['account']];
                if ($source->existing) {
                    $this->data['pic_id'] = $source->existing->getKey();

                    return;
                }

                $this->startNewPic();
                $this->data['new_pic']['name'] = $source->name;
                $this->data['new_pic']['nik'] = $source->nik;
                $this->data['new_pic']['password'] = $source->password;
            });
    }

    public function startNewPic(): void
    {
        $this->creatingPic = true;
        $this->data['new_pic'] = [
            'name' => $this->data['client_type'] === 'Pribadi' ? $this->data['name'] : null,
            'nik' => null, 'password' => null, 'status' => 'active',
        ];
    }

    public function discardNewPic(): void
    {
        $this->creatingPic = false;
        unset($this->data['new_pic']);
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        if ($data['client_type'] === 'Pribadi' && $this->data['pic_is_self'] !== 'yes') {
            $data['pic_id'] = null;
        } elseif ($this->creatingPic && isset($data['new_pic'])) {
            $pic = Pic::create(Arr::only($data['new_pic'], ['name', 'nik', 'password', 'status']));
            $data['pic_id'] = $pic->getKey();
        }
        unset($data['new_pic']);

        return $data;
    }

    protected function afterSave(): void
    {
        $this->data['pic_id'] = $this->getRecord()->pic_id;
        $this->discardNewPic();
    }

    protected function getSaveFormAction(): Actions\Action
    {
        return parent::getSaveFormAction()->label('Simpan perubahan')->icon('heroicon-m-check');
    }

    protected function getCancelFormAction(): Actions\Action
    {
        return parent::getCancelFormAction()->label('Batal');
    }

    protected function getSavedNotificationTitle(): string
    {
        return 'Profil klien tersimpan';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\ViewAction::make()->label('Lihat profil')->icon('heroicon-o-eye')->color('gray'),
            Actions\DeleteAction::make()
                ->label('Hapus klien')->icon('heroicon-o-trash')->iconButton()->tooltip('Hapus klien')
                ->modalHeading('Hapus klien?')->modalSubmitActionLabel('Hapus')->modalCancelActionLabel('Batal')
                ->before(function (Actions\DeleteAction $action, Client $record): void {
                    $projects = $record->projects()->count();

                    if ($projects === 0) {
                        return;
                    }

                    // projects.client_id has no ON DELETE rule, so deleting would fail
                    // with a foreign key error (Watchpost #16). Say why instead.
                    Notification::make()
                        ->danger()
                        ->title('Klien tidak bisa dihapus')
                        ->body("{$record->name} masih punya {$projects} proyek. Pindahkan atau hapus proyeknya dulu, atau nonaktifkan klien ini.")
                        ->send();

                    $action->cancel();
                }),
        ];
    }
}
