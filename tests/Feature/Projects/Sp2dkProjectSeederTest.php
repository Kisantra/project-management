<?php

namespace Tests\Feature\Projects;

use App\Exports\WorkingPapers\ProjectWorkbook;
use App\Models\CaseEvidence;
use App\Models\Client;
use App\Models\WorkingPaper;
use Database\Seeders\Sp2dkProjectDemoSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Sp2dkProjectSeederTest extends TestCase
{
    use DatabaseTransactions;

    public function test_demo_rebuilds_paper_links_files_and_archives_and_preserves_edits_on_rerun(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $this->seed(Sp2dkTestFixtureSeeder::class);

        $client = Client::where('email', Sp2dkTestFixtureSeeder::EMAIL)->sole();
        $project = $client->projects()->where('name', Sp2dkTestFixtureSeeder::PROJECT)->sole();
        $papers = $project->workingPapers()->where('is_listed', true)->get()->keyBy('index_code');
        $this->assertEqualsCanonicalizing(array_column(WorkingPaper::SHEETS, 'index'), $papers->keys()->all());
        $this->assertCount(13, ProjectWorkbook::forProject($project)->sheets());
        $this->assertSame('returned', $papers['A-1']->status);
        $this->assertEquals(4, $papers['A-1']->revision_number);
        $this->assertSame([3, 2, 2], $papers['A-1']->revisions->map(fn ($revision) => count($revision->snapshot['points']))->all());
        foreach ($papers['A-1']->revisions as $revision) {
            foreach ($revision->snapshot['points'] as $point) {
                $this->assertTrue($papers['A-1']->explanations()->where('case_issue_id', $point['id'])->exists());
                foreach ($point['evidence'] as $item) {
                    $this->assertStringStartsWith("working-papers/{$project->id}/archive/", $item['archive']['path']);
                    Storage::disk('local')->assertExists($item['archive']['path']);
                }
            }
        }
        $summary = $papers['R-1']->liveContents();
        $this->assertSame([$papers['A-1']->id, $papers['T-1']->id, $papers['X-1']->id], array_column($summary['sources'], 'id'));
        $this->assertCount(3, $summary['points']);
        $this->assertSame('48000000.00', $summary['accepted']);
        $this->assertSame($papers['K-1']->id, $papers['U-1']->liveContents()['comparison']['source_id']);
        $this->assertSame('Pendapatan usaha', $papers['U-1']->liveContents()['comparison']['label']);

        $evidence = CaseEvidence::where('project_id', $project->id)->with('clientDocument')->get()->keyBy('index_code');
        $this->assertCount(3, $evidence);
        foreach ($evidence as $file) {
            [$disk, $path] = $file->location();
            $this->assertStringStartsWith('%PDF-', Storage::disk($disk)->get($path));
        }
        $group = $papers['D-1']->requestGroup;
        $this->assertSame(5, $group->requirements()->count());
        $this->assertSame(2, $group->letters()->count());
        $this->assertEquals($evidence['B-2']->client_document_id, $group->requirements()->where('receipt_status', 'partial')->sole()->documents()->sole()->id);
        $billing = $project->steps()->where('order', 1)->sole()->requiredDocuments()->sole()->submittedDocuments()->sole();
        Storage::disk('public')->assertExists($billing->file_path);

        $papers['A-1']->update(['conclusion' => 'Catatan setelah pelatihan']);
        $this->seed(Sp2dkTestFixtureSeeder::class);
        $this->assertSame($project->id, $client->projects()->sole()->id);
        $this->assertEqualsCanonicalizing($papers->modelKeys(), $project->workingPapers()->pluck('id')->all());
        $this->assertSame('Catatan setelah pelatihan', $papers['A-1']->fresh()->conclusion);
        $this->assertSame(3, $papers['A-1']->revisions()->count());
        $this->assertCount(4, Storage::disk('public')->allFiles());
    }
}

/** Use a separate sample identity even when the developer has seeded the real demo locally. */
class Sp2dkTestFixtureSeeder extends Sp2dkProjectDemoSeeder
{
    public const EMAIL = 'test-seeder-sp2dk@example.invalid';
}
