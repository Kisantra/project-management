<?php

namespace Tests\Feature\Clients;

use App\Filament\Resources\ClientResource\Pages\EditClient;
use App\Filament\Resources\ClientResource\RelationManagers\ApplicationsRelationManager;
use App\Filament\Resources\ClientResource\RelationManagers\ClientDocumentsRelationManager;
use App\Filament\Resources\ClientResource\RelationManagers\ProgressRelationManager;
use App\Models\Application;
use App\Models\ApplicationClient;
use App\Models\Client;
use App\Models\ClientCredential;
use App\Models\Pic;
use App\Models\User;
use App\Services\Clients\CoretaxPic;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ClientEditPicTest extends TestCase
{
    use DatabaseTransactions;

    private Client $client;

    private const NIK = '0123456789012678';

    protected function setUp(): void
    {
        parent::setUp();
        config(['broadcasting.default' => 'null']);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate('super-admin', 'web'));
        $this->actingAs($user);
        $this->client = Client::forceCreate([
            'name' => 'Klien pribadi '.uniqid(), 'client_type' => 'Pribadi', 'status' => 'Active',
        ]);
    }

    private function primary(bool $active = true): ClientCredential
    {
        $credential = ClientCredential::forceCreate([
            'core_tax_user_id' => '0123.4567.8901.2678', 'core_tax_password' => 'sandi-utama',
            'credential_type' => 'general', 'is_active' => $active,
        ]);
        $this->client->clientCredential()->associate($credential)->save();

        return $credential;
    }

    private function application(string $name = 'Core Tax', string $login = self::NIK, bool $active = true, ?Client $client = null): ApplicationClient
    {
        $app = Application::firstOrCreate(['name' => $name], ['logo' => '', 'app_url' => '']);

        return ApplicationClient::forceCreate([
            'client_id' => ($client ?? $this->client)->id, 'application_id' => $app->id, 'username' => $login,
            'password' => 'sandi-aplikasi', 'is_active' => $active,
        ]);
    }

    private function edit()
    {
        return Livewire::test(EditClient::class, ['record' => $this->client->getRouteKey()]);
    }

    public function test_edit_shows_all_sections_in_order_and_related_tables_without_tabs(): void
    {
        $this->edit()
            ->assertSeeInOrder(['Profil & PIC', 'Perpajakan', 'Akun & akses', 'Kontak', 'Kontrak', 'Simpan perubahan'])
            ->assertDontSeeHtml('role="tablist"')
            ->assertSeeLivewire(ProgressRelationManager::class)
            ->assertSeeLivewire(ApplicationsRelationManager::class)
            ->assertSeeLivewire(ClientDocumentsRelationManager::class);
    }

    public function test_application_passwords_are_hidden_when_the_table_loads_on_scroll(): void
    {
        $this->application();

        Livewire::test(ApplicationsRelationManager::class, [
            'ownerRecord' => $this->client,
            'pageClass' => EditClient::class,
        ])->assertSee(self::NIK)->assertDontSee('sandi-aplikasi');
    }

    public function test_yes_requests_approval_and_a_new_pic_is_only_created_on_save(): void
    {
        $this->primary();
        $page = $this->edit()->assertSee('Profil & PIC')->assertSee('Akun Coretax terhubung')
            ->assertSet('data.pic_is_self', 'no')->assertSet('mountedActions', [])
            ->set('data.pic_is_self', 'yes')->assertActionMounted('useCoretax')
            ->assertSee('NIK •••• 2678')->assertSet('creatingPic', false);
        $page->call('unmountAction')->assertSet('creatingPic', false)->assertSet('data.pic_id', null)
            ->mountAction('useCoretax')->callMountedAction()->assertHasNoActionErrors()
            ->assertSet('creatingPic', true)
            ->assertSet('data.new_pic.name', $this->client->name)
            ->assertSet('data.new_pic.nik', self::NIK)
            ->assertSet('data.new_pic.password', 'sandi-utama');
        $this->assertDatabaseMissing('pics', ['nik' => self::NIK]);
        $page->set('data.email', 'bukan-email')->call('save')->assertHasFormErrors(['email']);
        $this->assertDatabaseMissing('pics', ['nik' => self::NIK]);
        $page->set('data.email', 'contoh@example.test')->call('save')->assertHasNoFormErrors()
            ->assertSet('creatingPic', false);
        $pic = $this->client->refresh()->pic;
        $this->assertSame(self::NIK, $pic->nik);
        $this->assertSame('sandi-utama', $pic->password);
        $this->assertSame($this->client->name, $pic->name);
        $page->call('save')->assertHasNoFormErrors();
        $this->assertSame(1, Pic::where('nik', self::NIK)->count());
    }

    public function test_matching_nik_links_an_existing_pic_without_overwriting_their_credentials(): void
    {
        $this->application();
        $pic = Pic::forceCreate(['name' => 'Pemilik PIC', 'nik' => self::NIK, 'password' => 'tetap-rahasia']);
        $this->edit()->set('data.pic_is_self', 'yes')->assertActionMounted('useCoretax')
            ->assertSee('NIK sudah terdaftar')->assertDontSee('tetap-rahasia')->assertDontSee('sandi-aplikasi')
            ->callMountedAction()->assertSet('data.pic_id', $pic->id)
            ->assertSet('data.name', $this->client->name)->assertSet('creatingPic', false)
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame($pic->id, $this->client->refresh()->pic_id);
        $this->assertSame('tetap-rahasia', $pic->refresh()->password);
        $this->edit()->assertSet('data.pic_is_self', 'yes')->assertSet('mountedActions', [])
            ->set('data.pic_is_self', 'no')->call('save')->assertHasNoFormErrors();
        $this->assertNull($this->client->refresh()->pic_id);
        $this->assertModelExists($pic);
    }

    public function test_only_the_current_clients_active_coretax_accounts_are_offered(): void
    {
        $this->primary(false);
        $this->application('Coretax', active: false);
        $this->application('DJP Online');
        $this->application(client: Client::forceCreate(['name' => 'Klien lain '.uniqid(), 'status' => 'Active']));
        $this->edit()->assertDontSee('Akun Coretax terhubung')->set('data.pic_is_self', 'yes')
            ->assertSet('mountedActions', [])->call('save')->assertHasFormErrors(['pic_id' => 'required'])
            ->call('startNewPic')->assertSet('data.new_pic.password', null)
            ->set('data.pic_is_self', 'no')->assertSet('creatingPic', false)
            ->call('save')->assertHasNoFormErrors();
        $this->assertNull($this->client->refresh()->pic_id);
    }

    public function test_invalid_login_is_never_used_as_a_nik_and_changing_client_type_clears_the_draft(): void
    {
        $this->application('Coretax', 'nomor1234567890123456');
        $this->edit()->set('data.pic_is_self', 'yes')->assertActionMounted('useCoretax')
            ->assertDontSee('sandi-aplikasi')->assertSee('NIK perlu diisi')->callMountedAction()
            ->assertSet('data.new_pic.nik', null)->assertSet('data.new_pic.password', 'sandi-aplikasi')
            ->call('save')->assertHasFormErrors(['new_pic.nik' => 'required'])
            ->set('data.client_type', 'Badan')->assertSet('creatingPic', false)->assertDontSee('sandi-aplikasi')
            ->assertFormFieldIsHidden('pic_is_self')->assertFormFieldIsVisible('pic_id');
    }

    public function test_account_is_rechecked_before_filling_and_ambiguous_accounts_require_a_choice(): void
    {
        $this->primary();
        $this->application(login: '0123456789018888');
        $choices = CoretaxPic::choices($this->client, $this->client->name);
        $applicationKey = array_key_last($choices);
        $page = $this->edit()->set('data.pic_is_self', 'yes')->assertActionMounted('useCoretax')
            ->assertSee('NIK •••• 2678')->assertSee('NIK •••• 8888')
            ->callMountedAction()->assertHasActionErrors(['account' => 'required']);
        $this->client->applicationCredentials()->update(['is_active' => false]);
        $page->setActionData(['account' => $applicationKey])->callMountedAction()
            ->assertHasActionErrors(['account' => 'in'])->assertSet('creatingPic', false);
    }

    public function test_saved_primary_account_can_be_used_without_reopening_the_page(): void
    {
        $this->edit()->assertDontSee('Akun Coretax terhubung')
            ->set('data.clientCredential.core_tax_user_id', self::NIK)
            ->set('data.clientCredential.core_tax_password', 'sandi-core-baru')
            ->call('save')->assertHasNoFormErrors()
            ->assertSee('Akun Coretax terhubung')
            ->set('data.pic_is_self', 'yes')->assertActionMounted('useCoretax')
            ->callMountedAction()->assertSet('data.new_pic.password', 'sandi-core-baru')
            ->set('data.pic_is_self', 'no')->call('save')->assertHasNoFormErrors();
        $this->assertSame(self::NIK, $this->client->refresh()->clientCredential->core_tax_user_id);
        $this->assertNull($this->client->pic_id);
        $this->assertDatabaseMissing('pics', ['nik' => self::NIK]);
    }

    public function test_manual_registration_still_works_for_companies_without_renaming_the_client(): void
    {
        $name = $this->client->name;
        $this->edit()->set('data.client_type', 'Badan')->set('data.client_subtype', 'Perseroan Terbatas (PT)')
            ->callFormComponentAction('pic_id', 'registerPic')
            ->assertSet('creatingPic', true)->assertSet('data.new_pic.name', null)
            ->set('data.new_pic.name', 'Nama direktur')
            ->set('data.new_pic.nik', self::NIK)
            ->set('data.new_pic.password', 'manual-123')
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame('Nama direktur', $this->client->refresh()->pic->name);
        $this->assertSame($name, $this->client->name);
    }
}
