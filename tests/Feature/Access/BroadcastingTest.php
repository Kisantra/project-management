<?php

namespace Tests\Feature\Access;

use App\Livewire\Client\Panel\ChatPanel;
use App\Models\Client;
use App\Providers\BroadcastServiceProvider;
use App\Services\ChatService;
use Illuminate\Broadcasting\Broadcasters\NullBroadcaster;
use Illuminate\Broadcasting\Broadcasters\PusherBroadcaster;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Log;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;

class BroadcastingTest extends AccessTestCase
{
    public static function incompleteConnections(): array
    {
        return [
            'missing Reverb key' => ['reverb', 'key', null],
            'empty Reverb secret' => ['reverb', 'secret', ''],
            'missing Reverb app ID' => ['reverb', 'app_id', null],
            'missing Pusher key' => ['pusher', 'key', null],
            'missing Pusher secret' => ['pusher', 'secret', null],
            'blank Pusher app ID' => ['pusher', 'app_id', '  '],
        ];
    }

    #[DataProvider('incompleteConnections')]
    public function test_incomplete_credentials_allow_boot_but_cannot_authorize_private_channels(
        string $driver, string $field, ?string $value
    ): void {
        $this->bootBroadcasting($driver, [$field => $value]);

        $this->assertNull(config('filament.broadcasting.echo'));
        $user = $this->makeUser();
        $this->actingAs($user)->postJson('/broadcasting/auth', [
            'channel_name' => 'private-App.Models.User.'.$user->id,
            'socket_id' => '1.2',
        ])->assertForbidden();
    }

    public function test_a_message_is_saved_and_only_the_missing_setting_is_logged_when_reverb_is_unavailable(): void
    {
        $this->bootBroadcasting('reverb', ['key' => null]);
        $sender = $this->makeUser('super-admin');
        $this->actingAs($sender);
        $client = Client::forceCreate(['name' => 'Contoh', 'NPWP' => '900000000000001', 'status' => 'Active']);
        $chat = app(ChatService::class);
        $thread = $chat->createThread($sender, $client);

        Log::spy();
        Livewire::test(ChatPanel::class, ['showAllClients' => true])
            ->assertSee('Perbarui pesan')
            ->call('selectThread', $thread->id)
            ->set('messageBody', 'Pesan untuk klien')
            ->call('sendMessage')
            ->assertHasNoErrors()
            ->assertSee('Pesan untuk klien');

        $this->assertSame('Pesan untuk klien', $thread->messages()->sole()->body);
        Log::shouldHaveReceived('warning')->once()->with(
            'Broadcast skipped due to incomplete configuration.',
            ['connection' => 'reverb', 'missing' => ['key']],
        );
    }

    public function test_a_missing_browser_key_only_disables_echo(): void
    {
        $this->bootBroadcasting('reverb', browserKey: null);

        $this->assertNull(config('filament.broadcasting.echo'));
        $this->assertInstanceOf(PusherBroadcaster::class, Broadcast::connection());
    }

    public function test_configured_pusher_uses_its_own_credentials(): void
    {
        $this->bootBroadcasting('pusher');

        $this->assertInstanceOf(PusherBroadcaster::class, Broadcast::connection());
    }

    public function test_configured_reverb_keeps_both_channels_and_checks_the_recipient(): void
    {
        $this->bootBroadcasting('reverb');

        $this->assertInstanceOf(PusherBroadcaster::class, Broadcast::connection());
        $this->assertSame('local-key', config('filament.broadcasting.echo.key'));
        $this->assertArrayHasKey('chat.thread.{threadId}', Broadcast::getChannels());
        $user = $this->makeUser();
        $request = ['channel_name' => 'private-App.Models.User.'.$user->id, 'socket_id' => '1.2'];
        $this->actingAs($user)->postJson('/broadcasting/auth', $request)->assertOk()->assertJsonStructure(['auth']);
        $this->actingAs($this->makeUser())->postJson('/broadcasting/auth', $request)->assertForbidden();
    }

    public function test_an_intentionally_disabled_broadcaster_stays_disabled(): void
    {
        $this->bootBroadcasting('null');

        $this->assertSame(NullBroadcaster::class, Broadcast::connection()::class);
    }

    private function bootBroadcasting(string $driver, array $overrides = [], ?string $browserKey = 'local-key'): void
    {
        config([
            'broadcasting.default' => $driver,
            'broadcasting.connections.'.$driver => array_replace([
                'driver' => $driver,
                'key' => 'local-key',
                'secret' => 'local-secret',
                'app_id' => '123',
                'options' => ['host' => 'localhost'],
            ], $overrides),
            'filament.broadcasting.echo.key' => $browserKey,
            'queue.default' => 'sync',
        ]);

        // The first channel registration resolves the default connection during boot.
        Broadcast::swap(new BroadcastManager($this->app));
        (new BroadcastServiceProvider($this->app))->boot();
    }
}
