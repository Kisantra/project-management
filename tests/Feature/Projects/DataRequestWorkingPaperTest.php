<?php

namespace Tests\Feature\Projects;

use App\Livewire\Client\Panel\DocumentTab;
use App\Livewire\Projects\Components\ProjectWorkingPaper;
use App\Models\Client;
use App\Models\ClientDocument;
use App\Models\ClientDocumentRequirement;
use App\Models\ClientRequirementGroup;
use App\Models\DataRequestPackage;
use App\Models\Project;
use App\Models\SubmittedDocument;
use App\Models\User;
use App\Models\UserClient;
use App\Models\WorkingPaper;
use App\Services\Projects\DataRequestPaper;
use App\Support\ClientPortal\PendingDocuments;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DataRequestWorkingPaperTest extends TestCase
{
    use DatabaseTransactions;

    private Testable $sheet;

    private WorkingPaper $paper;

    private Project $project;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        config(['broadcasting.default' => 'null']);
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate('super-admin', 'web'));
        $this->enterFixtureWorkspace($user);
        $this->actingAs($user);
        $this->client = Client::withoutEvents(fn () => Client::create(['name' => 'Klien uji D', 'status' => 'Active']));
        $this->project = Project::withoutEvents(fn () => Project::create(['department_id' => $this->workspaceFixture()->department_id, 'client_id' => $this->client->id,
            'status' => 'analysis', 'type' => 'single', 'name' => 'Proyek permintaan', 'due_date' => now()->addMonth()]));
        $this->sheet = $this->openSheet()->assertSee('Buat lembar D-1')->call('createPaper')->assertSet('editor', 'd_schedule')
            ->set('form.name', 'Permintaan uji')->set('form.tax_year', 2023)->set('form.requested_at', '2026-12-01')
            ->set('form.due_date', '2026-12-10')->set('form.kpp_due_date', '2026-12-17')->call('saveRequest')->assertHasNoErrors();
        $this->paper = $this->project->workingPapers()->where('type', 'data_request')->sole();
    }

    private function openSheet(): Testable
    {
        return Livewire::test(ProjectWorkingPaper::class, ['project' => $this->project, 'sheet' => 'D']);
    }

    public function test_package_loading_retry_safe_undo_and_scoped_documents(): void
    {
        $this->sheet->call('submit')->assertHasErrors('paper');
        $package = DataRequestPackage::where('code', 'sp2dk-peredaran')->sole();
        $load = fn () => $this->sheet->call('editRequest', 'package')->set('form.package_id', $package->id)->call('saveRequest')->assertHasNoErrors();
        $load()->assertSee('9 permintaan ditambahkan');
        $version = $this->paper->fresh()->lock_version;
        $load()->assertSee('Semua item paket sudah ada');
        $this->assertEquals($version, $this->paper->fresh()->lock_version);
        $group = $this->paper->requestGroup()->sole();
        $bank = $group->requirements()->where('name', 'Rekening koran seluruh bank')->sole();
        $doc = ClientDocument::withoutEvents(fn () => ClientDocument::create(['client_id' => $this->client->id, 'file_path' => 'bank.pdf', 'status' => 'valid']));
        $this->sheet->call('editRequest', 'item', $bank->id)->set('form.receipt_status', 'partial')->call('saveRequest')->assertHasErrors('form.received_at')
            ->set('form.received_at', '2026-12-04')->set('form.document_ids', [$doc->id])->call('saveRequest')->assertHasNoErrors()->assertSee('bank.pdf');
        $this->assertEquals($bank->id, $doc->fresh()->requirement_id);
        $this->assertFalse($bank->fresh()->isFulfilled());
        $pendingWithFile = $group->requirements()->where('receipt_status', 'pending')->firstOrFail();
        ClientDocument::withoutEvents(fn () => ClientDocument::create(['client_id' => $this->client->id, 'file_path' => 'upload.pdf',
            'requirement_id' => $pendingWithFile->id, 'status' => 'pending_review']));
        $this->sheet->call('editRequest', 'item')->set('form.name', 'Dokumen tambahan')->set('form.is_required', false)->call('saveRequest')->assertHasNoErrors()
            ->call('editRequest', 'undo')->set('form.package_id', $package->id)->call('saveRequest')->assertSee('7 permintaan dibatalkan');
        $this->assertSame(3, $group->requirements()->count());
        $this->assertEquals(2, DataRequestPaper::contents($this->paper)['required_open']);
        $this->sheet->call('editRequest', 'schedule')->set('form.due_date', '2026-11-01')->call('saveRequest')->assertHasErrors('form.due_date')
            ->set('form.due_date', '2026-12-12')->call('saveRequest')->assertHasNoErrors();
        $this->assertSame('2026-12-12', $bank->fresh()->due_date->toDateString());
        $other = Client::withoutEvents(fn () => Client::create(['name' => 'Lain']));
        $file = ClientDocument::withoutEvents(fn () => ClientDocument::create(['client_id' => $other->id, 'file_path' => 'lain.pdf', 'status' => 'valid']));
        $this->sheet->call('editRequest', 'item', $bank->id)->set('form.document_ids', [$file->id])->call('saveRequest')->assertHasErrors('form.document_ids');
        $this->assertNull($file->fresh()->requirement_id);
    }

    public function test_stale_edits_and_cross_project_item_ids_are_rejected(): void
    {
        $this->sheet->call('editRequest', 'item')->set('form.name', 'Catatan awal')->call('saveRequest')->assertHasNoErrors();
        $id = $this->paper->requestGroup->requirements()->sole()->id;
        $stale = $this->openSheet()->call('editRequest', 'item', $id);
        $this->sheet->call('editRequest', 'item', $id)->set('form.name', 'Catatan terbaru')->call('saveRequest')->assertHasNoErrors();
        $stale->set('form.name', 'Catatan usang')->call('saveRequest')->assertHasErrors('paper');
        $this->assertSame('Catatan terbaru', $this->paper->requestGroup->requirements()->sole()->name);
        $other = $this->project->replicate();
        Project::withoutEvents(fn () => $other->save());
        $this->expectException(ModelNotFoundException::class);
        Livewire::test(ProjectWorkingPaper::class, ['project' => $other, 'sheet' => 'D'])->call('createPaper')
            ->call('dismiss')->call('editRequest', 'item', $id);
    }

    public function test_existing_sources_follow_the_originals_without_copying_or_reassigning_documents(): void
    {
        $owner = ['client_id' => $this->client->id, 'created_by' => auth()->id()];
        $group = ClientRequirementGroup::create($owner + ['name' => 'Penutupan tahun']);
        $request = $group->requirements()->create($owner + ['name' => 'SPT asli', 'is_required' => true]);
        $single = ClientDocumentRequirement::create($owner + ['name' => 'Permintaan satuan', 'is_required' => false]);
        $step = $this->project->steps()->create(['name' => 'Persiapan', 'order' => 1]);
        $check = $step->requiredDocuments()->create(['name' => 'Lembar billing', 'is_required' => true]);
        $check->forceFill(['status' => 'pending_review'])->save();
        SubmittedDocument::withoutEvents(fn () => $check->submittedDocuments()->create(['user_id' => auth()->id(), 'file_path' => 'uploads/billing.pdf']));
        $select = fn () => $this->sheet->call('editRequest', 'links')
            ->set('form.group_ids', [$group->id])->set('form.request_ids', [$request->id, $single->id])
            ->set('form.checklist_ids', [$check->id])->call('saveRequest')->assertHasNoErrors();
        $select()->assertSee('SPT asli')->assertSee('Permintaan satuan')->assertSee('Lembar billing')->assertSee('billing.pdf');
        $initialVersion = $this->paper->fresh()->lock_version;
        $select();
        $this->assertSame($initialVersion, $this->paper->fresh()->lock_version);
        $this->assertEquals($group->id, $request->fresh()->group_id);
        $this->assertNull($single->fresh()->group_id);
        $this->assertCount(3, DataRequestPaper::contents($this->paper)['rows']);
        $this->assertSame(0, $this->paper->requestGroup->requirements()->count());

        $group->requirements()->create($owner + ['name' => 'Tambahan dari klien']);
        ClientDocument::withoutEvents(fn () => ClientDocument::create(['client_id' => $this->client->id, 'requirement_id' => $request->id, 'file_path' => 'file/asli.pdf', 'status' => 'valid']));
        $check->forceFill(['status' => 'approved'])->save();
        $this->sheet->call('submit')->assertHasNoErrors()->assertSee('Tambahan dari klien');
        $snapshot = $this->paper->revisions()->sole()->snapshot;
        $this->assertSame(2, $snapshot['complete']);
        $this->assertCount(4, $snapshot['rows']);
        $request->update(['name' => 'Revisi di sumber']);
        $this->sheet->call('reloadPaper')->assertSee('SPT asli')->assertDontSee('Revisi di sumber');
        $this->sheet->call('review')->call('review')->call('revise')->assertSee('Revisi di sumber')
            ->call('editRequest', 'links')->set('form.group_ids', [])->set('form.request_ids', [])->set('form.checklist_ids', [])
            ->call('saveRequest')->assertHasNoErrors()->assertDontSee('Revisi di sumber');
        $this->assertCount(0, DataRequestPaper::contents($this->paper)['rows']);
        $this->assertTrue($check->fresh()->submittedDocuments()->exists());
        $this->assertTrue($request->fresh()->documents()->exists());
    }

    public function test_source_linking_rejects_foreign_clients_and_other_projects(): void
    {
        $foreign = Client::withoutEvents(fn () => Client::create(['name' => 'Klien lain']));
        $group = ClientRequirementGroup::create(['client_id' => $foreign->id, 'created_by' => auth()->id(), 'name' => 'Grup rahasia']);
        $req = $group->requirements()->create(['client_id' => $foreign->id, 'created_by' => auth()->id(), 'name' => 'Permintaan rahasia']);
        $other = $this->project->replicate();
        Project::withoutEvents(fn () => $other->save());
        $step = $other->steps()->create(['name' => 'Tahap lain', 'order' => 1]);
        $check = $step->requiredDocuments()->create(['name' => 'Checklist lain']);
        // Keep the eligible fields present in the modal to exercise server validation.
        $validGroup = ClientRequirementGroup::create(['client_id' => $this->client->id, 'created_by' => auth()->id(), 'name' => 'Grup sah']);
        $validGroup->requirements()->create(['client_id' => $this->client->id, 'created_by' => auth()->id(), 'name' => 'Item sah']);
        $this->project->steps()->create(['name' => 'Persiapan', 'order' => 1])->requiredDocuments()->create(['name' => 'Dokumen sah']);
        foreach (['group_ids' => $group->id, 'request_ids' => $req->id, 'checklist_ids' => $check->id] as $field => $id) {
            $this->sheet->call('editRequest', 'links')->set('form.'.$field, [$id])->call('saveRequest')->assertHasErrors('form.'.$field);
        }
        $this->assertCount(0, DataRequestPaper::contents($this->paper)['rows']);
    }

    public function test_preview_uses_only_files_attached_to_visible_requests_and_checklist_items(): void
    {
        $disk = Storage::fake('public');
        $owner = ['client_id' => $this->client->id, 'created_by' => auth()->id()];
        $group = ClientRequirementGroup::create($owner + ['name' => 'Grup klien']);
        $row = $group->requirements()->create($owner + ['name' => 'Mutasi bank']);
        $doc = ClientDocument::withoutEvents(fn () => $row->documents()->create(['client_id' => $this->client->id,
            'file_path' => 'documents/123.pdf', 'original_filename' => 'Mutasi Desember.pdf', 'status' => 'valid']));
        $step = $this->project->steps()->create(['name' => 'Pemeriksaan', 'order' => 1]);
        $check = $step->requiredDocuments()->create(['name' => 'Bukti pembayaran']);
        $bill = SubmittedDocument::withoutEvents(fn () => $check->submittedDocuments()->create(['user_id' => auth()->id(), 'file_path' => 'submitted/billing.txt']));
        $disk->put($doc->file_path, "%PDF-1.4\n%%EOF");
        $disk->put($bill->file_path, 'Pembayaran diterima');
        $clientUrl = route('projects.requests.file', [$this->project, 'client', $doc]);
        $checkUrl = route('projects.requests.file', [$this->project, 'checklist', $bill]);
        $this->get($clientUrl)->assertNotFound();
        $this->get($checkUrl)->assertNotFound();

        $this->paper->linkedRequestGroups()->attach($group->id);
        $this->paper->linkedProjectDocuments()->attach($check->id);
        $this->openSheet()->assertSee('Pratinjau Mutasi bank (1 berkas)')->assertSee('Pratinjau Bukti pembayaran (1 berkas)');
        $this->head($clientUrl)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get($clientUrl.'?download=1')->assertDownload('Mutasi Desember.pdf');
        $this->get($checkUrl)->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
        $disk->put($doc->file_path, '<html><body>HTML</body></html>');
        $this->get($clientUrl)->assertStatus(415);
        $this->get($clientUrl.'?download=1')->assertDownload('Mutasi Desember.pdf');

        $this->paper->linkedRequestGroups()->detach();
        $this->get($clientUrl)->assertNotFound();
        $this->paper->linkedRequirements()->attach($row->id);
        $this->get($clientUrl.'?download=1')->assertOk();
        $disk->delete($doc->file_path);
        $this->get($clientUrl)->assertNotFound();
        $this->actingAs(User::factory()->create())->get($checkUrl)->assertForbidden();
    }

    public function test_submitted_request_previews_use_the_frozen_file_and_support_name_only_history(): void
    {
        $disk = Storage::fake('public');
        Storage::fake('local');
        $this->sheet->call('editRequest', 'item')->set('form.name', 'Rekening bank')->call('saveRequest');
        $row = $this->paper->requestGroup->requirements()->sole();
        $file = ClientDocument::withoutEvents(fn () => $row->documents()->create(['client_id' => $this->client->id,
            'file_path' => 'bank.txt', 'status' => 'valid']));
        $url = route('projects.requests.file', [$this->project, 'client', $file]);
        $disk->put('bank.txt', 'Versi asli');
        $this->get($url)->assertOk();
        $this->sheet->call('submit')->assertHasNoErrors();
        $revision = $this->paper->revisions()->sole();
        $disk->put('bank.txt', 'Versi pengganti');
        $this->assertSame('Versi asli', $this->get($url)->assertOk()->baseResponse->getFile()->getContent());
        $this->sheet->call('review')->call('review')->call('revise');
        $this->assertSame('Versi pengganti', $this->get($url)->assertOk()->baseResponse->getFile()->getContent());
        $this->assertSame('Versi asli', $this->get($url.'/'.$revision->id)->assertOk()->baseResponse->getFile()->getContent());

        $snapshot = $revision->snapshot;
        unset($snapshot['rows'][0]['files'][0]['id'], $snapshot['rows'][0]['files'][0]['archive']);
        $revision->update(['snapshot' => $snapshot]);
        $this->sheet->call('showRevision', $revision->id)->assertSee('Pratinjau belum tersedia pada revisi ini.')
            ->assertDontSee('Pratinjau Rekening bank (1 berkas)');
        $this->get($url.'/'.$revision->id)->assertNotFound();
    }

    public function test_letters_reviews_and_earlier_submission_preserve_receipts(): void
    {
        $this->sheet->call('editRequest', 'item')->set('form.name', 'SPT Tahunan')->set('form.receipt_status', 'fulfilled')
            ->set('form.received_at', '2026-12-02')->call('saveRequest')->assertHasNoErrors()
            ->call('editRequest', 'letter')->set('form.kind', 'request')->set('form.letter_number', 'S-021')->set('form.external_url', 'javascript:alert(1)')
            ->call('saveRequest')->assertHasErrors('form.external_url')->set('form.external_url', 'https://example.invalid/surat/21')
            ->call('saveRequest')->assertHasNoErrors()->assertSee('S-021')->call('submit')->assertHasNoErrors();
        $revision = $this->paper->revisions()->sole();
        $this->assertSame(100, $revision->snapshot['percent']);
        $this->assertSame('S-021', $revision->snapshot['letters'][0]['letter_number']);
        $row = $this->paper->requestGroup->requirements()->sole();
        $row->update(['receipt_status' => 'partial']);
        $this->sheet->call('review')->call('review')->call('revise')->assertSee('0% lengkap')
            ->call('showRevision', $revision->id)->assertSee('100% lengkap')->assertDontSee('Tambah dokumen')
            ->call('editRequest', 'item', $row->id)->assertForbidden();
    }

    public function test_portal_receipt_coverage_survives_validation_of_one_file(): void
    {
        $this->sheet->call('editRequest', 'item')->set('form.name', 'Rekening seluruh bank')->set('form.description', 'Mandiri masih ditunggu')
            ->set('form.admin_notes', 'Keterangan khusus staf')->set('form.receipt_status', 'partial')->set('form.received_at', '2026-12-03')
            ->call('saveRequest')->assertHasNoErrors();
        $row = $this->paper->requestGroup->requirements()->sole();
        $doc = ClientDocument::withoutEvents(fn () => ClientDocument::create(['client_id' => $this->client->id, 'requirement_id' => $row->id,
            'file_path' => 'bca.pdf', 'status' => 'pending_review']));
        $doc->update(['status' => 'valid']);
        $this->assertSame('fulfilled', $row->fresh()->status);
        $this->assertSame('partial', $row->fresh()->collectionStatus());
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate('client', 'web'));
        UserClient::forceCreate(['client_id' => $this->client->id, 'user_id' => $user->id]);
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('klien'));
        $baseline = PendingDocuments::count($this->client);
        Livewire::test(DocumentTab::class)->assertSee('Rekening seluruh bank')->assertSee('Mandiri masih ditunggu')
            ->assertSee('Sebagian diterima')->assertDontSee('Keterangan khusus staf');
        $row->update(['receipt_status' => 'fulfilled']);
        $this->assertSame($baseline - 1, PendingDocuments::count($this->client));
        $this->openSheet()->assertForbidden();
    }
}
