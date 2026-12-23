<?php

namespace Tests\Feature\Ui;

use App\Models\Client;
use Filament\Livewire\GlobalSearch;
use Filament\Livewire\Notifications;
use Filament\Notifications\Notification;
use Livewire\Component;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Access\AccessTestCase;

class PanelUpdatesTest extends AccessTestCase
{
    public static function invalidUpdates(): array
    {
        return [
            'array instead of search text' => ['global-search-modal', 'search', ['query']],
            'nested search' => ['global-search-modal', 'search.0', 'query'],
            'array in panel search' => [GlobalSearch::class, 'search', ['query']],
            'integer instead of panel notification' => [Notifications::class, 'notifications', [1]],
            'nested notification' => [Notifications::class, 'notifications.0', 1],
            'standalone notification list' => ['notifications', 'notifications', [1]],
        ];
    }

    #[DataProvider('invalidUpdates')]
    public function test_malformed_panel_updates_are_rejected(string $component, string $path, mixed $value): void
    {
        $this->postJson('/livewire/update', ['components' => [[
            'snapshot' => json_encode(Livewire::test($component)->snapshot),
            'updates' => [$path => $value],
            'calls' => [],
        ]]], ['X-Livewire' => 'true'])->assertUnprocessable();
    }

    public function test_a_bad_update_does_not_consume_pending_notifications_earlier_in_the_batch(): void
    {
        $notifications = Livewire::test(Notifications::class)->snapshot;
        $search = Livewire::test('global-search-modal')->snapshot;
        $pending = [Notification::make('saved')->title('Proyek tersimpan')->toArray()];

        $this->withSession(['filament.notifications' => $pending])
            ->postJson('/livewire/update', ['components' => [
                [
                    'snapshot' => json_encode($notifications),
                    'updates' => [],
                    'calls' => [['path' => '', 'method' => 'pullNotificationsFromSession', 'params' => []]],
                ],
                [
                    'snapshot' => json_encode($search),
                    'updates' => ['search' => ['query']],
                    'calls' => [],
                ],
            ]], ['X-Livewire' => 'true'])
            ->assertUnprocessable()
            ->assertSessionHas('filament.notifications', $pending);
    }

    public function test_other_components_can_use_the_same_property_names(): void
    {
        Livewire::test(new class extends Component
        {
            public array $search = [];

            public array $notifications = [];

            public function render(): string
            {
                return '<div></div>';
            }
        })
            ->set('search', ['query'])
            ->assertSet('search', ['query'])
            ->set('notifications', [1])
            ->assertSet('notifications', [1]);
    }

    public function test_staff_can_search_for_a_client_and_clear_the_query(): void
    {
        $user = $this->makeUser('super-admin');
        $this->enterFixtureWorkspace($user);
        $this->actingAs($user);
        Client::withoutEvents(fn () => Client::create(['name' => 'Lentera Contoh', 'status' => 'Active']));

        Livewire::test('global-search-modal')
            ->set('search', 'Lentera')
            ->assertSee('Contoh')
            ->set('search', '')
            ->assertDontSee('Contoh')
            ->set('search', null)
            ->assertDontSee('Contoh');
    }

    public function test_notifications_can_still_be_sent_and_dismissed(): void
    {
        $notification = Notification::make('saved')->success()->title('Proyek tersimpan');

        Livewire::test(Notifications::class)
            ->dispatch('notificationSent', notification: $notification->toArray())
            ->assertSee('Proyek tersimpan')
            ->dispatch('notificationClosed', id: 'saved')
            ->assertDontSee('Proyek tersimpan');
    }
}
