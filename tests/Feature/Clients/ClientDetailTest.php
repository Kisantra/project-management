<?php

namespace Tests\Feature\Clients;

use App\Filament\Resources\ClientResource\Pages\ViewClient;
use App\Livewire\Client\Management\IdentitasTab;
use App\Livewire\Client\Management\KontrakTab;
use App\Livewire\Client\Management\TimTab;
use App\Models\Client;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ClientDetailTest extends TestCase
{
    use DatabaseTransactions;

    public function test_bookmarked_section_and_invalid_tab_values(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $staff = User::factory()->create();
        $staff->assignRole(Role::findOrCreate('super-admin', 'web'));
        $this->actingAs($staff);
        $client = Client::withoutEvents(fn () => Client::forceCreate(['name' => 'Contoh profil', 'status' => 'Active']));

        Livewire::withQueryParams(['tab' => 'kontrak'])
            ->test(ViewClient::class, ['record' => $client->id])
            ->assertSeeLivewire(KontrakTab::class)
            ->assertDontSeeLivewire(IdentitasTab::class)
            ->set('activeTab', 'tidak-dikenal')
            ->assertSet('activeTab', 'identitas')
            ->assertSeeLivewire(IdentitasTab::class);

        Livewire::withQueryParams(['tab' => ['lain']])
            ->test(ViewClient::class, ['record' => $client->id])
            ->assertSet('activeTab', 'identitas')
            ->assertSeeLivewire(IdentitasTab::class);
    }

    public function test_consultant_specializations_remain_a_list_when_the_picker_reopens(): void
    {
        $client = Client::withoutEvents(fn () => Client::forceCreate(['name' => 'Contoh tim', 'status' => 'Active']));
        Livewire::test(TimTab::class, ['client' => $client])
            ->assertSet('specializations', [])
            ->set('specializations', ['Pembukuan'])
            ->call('openAssignModal')
            ->assertSet('specializations', []);
    }
}
