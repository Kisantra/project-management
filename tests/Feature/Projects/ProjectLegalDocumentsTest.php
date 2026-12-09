<?php

namespace Tests\Feature\Projects;

use App\Livewire\Projects\Components\ProjectClientLegal;
use App\Models\Client;
use App\Models\ClientDocument;
use App\Models\ClientDocumentRequirement;
use App\Models\Project;
use App\Models\SopLegalDocument;
use App\Models\User;
use App\Services\Projects\ClientDocumentFollowUp;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use App\Models\Department;
use Tests\TestCase;

class ProjectLegalDocumentsTest extends TestCase
{
    use DatabaseTransactions;

    private Project $project;
    private Client $client;
    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $department = Department::create(['name' => 'Dokumen uji']);
        $this->actingAs($this->staff = User::factory()->create(['department_id' => $department->id]));
        $this->enterFixtureWorkspace($this->staff, $department);
        $this->staff->givePermissionTo(Permission::create(['name' => 'Berkas proyek uji', 'guard_name' => 'web', 'http_path' => 'projects*']));
        $this->client = Client::withoutEvents(fn () => Client::create(['name' => 'Klien pengujian legal', 'client_type' => 'Badan', 'status' => 'Active']));
        $this->project = Project::withoutEvents(fn () => Project::create(['client_id' => $this->client->id, 'name' => 'Proyek uji berkas', 'department_id' => $department->id,
            'status' => 'analysis', 'type' => 'single', 'due_date' => today()]));
    }

    private function requestRow(array $attributes = []): ClientDocumentRequirement
    {
        return ClientDocumentRequirement::create($attributes + ['client_id' => $this->client->id, 'created_by' => $this->staff->id,
            'name' => 'Surat permintaan uji', 'status' => 'pending', 'is_required' => true]);
    }

    private function file(array $attributes): ClientDocument
    {
        return ClientDocument::withoutEvents(fn () => ClientDocument::create($attributes + ['client_id' => $this->client->id,
            'user_id' => $this->staff->id, 'file_path' => 'legal/test.pdf', 'original_filename' => 'uji.pdf', 'status' => 'valid',
        ]));
    }

    public function test_open_requests_use_receipts_files_group_deadlines_and_scoped_sops(): void
    {
        $group = $this->client->requirementGroups()->create(['name' => 'Grup uji', 'created_by' => $this->staff->id, 'due_date' => today()->subDay()]);
        $open = $this->requestRow(['group_id' => $group->id, 'is_required' => false]);
        $partial = $this->requestRow(['receipt_status' => 'partial']);
        $this->file(['requirement_id' => $partial->id]);
        $rejected = $this->requestRow();
        $this->file(['requirement_id' => $rejected->id, 'status' => 'rejected']);
        $review = $this->requestRow();
        $this->file(['requirement_id' => $review->id, 'status' => 'pending_review']);
        $closed = collect([['status' => 'waived', 'receipt_status' => 'partial'], ['receipt_status' => 'unavailable'], ['status' => 'fulfilled']])
            ->map(fn ($data) => $this->requestRow($data));
        $cancelled = $this->client->requirementGroups()->create(['name' => 'Batal', 'created_by' => $this->staff->id, 'status' => 'cancelled']);
        $closed->push($this->requestRow(['group_id' => $cancelled->id]), $review);
        $sop = SopLegalDocument::create(['name' => 'Akta uji', 'client_type' => 'Badan']);
        $wrongType = SopLegalDocument::create(['name' => 'Pribadi uji', 'client_type' => 'Pribadi']);
        $other = Client::withoutEvents(fn () => Client::create(['name' => 'Klien lain']));
        $this->file(['client_id' => $other->id, 'sop_legal_document_id' => $sop->id]);
        $foreign = $this->requestRow(['client_id' => $other->id]);
        $rows = ClientDocumentFollowUp::forClient($this->client);
        $this->assertSame('missing', $rows['req:'.$open->id]['status']);
        $this->assertFalse($rows['req:'.$open->id]['required']);
        $this->assertTrue($rows['req:'.$open->id]['due']->isYesterday());
        $this->assertSame('partial', $rows['req:'.$partial->id]['status']);
        $this->assertSame('rejected', $rows['req:'.$rejected->id]['status']);
        foreach ($closed as $item) {
            $this->assertFalse($rows->has('req:'.$item->id));
        }
        $this->assertFalse($rows->has('req:'.$foreign->id));
        $this->assertFalse($rows->has('sop:'.$wrongType->id));
        $this->assertTrue($rows->has('sop:'.$sop->id));
        $this->file(['sop_legal_document_id' => $sop->id, 'status' => 'expired']);
        $this->assertSame('expired', ClientDocumentFollowUp::forClient($this->client)['sop:'.$sop->id]['status']);
        $this->file(['sop_legal_document_id' => $sop->id]);
        $this->assertFalse(ClientDocumentFollowUp::forClient($this->client)->has('sop:'.$sop->id));
    }

    public function test_received_upload_is_linked_to_the_request_and_can_be_previewed_and_downloaded(): void
    {
        $request = $this->requestRow();
        $upload = UploadedFile::fake()->createWithContent('Akta terbaru.pdf', "%PDF-1.4\n%%EOF");
        $page = Livewire::test(ProjectClientLegal::class, ['project' => $this->project])->assertSee('Belum diterima')
            ->callAction('upload', ['documents' => [$upload]], ['target' => 'req:'.$request->id])->assertHasNoActionErrors()
            ->assertDontSee($request->name);
        $file = $request->documents()->sole();
        $this->assertSame('pending_review', $file->status);
        $this->assertSame('Akta terbaru.pdf', $file->original_filename);
        Storage::disk('public')->assertExists($file->file_path);
        $url = route('projects.legal.file', [$this->project, $file->id]);
        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
        $this->actingAs($this->staff);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $other = Client::withoutEvents(fn () => Client::create(['name' => 'Klien terpisah']));
        $foreign = $this->file(['client_id' => $other->id, 'file_path' => $file->file_path]);
        $this->get(route('projects.legal.file', [$this->project, $foreign->id]))->assertNotFound();
        $page->set('section', 'files')->assertSee($file->original_filename)->assertSee($request->name)
            ->mountAction('preview', ['document' => $file->id])->assertSee('Pratinjau Akta terbaru.pdf')
            ->call('unmountAction')->call('downloadDocument', $file->id)->assertFileDownloaded('Akta terbaru.pdf')
            ->call('selectAllDocuments')->callAction('downloadZip')->assertFileDownloaded()
            ->callAction('delete', arguments: ['document' => $file->id])->set('section', 'requests')->assertSee($request->name);
    }

    public function test_an_upload_cannot_be_linked_to_a_withdrawn_request(): void
    {
        $request = $this->requestRow(['status' => 'waived']);
        Livewire::test(ProjectClientLegal::class, ['project' => $this->project])->callAction('upload',
            ['documents' => [UploadedFile::fake()->createWithContent('Nota.pdf', '%PDF-1.4')]], ['target' => 'req:'.$request->id])
            ->assertHasActionErrors(['documents']);
        $this->assertSame(0, $request->documents()->count());
    }

    public function test_updating_or_removing_a_file_does_not_reopen_a_waiver(): void
    {
        $request = $this->requestRow(['status' => 'waived']);
        $file = $this->file(['requirement_id' => $request->id, 'status' => 'pending_review']);
        $file->update(['status' => 'valid']);
        $this->assertTrue($request->fresh()->isWaived());
        $file->delete();
        $this->assertTrue($request->fresh()->isWaived());
    }

    public function test_expiry_of_a_previously_approved_file_requires_renewal_and_sop_upload_resolves_only_its_item(): void
    {
        $request = $this->requestRow(['status' => 'fulfilled']);
        $this->file(['requirement_id' => $request->id, 'expired_at' => today()->subDay()]);
        $sop = SopLegalDocument::create(['name' => 'SOP uji unggah', 'client_type' => 'Badan']);
        $optional = SopLegalDocument::create(['name' => 'Opsional uji', 'client_type' => 'Both', 'is_required' => false]);
        $page = Livewire::test(ProjectClientLegal::class, ['project' => $this->project])
            ->assertSee('Perlu diperbarui')->assertSee($sop->name)->assertDontSee($optional->name);
        $page->callAction('upload', ['documents' => [UploadedFile::fake()->createWithContent('SOP.pdf', '%PDF-1.4')]],
            ['target' => 'sop:'.$sop->id])->assertHasNoActionErrors()->assertDontSee($sop->name)->assertSee($request->name);
        $this->assertSame($this->client->id, $sop->clientDocuments()->sole()->client_id);
    }
}
