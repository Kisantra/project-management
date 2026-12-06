<?php

namespace Tests\Feature\Projects;

use App\Filament\Resources\SopLegalDocumentResource\Pages\ListSopLegalDocuments;
use App\Models\Client;
use App\Models\ClientDocument;
use App\Models\SopLegalDocument;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SopLegalDocumentCatalogTest extends TestCase
{
    use DatabaseTransactions;

    public function test_catalog_counts_received_files_and_status_changes_update_the_client_checklist(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate('super-admin', 'web'));
        $this->actingAs($user);
        $client = Client::withoutEvents(fn () => Client::create(['name' => 'Klien uji katalog', 'client_type' => 'Badan']));
        $document = SopLegalDocument::create(['name' => 'Dokumen uji katalog', 'client_type' => 'Both', 'description' => uniqid('arsip')]);

        foreach ([null, '', 'legal/diterima.pdf'] as $path) {
            ClientDocument::withoutEvents(fn () => ClientDocument::create([
                'client_id' => $client->id, 'user_id' => $user->id, 'sop_legal_document_id' => $document->id,
                'original_filename' => 'dokumen.pdf', 'file_path' => $path,
            ]));
        }

        $catalog = Livewire::test(ListSopLegalDocuments::class)->searchTable($document->description)
            ->set('activeTab', 'aktif')->assertCanSeeTableRecords([$document])
            ->assertTableColumnStateSet('client_documents_count', 1, (string) $document->id);
        $this->assertTrue($client->getApplicableSopDocuments()->contains($document));
        $catalog->call('updateTableColumnState', 'is_active', (string) $document->id, false)
            ->assertCanNotSeeTableRecords([$document])->set('activeTab', 'nonaktif')->assertCanSeeTableRecords([$document]);
        $this->assertFalse($client->getApplicableSopDocuments()->contains($document));
        $catalog->call('updateTableColumnState', 'is_active', (string) $document->id, true)
            ->assertCanNotSeeTableRecords([$document]);
        $this->assertTrue($client->getApplicableSopDocuments()->contains($document));
    }
}
