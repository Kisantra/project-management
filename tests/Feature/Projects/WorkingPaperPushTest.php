<?php

namespace Tests\Feature\Projects;

use App\Jobs\SendWorkingPaperPush;
use App\Livewire\Projects\Components\ProjectWorkingPaper;
use App\Models\Client;
use App\Models\Project;
use App\Models\PushDevice;
use App\Models\User;
use App\Models\WorkingPaper;
use App\Services\WebPush\PushSender;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Minishlink\WebPush\VAPID;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class WorkingPaperPushTest extends TestCase
{
    use DatabaseTransactions;

    private function staff(string $role = 'super-admin'): User
    {
        $user = User::factory()->create(['status' => 'active']);
        $user->assignRole(Role::findOrCreate($role, 'web'));

        $this->enterFixtureWorkspace($user);

        return $user;
    }

    private function paper(User $author): WorkingPaper
    {
        $client = Client::withoutEvents(fn () => Client::create(['name' => 'Klien push', 'status' => 'Active']));
        $project = Project::withoutEvents(fn () => Project::create([
            'department_id' => $this->workspaceFixture()->department_id,
            'client_id' => $client->id, 'type' => 'single', 'name' => 'Uji push', 'status' => 'analysis', 'due_date' => today()->addWeek(),
        ]));
        $paper = $project->workingPapers()->create([
            'prepared_by' => $author->id, 'tax_year' => 2023, 'index_code' => 'P-1', 'type' => 'inventory_test', 'title' => 'Uji arus barang',
        ]);
        $paper->gridRows()->create(['section' => 'rows', 'sort' => 1, 'cells' => ['item' => 'Barang', 'unit' => 'sak', 'opening_qty' => '2', 'purchases_qty' => '0', 'closing_qty' => '0', 'reported_sold_qty' => '2']]);

        return $paper->refresh();
    }

    private function device(User $user): PushDevice
    {
        return PushDevice::create(['user_id' => $user->id, 'device_key' => (string) Str::uuid(), 'endpoint_hash' => hash('sha256', Str::random()), 'subscription' => []]);
    }

    private function unreadableDevice(User $user): PushDevice
    {
        $device = $this->device($user);
        $otherKey = new Encrypter(Encrypter::generateKey('AES-256-CBC'), 'AES-256-CBC');
        DB::table('push_devices')->where('id', $device->id)->update([
            'subscription' => $otherKey->encryptString('{"endpoint":"https://example.test/private"}'),
        ]);

        return $device->refresh();
    }

    private function subscription(): array
    {
        return ['endpoint' => 'https://fcm.googleapis.com/fcm/send/'.Str::uuid(), 'keys' => [
            'p256dh' => VAPID::createVapidKeys()['publicKey'], 'auth' => rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '='),
        ]];
    }

    public function test_paper_job_skips_unreadable_subscription_without_removing_devices(): void
    {
        Queue::fake();
        $author = $this->staff();
        $reviewer = $this->staff();
        $device = $this->unreadableDevice($reviewer);
        $other = $this->device($reviewer);
        $paper = $this->paper($author);
        Livewire::actingAs($author)->test(ProjectWorkingPaper::class, ['project' => $paper->project, 'sheet' => 'P'])
            ->call('submit')->assertHasNoErrors();
        $job = Queue::pushed(SendWorkingPaperPush::class)->firstWhere('deviceId', $device->id);
        $sender = $this->partialMock(PushSender::class);
        $sender->shouldReceive('keys')->andReturn(VAPID::createVapidKeys());
        Log::spy();

        $job->handle($sender);

        Log::shouldHaveReceived('warning')->once()->with('Cannot decrypt Web Push subscription.', ['device_id' => $device->id]);
        $this->assertSame('submitted', $paper->refresh()->status);
        $this->assertNotNull($paper->visibleRevision(null));
        $this->assertSame($device->getRawOriginal('subscription'), $device->fresh()->getRawOriginal('subscription'));
        Queue::assertPushed(SendWorkingPaperPush::class, fn ($job) => $job->deviceId === $other->id);
        $this->assertModelExists($other);
    }

    public function test_device_state_allows_reactivation_when_subscription_is_unreadable(): void
    {
        $user = $this->staff();
        $device = $this->unreadableDevice($user);
        $this->mock(PushSender::class)->shouldReceive('keys')->andReturn(['publicKey' => 'test']);
        $this->actingAs($user)->withCredentials()->withCookie(PushDevice::COOKIE, $device->device_key);

        $this->getJson('/notifikasi/perangkat')->assertOk()->assertExactJson(['publicKey' => 'test', 'endpoint' => null]);
        $this->assertModelExists($device);
    }

    public function test_only_the_owner_can_replace_an_unreadable_subscription(): void
    {
        $user = $this->staff();
        $device = $this->unreadableDevice($user);
        $this->mock(PushSender::class)->shouldReceive('keys')->andReturn(['publicKey' => 'test']);
        $this->withCredentials()->withCookie(PushDevice::COOKIE, $device->device_key);
        $data = $this->subscription();

        $this->actingAs($this->staff())->putJson('/notifikasi/perangkat', $data)->assertConflict();
        $this->actingAs($user)->putJson('/notifikasi/perangkat', $data)->assertOk();
        $this->getJson('/notifikasi/perangkat')->assertJsonPath('endpoint', $data['endpoint']);
        $this->assertSame($data['keys'], $device->refresh()->subscription['keys']);
        $this->assertStringNotContainsString($data['endpoint'], $device->getRawOriginal('subscription'));
    }

    public function test_staff_can_subscribe_and_disable_only_this_device(): void
    {
        $user = $this->staff();
        $other = $this->device($user);
        $this->mock(PushSender::class)->shouldReceive('keys')->andReturn(['publicKey' => 'test']);
        $data = $this->subscription();
        $this->actingAs($user)->putJson('/notifikasi/perangkat', $data)->assertOk()->assertCookie(PushDevice::COOKIE);
        $device = PushDevice::where('endpoint_hash', hash('sha256', $data['endpoint']))->sole();
        $this->assertSame($data['keys'], $device->subscription['keys']);
        $this->withCredentials()->withCookie(PushDevice::COOKIE, $device->device_key);
        $this->putJson('/notifikasi/perangkat', $data)->assertOk();
        $this->getJson('/notifikasi/perangkat')->assertJsonPath('endpoint', $data['endpoint']);
        $this->putJson('/notifikasi/perangkat', ['endpoint' => 'https://example.com/test'] + $data)->assertUnprocessable();
        $this->deleteJson('/notifikasi/perangkat')->assertOk();
        $this->assertModelMissing($device);
        $this->assertModelExists($other);
        $this->actingAs($this->staff('client'))->putJson('/notifikasi/perangkat', $data)->assertForbidden();
    }

    public function test_server_command_sends_a_dashboard_notification_only_to_the_selected_account(): void
    {
        $user = $this->staff();
        $this->device($user);
        $this->device($user);
        $this->device($this->staff());
        $sender = $this->mock(PushSender::class);
        $sender->shouldReceive('keys')->andReturn(['publicKey' => 'configured']);
        $sender->shouldReceive('send')->twice()
            ->withArgs(fn ($device, $message) => $device->user_id == $user->id && $message['url'] === '/' && str_starts_with($message['tag'], 'webpush-test-'))
            ->andReturn(true);

        $this->artisan('webpush:test', ['email' => $user->email])
            ->expectsOutput('Layanan push menerima pesan untuk 2 dari 2 perangkat.')->assertSuccessful();
    }

    public function test_server_command_reports_missing_devices_and_partial_delivery(): void
    {
        $user = $this->staff();
        $this->artisan('webpush:test', ['email' => $user->email])->assertFailed();
        $expired = $this->device($user);
        $failed = $this->device($user);
        $this->device($user);
        $sender = $this->mock(PushSender::class);
        $sender->shouldReceive('keys')->andReturn(['publicKey' => 'configured']);
        $sender->shouldReceive('send')->times(3)->andReturnUsing(fn ($device) => match ($device->id) {
            $expired->id => false,
            $failed->id => throw new \RuntimeException('provider', 503),
            default => true,
        });

        $this->artisan('webpush:test', ['email' => $user->email])
            ->expectsOutput("Perangkat #{$expired->id} tidak dapat menerima pesan. Aktifkan notifikasi kembali.")
            ->expectsOutput("Perangkat #{$failed->id} gagal dikirim (HTTP 503).")
            ->expectsOutput('Layanan push menerima pesan untuk 1 dari 3 perangkat.')->assertFailed();
    }

    public function test_expiry_keeps_push_but_explicit_logout_and_account_switch_unlink_current_device(): void
    {
        $user = $this->staff();
        $device = $this->device($user);
        $other = $this->device($user);
        request()->cookies->set(PushDevice::COOKIE, $device->device_key);
        event(new Logout('web', $user));
        $this->assertModelExists($device);
        event(new Login('web', $user, false));
        $this->assertModelExists($device);
        event(new Login('web', $this->staff(), false));
        $this->assertModelMissing($device);
        $current = $this->device($user);
        $this->actingAs($user)->withCookie(PushDevice::COOKIE, $current->device_key)->post(route('filament.admin.auth.logout'))->assertRedirect();
        $this->assertModelMissing($current);
        $this->assertModelExists($other);
    }

    public function test_notification_link_survives_login_and_rechecks_access(): void
    {
        $user = $this->staff();
        $paper = $this->paper($user);
        $link = route('push.paper', $paper);
        $this->get($link)->assertRedirect(route('filament.admin.auth.login'))->assertSessionHas('url.intended', $link);
        $this->actingAs($user)->get($link)->assertRedirect(route('filament.admin.resources.projects.view', ['record' => $paper->project_id, 'lembar' => 'P']).'#kertas-kerja');
        $this->actingAs($this->staff('client'))->get($link)->assertForbidden();
    }

    public function test_review_jobs_target_each_eligible_device_and_recheck_access_before_sending(): void
    {
        Queue::fake();
        $author = $this->staff();
        $reviewer = $this->staff();
        $authorDevice = $this->device($author);
        $phone = $this->device($reviewer);
        $this->device($reviewer);
        $paper = $this->paper($author);
        $page = Livewire::actingAs($author)->test(ProjectWorkingPaper::class, ['project' => $paper->project, 'sheet' => 'P']);
        $page->call('submit')->assertHasNoErrors();
        Queue::assertPushed(SendWorkingPaperPush::class, 2);
        $job = Queue::pushed(SendWorkingPaperPush::class)->firstWhere('deviceId', $phone->id);
        $this->assertTrue($job->afterCommit);
        $sender = $this->mock(PushSender::class);
        $sender->shouldReceive('send')->once()->withArgs(fn ($device, $message) => $device->is($phone) && $message['url'] === route('push.paper', $paper, false));
        $job->handle($sender);
        $reviewer->removeRole('super-admin');
        $job->handle($sender);
        $reviewer->assignRole('super-admin');
        Livewire::actingAs($reviewer)->test(ProjectWorkingPaper::class, ['project' => $paper->project, 'sheet' => 'P'])
            ->call('review')->assertHasNoErrors()
            ->set('reviewNote', 'Periksa kuantitas')->call('review', true)->assertHasNoErrors();
        Queue::assertPushed(SendWorkingPaperPush::class, fn ($j) => $j->status === 'reviewed' && $j->deviceId === $authorDevice->id);
        Queue::assertPushed(SendWorkingPaperPush::class, fn ($j) => $j->status === 'returned' && $j->deviceId === $authorDevice->id);
        $job->handle($sender);
    }
}
