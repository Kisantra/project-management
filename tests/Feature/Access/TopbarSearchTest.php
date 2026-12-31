<?php

namespace Tests\Feature\Access;

use App\Models\Client;
use Filament\Facades\Filament;
use Filament\Livewire\GlobalSearch;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;

class TopbarSearchTest extends AccessTestCase
{
    public function test_dashboard_mounts_search_even_with_a_rootless_published_view(): void
    {
        $this->signInWithStaleSearchView();

        $this->get(route('filament.admin.pages.dashboard'))
            ->assertOk()
            ->assertSeeLivewire(GlobalSearch::class)
            ->assertSeeLivewire('global-search-modal')
            ->assertSee('fi-global-search-field');
    }

    public function test_topbar_still_finds_clients_and_respects_hidden_workspace_menus(): void
    {
        $this->signInWithStaleSearchView();
        $name = 'Perusahaan Uji Pencarian';
        Client::withoutEvents(fn () => Client::create(['name' => $name, 'status' => 'Active']));

        Livewire::test(GlobalSearch::class)
            ->set('search', $name)
            ->assertSee($name)
            ->set('search', '')
            ->assertDontSee($name);

        auth()->user()->activeWorkspace()->update(['hidden_menus' => ['clients']]);

        Livewire::test(GlobalSearch::class)
            ->set('search', $name)
            ->assertDontSee($name);
    }

    public function test_the_client_portal_keeps_its_own_search_template(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('klien'));
        $this->actingAs($this->makeUser('client'));
        $this->publishSearchView('<div>Pencarian portal klien</div>');

        Livewire::test(GlobalSearch::class)->assertSee('Pencarian portal klien');
    }

    private function signInWithStaleSearchView(): void
    {
        $admin = $this->makeUser('super-admin');
        $this->enterFixtureWorkspace($admin);
        $this->actingAs($admin);
        $this->publishSearchView('{{-- Old search field removed --}}');
    }

    private function publishSearchView(string $template): void
    {
        $published = Storage::fake('published-panels');
        $published->put('components/global-search/index.blade.php', $template);
        View::prependNamespace('filament-panels', $published->path(''));
    }
}
