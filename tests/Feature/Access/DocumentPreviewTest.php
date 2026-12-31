<?php

namespace Tests\Feature\Access;

use App\Livewire\Projects\Modals\GlobalDocumentModal;
use App\Models\Client;
use App\Models\Project;
use App\Models\RequiredDocument;
use Livewire\Livewire;

class DocumentPreviewTest extends AccessTestCase
{
    public function test_a_preview_cannot_be_replaced_with_an_array(): void
    {
        $this->actingAs($this->makeUser('super-admin'));

        Livewire::test(GlobalDocumentModal::class)
            ->set('previewingDocument', ['file_path' => 'contoh.pdf'])
            ->assertStatus(422);
    }

    public function test_a_nested_update_cannot_create_a_preview(): void
    {
        $this->actingAs($this->makeUser('super-admin'));

        Livewire::test(GlobalDocumentModal::class)
            ->set('previewingDocument.file_path', 'contoh.pdf')
            ->assertStatus(422);
    }

    public function test_staff_can_preview_navigate_and_close_submissions_across_requests(): void
    {
        $document = $this->staffDocument();
        $first = $document->submittedDocuments()->create([
            'user_id' => auth()->id(), 'file_path' => 'berkas/ringkasan.PDF', 'status' => 'pending_review',
        ]);
        $second = $document->submittedDocuments()->create([
            'user_id' => auth()->id(), 'file_path' => 'berkas/lampiran.png', 'status' => 'approved',
        ]);

        Livewire::test(GlobalDocumentModal::class)
            ->dispatch('openDocumentModal', $document->id)
            ->call('viewDocument', $first->id)
            ->assertViewHas('fileType', 'pdf')
            ->assertSet('isPreviewModalOpen', true)
            ->call('nextDocument')
            ->assertViewHas('fileType', 'png')
            ->assertSet('previewingDocument.id', $second->id)
            ->call('previousDocument')
            ->assertSet('previewingDocument.id', $first->id)
            ->call('closePreview')
            ->assertSet('previewingDocument', null)
            ->assertSet('previewUrl', null)
            ->assertSet('isPreviewModalOpen', false);
    }

    public function test_a_submission_from_a_different_requirement_stays_inaccessible(): void
    {
        $document = $this->staffDocument();
        $other = $document->projectStep->requiredDocuments()->create(['name' => 'Berkas lain']);
        $file = $other->submittedDocuments()->create([
            'user_id' => auth()->id(), 'file_path' => 'berkas/lain.pdf',
        ]);

        Livewire::test(GlobalDocumentModal::class)
            ->call('openDocumentModal', $document->id)
            ->call('viewDocument', $file->id)
            ->assertNotFound();
    }

    private function staffDocument(): RequiredDocument
    {
        $this->makeRoleWith('staff', ['Lihat proyek uji' => 'projects/*']);
        $user = $this->makeUser('staff');
        $this->actingAs($user);
        $workspace = $this->enterFixtureWorkspace($user);
        $client = Client::create(['name' => 'Contoh', 'status' => 'Active']);
        $project = Project::withoutEvents(fn () => Project::create([
            'client_id' => $client->id, 'department_id' => $workspace->department_id,
            'name' => 'Pemeriksaan', 'status' => 'analysis', 'type' => 'single', 'due_date' => today(),
        ]));
        $step = $project->steps()->create(['name' => 'Tinjauan', 'order' => 1]);

        return $step->requiredDocuments()->create(['name' => 'Laporan']);
    }
}
