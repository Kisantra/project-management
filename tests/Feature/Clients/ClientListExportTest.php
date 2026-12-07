<?php

namespace Tests\Feature\Clients;

use App\Filament\Resources\ClientResource\Pages\ListClients;
use App\Livewire\Clients\ClientListClickup;
use App\Models\Client;
use App\Models\Pic;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Gate;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ClientListExportTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        config(['broadcasting.default' => 'null']);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create());
    }

    public static function formats(): array
    {
        return [['simple'], ['detailed']];
    }

    #[DataProvider('formats')]
    public function test_download_tracks_the_live_list_and_keeps_empty_results_empty(string $format): void
    {
        Gate::define('clients.*', fn () => true);
        $prefix = uniqid('Export ');
        $pic = Pic::forceCreate(['name' => 'PIC Test', 'nik' => uniqid(), 'password' => bcrypt('test')]);
        foreach ([
            'Match' => [],
            'Inactive' => ['status' => 'Inactive'],
            'Missing status' => ['status' => null],
            'Other type' => ['client_type' => 'Pribadi'],
            'Other PKP' => ['pkp_status' => 'Non-PKP'],
            'Other contract' => ['pph_contract' => false],
            'Assigned' => ['pic_id' => $pic->id],
        ] as $suffix => $attributes) {
            Client::forceCreate($attributes + [
                'name' => "$prefix $suffix", 'status' => 'Active', 'client_type' => 'Badan',
                'pkp_status' => 'PKP', 'pph_contract' => true,
            ]);
        }

        $list = Livewire::test(ClientListClickup::class);
        $activeNames = Client::where('status', 'Active')->orderBy('name')->orderBy('id')->pluck('name')->all();
        $this->assertExportMatches($list, $format, $activeNames);

        $list->set('search', $prefix)->set('typeFilter', ['Badan'])->set('pkpFilter', ['PKP'])
            ->set('contractFilter', ['pph_contract'])->set('noPic', true);
        $this->assertExportMatches($list, $format, ["$prefix Match"]);

        $list->set('statusFilter', []);
        $this->assertExportMatches($list, $format, ["$prefix Inactive", "$prefix Match", "$prefix Missing status"]);

        $list->set('search', "$prefix no match");
        $this->assertExportMatches($list, $format, []);
    }

    public function test_header_targets_the_list_and_export_requires_client_access(): void
    {
        Livewire::test(ClientListClickup::class)
            ->dispatch('export-client-list', format: 'simple')
            ->assertForbidden();

        Gate::define('clients.*', fn () => true);
        $page = Livewire::test(ListClients::class)->instance();
        foreach (['simple', 'detailed'] as $format) {
            $action = $page->getAction('export_' . $format);
            $this->assertSame('clients.client-list-clickup', $action->getDispatchToComponent());
            $this->assertSame('export-client-list', $action->getEvent());
            $this->assertSame(['format' => $format], $action->getEventData());
        }
    }

    private function assertExportMatches(Testable $list, string $format, array $expectedNames): void
    {
        $this->assertSame(count($expectedNames), $list->get('totalCount'));
        $list->dispatch('export-client-list', format: $format)->assertFileDownloaded();
        $path = tempnam(sys_get_temp_dir(), 'client-export-');
        try {
            file_put_contents($path, base64_decode($list->effects['download']['content'], true));
            $workbook = IOFactory::load($path);
            $this->assertSame($format === 'simple' ? 1 : 4, $workbook->getSheetCount());
            foreach ($workbook->getWorksheetIterator() as $sheet) {
                $firstRow = $format === 'simple' ? 5 : 2;
                $names = [];
                for ($i = $firstRow; $i <= $sheet->getHighestDataRow('B'); $i++) {
                    $this->assertSame($i - $firstRow + 1, $sheet->getCell("A$i")->getValue());
                    $names[] = $sheet->getCell("B$i")->getValue();
                }
                $this->assertSame($expectedNames, $names);
            }
            $workbook->disconnectWorksheets();
        } finally {
            unlink($path);
        }
    }
}
