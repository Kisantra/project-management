<?php

namespace Tests\Feature\Ui;

use App\Filament\Resources\ClientResource\Pages\ViewClient;
use App\Models\Client;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\Actions\Action;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Infolist;
use Filament\Livewire\Notifications;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\Facades\Route;
use Livewire\Component;
use Livewire\Livewire;
use Livewire\Mechanisms\HandleComponents\CorruptComponentPayloadException;
use Livewire\WithFileUploads;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Access\AccessTestCase;
use Throwable;

class PanelStateTest extends AccessTestCase
{
    public function test_an_upload_to_text_search_is_rejected_before_any_notification_is_consumed(): void
    {
        $notifications = Livewire::test(Notifications::class)->snapshot;
        $search = Livewire::test('global-search-modal')->snapshot;
        $pending = [Notification::make('saved')->title('Profil tersimpan')->toArray()];

        $this->withSession(['filament.notifications' => $pending])
            ->postJson('/livewire/update', ['components' => [
                [
                    'snapshot' => json_encode($notifications),
                    'updates' => [],
                    'calls' => [['path' => '', 'method' => 'pullNotificationsFromSession', 'params' => []]],
                ],
                [
                    'snapshot' => json_encode($search),
                    'updates' => [],
                    'calls' => [['path' => '', 'method' => '_startUpload', 'params' => []]],
                ],
            ]], ['X-Livewire' => 'true'])
            ->assertUnprocessable()
            ->assertSessionHas('filament.notifications', $pending);
    }

    public function test_an_actual_upload_field_still_starts_an_upload(): void
    {
        Livewire::test(new class extends Component
        {
            use WithFileUploads;

            public $document;

            public function render(): string
            {
                return '<div></div>';
            }
        })->call('_startUpload', 'document', [
            ['name' => 'contoh.pdf', 'size' => 1024, 'type' => 'application/pdf'],
        ], false)->assertDispatched('upload:generatedSignedUrl');
    }

    public static function infolistState(): array
    {
        return [
            'action list without an infolist' => ['mountedInfolistActions', ['edit']],
            'action appended without an infolist' => ['mountedInfolistActions.0', 'edit'],
            'infolist name' => ['mountedInfolistActionsInfolist', 'infolist'],
            'component name' => ['mountedInfolistActionsComponent', 'name'],
        ];
    }

    #[DataProvider('infolistState')]
    public function test_only_filament_can_mount_infolist_actions(string $path, mixed $value): void
    {
        $client = $this->staffClient();
        $snapshot = Livewire::test(ViewClient::class, ['record' => $client->id])->snapshot;

        $this->postJson('/livewire/update', ['components' => [[
            'snapshot' => json_encode($snapshot),
            'updates' => [$path => $value],
            'calls' => [],
        ]]], ['X-Livewire' => 'true'])->assertUnprocessable();
    }

    public function test_a_mounted_infolist_form_can_still_be_edited_and_submitted(): void
    {
        $client = $this->staffClient();

        Livewire::test(new class extends ViewClient
        {
            public string $note = '';

            public function details(Infolist $infolist): Infolist
            {
                return $infolist->record($this->getRecord())->schema([
                    TextEntry::make('name')->action(
                        Action::make('edit')
                            ->form([TextInput::make('note')->required()])
                            ->action(function (array $data) {
                                $this->note = $data['note'];
                            })
                    ),
                ]);
            }
        }, ['record' => $client->id])
            ->call('mountInfolistAction', 'edit', 'name', 'details')
            ->set('mountedInfolistActionsData.0.note', 'Sudah diperiksa')
            ->call('callMountedInfolistAction')
            ->assertSet('note', 'Sudah diperiksa');
    }

    public function test_an_incomplete_snapshot_prompts_a_reload_without_reporting_a_server_error(): void
    {
        $snapshot = Livewire::test('global-search-modal')->snapshot;
        unset($snapshot['data']['search']);
        $reported = [];
        app(ExceptionHandler::class)->reportable(function (Throwable $error) use (&$reported) {
            $reported[] = $error;
        });

        $this->postJson('/livewire/update', ['components' => [[
            'snapshot' => json_encode($snapshot),
            'updates' => [],
            'calls' => [],
        ]]], ['X-Livewire' => 'true'])->assertStatus(419);

        $this->assertSame([], $reported);
    }

    public function test_the_snapshot_exception_is_still_reported_outside_livewire_updates(): void
    {
        Route::get('/test-snapshot-error', fn () => throw new CorruptComponentPayloadException);
        $reported = [];
        app(ExceptionHandler::class)->reportable(function (Throwable $error) use (&$reported) {
            $reported[] = $error;
        });

        $this->getJson('/test-snapshot-error')->assertServerError();

        $this->assertInstanceOf(CorruptComponentPayloadException::class, $reported[0]);
    }

    private function staffClient(): Client
    {
        $user = $this->makeUser('super-admin');
        $this->enterFixtureWorkspace($user);
        $this->actingAs($user);

        return Client::withoutEvents(fn () => Client::create(['name' => 'Contoh profil', 'status' => 'Active']));
    }
}
