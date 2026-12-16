<?php

namespace App\Filament\Resources\ClientResource;

use App\Filament\Resources\ClientResource;
use App\Filament\Resources\ClientResource\Pages\EditClient;
use App\Models\Pic;
use Filament\Forms\Components\Actions\Action;
use Filament\Forms\Components\Group;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Forms\Components\View;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;

final class ClientEditForm
{
    public static function configure(Form $form): Form
    {
        return $form->schema([
            Group::make([
                Section::make('Profil & PIC')->icon('heroicon-o-user-circle')
                    ->extraAttributes(['class' => 'client-edit-profile'])
                    ->schema([self::identity(), self::responsiblePerson()]),

                Section::make('Perpajakan')->icon('heroicon-o-identification')
                    ->columns(2)
                    ->schema([
                        ClientResource::npwpField(),
                        TextInput::make('EFIN')->label('EFIN')->placeholder('Masukkan EFIN'),
                        ClientResource::pkpStatusField()->columnSpan(1)
                            ->helperText(fn (Get $get) => $get('pkp_status') === 'Non-PKP'
                                ? 'Kontrak PPN dinonaktifkan untuk klien Non-PKP.' : null),
                        ClientResource::kluField(),
                        ClientResource::accountRepresentativeField()
                            ->placeholder('Pilih atau cari AR')->helperText(null),
                    ]),

                ClientResource::credentialsSection()->heading('Akun & akses')
                    ->description('Kelola data masuk Coretax, DJP Online, dan email klien.')
                    ->collapsible(false),

                Section::make('Kontak')->icon('heroicon-o-phone')
                    ->description(fn (Get $get) => ($count = count($get('contacts') ?? []))
                        ? "$count kontak" : 'Belum ada kontak.')
                    ->schema([ClientResource::contactsField()->hiddenLabel()->collapsed()]),

                ClientResource::contractSection()->heading('Kontrak')
                    ->description('Pilih layanan sesuai kontrak klien.')->collapsible(false),
            ])->columnSpanFull()->extraAttributes(['class' => 'client-edit-sections client-profile']),
        ]);
    }

    private static function identity(): Group
    {
        return Group::make()
            ->columns(2)
            ->schema([
                ClientResource::nameField()->label('Nama klien')->placeholder('Nama lengkap atau nama badan'),
                ClientResource::emailField()->label('Email klien')->placeholder('nama@contoh.id'),
                ClientResource::clientTypeField()->label('Jenis klien')->columnSpan(1)->helperText(null)->selectablePlaceholder(false)
                    ->afterStateUpdated(fn (EditClient $livewire) => $livewire->discardNewPic()),
                ClientResource::clientSubtypeField()->columnSpan(1)->helperText(null),
                ClientResource::statusField()->label('Status klien')->selectablePlaceholder(false)
                    ->options(['Active' => 'Aktif', 'Inactive' => 'Nonaktif']),
                ClientResource::groupField()->label('Grup klien')->columnSpan(1)->helperText(null),
                ClientResource::addressField()->label('Alamat')->placeholder('Alamat lengkap')
                    ->columnSpan(fn (Get $get) => in_array($get('client_type'), ['Badan', 'Pemerintah']) ? 'full' : 1),
                ClientResource::logoField()->label('Foto atau logo')->hint('Maks. 5 MB')
                    ->placeholder('Seret gambar ke sini atau <span class="filepond--label-action">pilih berkas</span>')
                    ->imagePreviewHeight('104'),
            ]);
    }

    private static function responsiblePerson(): Group
    {
        return Group::make()
            ->extraAttributes(['class' => 'client-edit-pic'])
            ->visible(fn (Get $get) => in_array($get('client_type'), ['Pribadi', 'Badan'], true))
            ->schema([
                ToggleButtons::make('pic_is_self')
                    ->label('Individu ini terdaftar sebagai PIC?')
                    ->options(['no' => 'Tidak', 'yes' => 'Ya'])
                    ->grouped()->live()->dehydrated(false)
                    ->visible(fn (Get $get) => $get('client_type') === 'Pribadi')
                    ->afterStateUpdated(fn (EditClient $livewire, $state) => $livewire->changePicChoice($state)),
                View::make('filament.resources.client-resource.pages.coretax-pic')
                    ->visible(fn (Get $get, EditClient $livewire) => $get('client_type') === 'Pribadi' && ! $livewire->creatingPic),
                Select::make('pic_id')
                    ->label('PIC terdaftar')->placeholder('Cari nama PIC')->searchable()->live()
                    ->options(fn (Get $get) => ClientResource::picOptions($get('client_type')))
                    ->visible(fn (Get $get, EditClient $livewire) => ! $livewire->creatingPic
                        && ($get('client_type') === 'Badan' || $get('pic_is_self') === 'yes'))
                    ->required(fn (Get $get) => $get('client_type') === 'Pribadi')
                    ->exists(Pic::class, 'id')
                    ->hintAction(Action::make('registerPic')->label('PIC baru')->icon('heroicon-m-plus')
                        ->action(fn (EditClient $livewire) => $livewire->startNewPic()))
                    ->afterStateUpdated(function (Get $get, Set $set, $state) {
                        if ($get('client_type') === 'Pribadi' && $state && ($pic = Pic::find($state))) {
                            $set('name', $pic->name);
                        }
                    })
                    ->helperText(fn (Get $get) => $get('client_type') === 'Pribadi'
                        ? 'Memilih PIC dari daftar akan menyesuaikan nama klien.' : 'Opsional untuk klien badan.'),
                Placeholder::make('linked_pic')->label('NIK PIC')
                    ->visible(fn (Get $get, EditClient $livewire) => ! $livewire->creatingPic
                        && $get('client_type') === 'Pribadi' && filled($get('pic_id')))
                    ->content(fn (Get $get) => '•••• •••• •••• '.substr((string) Pic::whereKey($get('pic_id'))->value('nik'), -4)),
                Group::make([
                    TextInput::make('name')->label('Nama PIC')->required()->maxLength(255)
                        ->hintAction(Action::make('discardPic')->label('Batal buat PIC')
                            ->action(fn (EditClient $livewire) => $livewire->discardNewPic())),
                    TextInput::make('nik')->label('NIK PIC')->inputMode('numeric')->required()
                        ->regex('/^[0-9]{16}$/D')->maxLength(16)->unique(table: Pic::class, column: 'nik')
                        ->validationMessages(['regex' => 'Masukkan 16 digit NIK.', 'unique' => 'NIK sudah terdaftar. Pilih PIC dari daftar.']),
                    TextInput::make('password')->label('Kata sandi PIC')->required()->password()->revealable()
                        ->autocomplete('new-password')->minLength(8)->maxLength(255),
                    Select::make('status')->label('Status PIC')->required()->selectablePlaceholder(false)
                        ->options(['active' => 'Aktif', 'inactive' => 'Nonaktif'])->in(['active', 'inactive'])
                        ->helperText('PIC baru akan dibuat saat Anda menyimpan perubahan.'),
                ])->statePath('new_pic')->visible(fn (EditClient $livewire) => $livewire->creatingPic),
            ]);
    }
}
