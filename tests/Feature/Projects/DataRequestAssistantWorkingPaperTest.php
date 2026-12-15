<?php

declare(strict_types=1);

namespace Tests\Feature\Projects;

use App\Jobs\SuggestDataRequests;
use App\Livewire\Client\Panel\DocumentTab;
use App\Livewire\Projects\Components\CaseReadinessPanel;
use App\Livewire\Projects\Components\DataRequestAssistantPanel;
use App\Livewire\Projects\Components\ProjectWorkingPaper;
use App\Models\CaseEvidence;
use App\Models\CaseIssue;
use App\Models\Client;
use App\Models\ClientDocument;
use App\Models\ClientDocumentRequirement;
use App\Models\Project;
use App\Models\User;
use App\Models\UserClient;
use App\Services\Projects\DataRequestPaper;
use App\Services\Projects\ResponsePaper;
use App\Services\Projects\WorkingPaperSetup;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

final class DataRequestAssistantWorkingPaperTest extends TestCase
{
    use DatabaseTransactions;

    private User $user;

    private Project $project;

    private array $sheets = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['broadcasting.default' => 'null', 'queue.default' => 'sync', 'services.openai.key' => 'test-only',
            'services.openai.working_papers' => true, 'services.openai.model' => 'gpt-6.2-sol']);
        Http::preventStrayRequests();
        $this->user = User::factory()->create();
        $this->user->assignRole(Role::findOrCreate('super-admin', 'web'));
        $this->enterFixtureWorkspace($this->user);
        $this->actingAs($this->user);
        $client = Client::withoutEvents(fn () => Client::create(['name' => 'PT Simulasi', 'status' => 'Active']));
        $this->project = Project::withoutEvents(fn () => Project::create([
            'department_id' => $this->workspaceFixture()->department_id, 'client_id' => $client->id,
            'name' => 'Kasus simulasi', 'type' => 'single', 'status' => 'analysis', 'due_date' => now()->addMonth(),
        ]));
        foreach (['A', 'B', 'T', 'E', 'K', 'R', 'D'] as $code) {
            $this->sheets[$code] = WorkingPaperSetup::initialize($this->project, $code, 2023, $this->user->id)->refresh();
        }
        foreach ([1 => 'Penjualan', 2 => 'Pertanyaan lain'] as $number => $title) {
            $issue = CaseIssue::create(['project_id' => $this->project->id, 'number' => $number, 'title' => $title,
                'djp_question' => 'Jelaskan '.$title, 'amount_type' => 'turnover', 'disputed_amount' => '8100123.40']);
            $this->sheets['A']->explanations()->create(['case_issue_id' => $issue->id,
                'facts' => 'PT Simulasi contact@example.test', 'client_needs' => 'Tanggal serah terima']);
            if ($number === 1) {
                $proof = CaseEvidence::create(['project_id' => $this->project->id, 'index_code' => 'B-1',
                    'origin' => 'client', 'name' => 'Kartu penjualan.pdf', 'file_path' => 'working-papers/'.$this->project->id.'/uploads/test.pdf',
                    'proves' => 'Rincian tagihan tersedia.']);
                $proof->issues()->attach($issue->id);
            }
        }
        ResponsePaper::pull($this->sheets['T']);
        $this->sheets['T']->responses()->update(['internal_note' => 'Privat T', 'argument' => 'Barang sudah diserahkan.']);
    }

    private function row(string $name, string $receipt = 'pending'): ClientDocumentRequirement
    {
        return $this->sheets['D']->requestGroup->requirements()->create([
            'client_id' => $this->project->client_id, 'created_by' => $this->user->id, 'name' => $name,
            'description' => 'Tahun 2023', 'receipt_status' => $receipt, 'admin_notes' => 'Privat D',
        ]);
    }

    private function item(string $name = 'Berita acara serah terima', ?string $existing = null): array
    {
        return compact('name', 'existing') + ['period' => 'Juli–Desember 2023', 'points' => ['P1'], 'priority' => 'high',
            'description' => 'Mohon lengkapi dokumen untuk semester kedua.', 'reason' => 'Analisis khusus staf.'];
    }

    private function fake(array $items): void
    {
        Http::fake(['api.openai.com/*' => Http::response(['status' => 'completed', 'output' => [['type' => 'message',
            'content' => [['type' => 'output_text', 'text' => json_encode(compact('items'))]]]]])]);
    }

    private function open(string $code = 'D'): Testable
    {
        return Livewire::test(DataRequestAssistantPanel::class, ['paperId' => $this->sheets[$code]->id])->call('open');
    }

    private function analyze(): Testable
    {
        return $this->open()->set('points', ['P1'])->set('consent', true)->call('analyze');
    }

    public function test_only_the_approved_preview_adds_new_requests_without_sending_messages(): void
    {
        Mail::fake();
        Notification::fake();
        $partial = $this->row('Kontrak jasa', 'partial');
        $this->fake([$this->item(), $this->item('Perjanjian tertulis', 'D1')]);
        $d = $this->sheets['D'];
        $sheet = Livewire::test(ProjectWorkingPaper::class, ['project' => $this->project, 'sheet' => 'D'])->assertSee('Analisis kebutuhan data');
        $p = $this->analyze()->assertSet('step', 'review')->assertSee('Pengingat')->assertSee('Kontrak jasa')
            ->set('selected', ['0', '1'])->set('edits.0.name', 'BAST penjualan')->set('edits.0.priority', 'medium')
            ->call('preview')->assertSet('step', 'preview')->assertSet('approved', false);
        $this->assertSame(1, $d->requestGroup->requirements()->count());
        foreach (['whatsapp', 'email'] as $channel) {
            $message = $p->get('messages.'.$channel);
            $this->assertStringContainsString('BAST penjualan', $message);
            $this->assertStringContainsString('Kontrak jasa (Juli–Desember 2023)', $message);
            $this->assertStringNotContainsString('Analisis khusus staf', $message);
            $this->assertStringNotContainsString('P1', $message);
        }
        $p->call('publish')->assertHasErrors('approved')->set('approved', true)
            ->set('edits.0.name', 'Penggantian sesudah pratinjau')->set('messages.email', 'Perubahan draf')
            ->call('publish')->assertHasNoErrors()->assertSet('step', 'saved')->assertSet('added', 1)
            ->assertDispatched('data-requests-added', paperId: $d->id, count: 1);
        $this->assertSame(2, $d->requestGroup->requirements()->count());
        $this->assertSame('partial', $partial->fresh()->receipt_status);
        $new = $d->requestGroup->requirements()->where('name', 'BAST penjualan')->sole();
        $this->assertFalse($new->is_required);
        $this->assertSame('pending', $new->receipt_status);
        $this->assertSame("Juli–Desember 2023\nMohon lengkapi dokumen untuk semester kedua.", $new->description);
        $this->assertNull($new->admin_notes);
        $this->assertStringNotContainsString('Analisis khusus staf', $new->toJson());
        $this->assertSame($d->lock_version + 1, $d->fresh()->lock_version);
        $review = DataRequestPaper::contents($d->fresh())['rows'][1]['review'];
        $this->assertSame('Sedang', $review['priority']);
        $sheet->dispatch('data-requests-added', paperId: $d->id, count: 1)->assertSee('BAST penjualan')->assertSee('Analisis khusus staf.');
        Mail::assertNothingOutgoing();
        Notification::assertNothingSent();
        Http::assertSentCount(1);
        $clientUser = User::factory()->create();
        $clientUser->assignRole(Role::findOrCreate('client', 'web'));
        UserClient::forceCreate(['client_id' => $this->project->client_id, 'user_id' => $clientUser->id]);
        $this->actingAs($clientUser);
        Filament::setCurrentPanel(Filament::getPanel('klien'));
        Livewire::test(DocumentTab::class)->assertSee('BAST penjualan')->assertSee('Mohon lengkapi dokumen')
            ->assertDontSee('Analisis khusus staf')->assertDontSee('Perubahan draf');
        $this->open()->assertForbidden();
    }

    public function test_only_the_selected_redacted_input_goes_to_the_model_after_consent(): void
    {
        $this->row('Kontrak jasa', 'partial');
        $this->fake([]);
        $p = $this->open()->call('analyze')->assertHasErrors('consent')
            ->set('consent', true)->set('points', ['P1'])->assertSet('consent', false);
        Http::assertNothingSent();
        $p->set('consent', true)->call('analyze')->assertSet('step', 'review')->assertSee('Tidak ada kebutuhan tambahan');
        Http::assertSent(function (Request $req) {
            $input = $req['input'][0]['content'][0]['text'];
            $this->assertFalse($req['store']);
            $this->assertTrue($req['text']['format']['strict']);
            $this->assertSame('gpt-6.2-sol', $req['model']);
            $this->assertSame(['P1'], array_keys(json_decode($input, true)['points']));
            foreach (['PT Simulasi', 'contact@example', 'Privat', 'Kartu penjualan.pdf', 'Pertanyaan lain', 'test.pdf'] as $text) {
                $this->assertStringNotContainsString($text, $input);
            }
            foreach (['Sebagian', 'Tanggal serah terima', 'Rincian tagihan tersedia', 'Barang sudah diserahkan', 'R-1'] as $text) {
                $this->assertStringContainsString($text, $input);
            }

            return true;
        });
    }

    public function test_duplicates_received_documents_and_attachments_cannot_be_selected(): void
    {
        $this->row('Buku besar penjualan', 'fulfilled');
        $this->row('Surat jalan', 'unavailable');
        $pending = $this->row('Kontrak');
        ClientDocument::withoutEvents(fn () => $pending->documents()->create(['client_id' => $this->project->client_id, 'file_path' => 'p.pdf', 'status' => 'pending_review']));
        $this->fake([$this->item('GL PENJUALAN tahun 2023.xlsx'), $this->item('Surat jalan'), $this->item('Kontrak'),
            $this->item('Kartu penjualan'), $this->item(), $this->item('BAST')]);
        $p = $this->analyze()->assertSet('step', 'review')->assertSee('1 usulan baru')->assertSee('Menunggu pemeriksaan')
            ->assertSee('Dilewati · Diterima')->assertSee('Nama serupa dengan bukti B-1');
        $p->set('selected', ['0'])->call('preview')->assertHasErrors('selection')
            ->set('selected', ['4'])->set('edits.4.name', 'GL penjualan')->call('preview')->assertHasErrors('selection')
            ->set('edits.4.name', 'BAST')->set('edits.4.description', 'Lihat B-1')->call('preview')->assertHasErrors('selection')
            ->set('edits.4.description', 'Kirim kata sandi akun')->call('preview')->assertHasErrors('selection');
    }

    public function test_a_partial_request_with_an_unreviewed_upload_waits_for_staff(): void
    {
        $row = $this->row('Kontrak jasa', 'partial');
        $doc = ClientDocument::withoutEvents(fn () => $row->documents()->create(['client_id' => $this->project->client_id, 'file_path' => 'p.pdf', 'status' => 'pending_review']));
        $this->fake([$this->item('Kontrak jasa', 'D1')]);
        $p = $this->analyze()->assertSee('Dilewati · Menunggu pemeriksaan');
        $doc->update(['status' => 'valid']);
        $p->call('preview')->assertSet('step', 'stale');
        $this->analyze()->assertSee('Pengingat · Sebagian');
    }

    public function test_verified_readiness_actions_are_only_reused_for_the_same_staff_and_sources(): void
    {
        $output = ['P1' => [['kind' => 'support', 'observation' => 'Tanggal belum diketahui.', 'action' => 'Cek tanda terima asli.',
            'citations' => [['source' => 'B-1', 'quote' => 'Rincian tagihan tersedia.']]]]];
        Http::fake(['api.openai.com/*' => Http::response(['status' => 'completed', 'output' => [['type' => 'message',
            'content' => [['type' => 'output_text', 'text' => json_encode($output)]]]]])]);
        Livewire::test(CaseReadinessPanel::class, ['paperId' => $this->sheets['R']->id])->call('open')
            ->call('preview')->set('selected', ['P1'])->set('confirmed', true)->call('analyze')->assertSee('Cek tanda terima asli.')
            ->assertSee('Buka permintaan data D-1');
        $this->open()->assertSee('Cek tanda terima asli.');
        $other = User::factory()->create();
        $other->assignRole(Role::findOrCreate('super-admin', 'web'));
        $this->enterFixtureWorkspace($other);
        $this->actingAs($other);
        $this->open()->assertDontSee('Cek tanda terima asli.');
        $this->actingAs($this->user);
        $this->sheets['T']->responses()->update(['argument' => 'Pernyataan sudah diperbarui.']);
        $this->open()->assertDontSee('Cek tanda terima asli.');
    }

    public function test_wrong_year_or_missing_points_are_never_silently_substituted(): void
    {
        $this->sheets['D']->requestGroup->update(['year' => 2022]);
        $this->open()->assertSee('tahun grup permintaan')->assertDontSee('Analisis dengan AI');
        $this->sheets['D']->requestGroup->update(['year' => 2023]);
        $this->sheets['A']->forceFill(['tax_year' => 2022])->save();
        $this->open()->assertSee('Belum ada poin A-1')->assertDontSee('Analisis dengan AI');
        Http::assertNothingSent();
    }

    public function test_only_reminders_need_no_portal_action(): void
    {
        $this->row('Kontrak');
        $this->fake([$this->item('Kontrak', 'D1')]);
        $this->analyze()->set('selected', ['0'])->call('preview')->assertSet('step', 'preview')
            ->assertDontSee('Tambahkan ke portal')->assertSee('Hanya pengingat')
            ->set('approved', true)->call('publish')->assertHasErrors('selection');
        $this->assertSame(1, $this->sheets['D']->requestGroup->requirements()->count());
    }

    public function test_upload_during_review_and_expired_analysis_block_publication(): void
    {
        $row = $this->row('Kontrak');
        $this->fake([$this->item()]);
        $p = $this->analyze()->set('selected', ['0'])->call('preview')->set('approved', true);
        ClientDocument::withoutEvents(fn () => $row->documents()->create(['client_id' => $this->project->client_id, 'file_path' => 'p.pdf', 'status' => 'pending_review']));
        $p->call('publish')->assertSet('step', 'stale');
        $p = $this->analyze()->set('selected', ['0'])->call('preview')->set('approved', true);
        Cache::forget(SuggestDataRequests::key($this->user->id, $this->sheets['D']->id, $p->get('requestId')));
        $p->call('publish')->assertSet('step', 'stale');
        $this->assertSame(1, $this->sheets['D']->requestGroup->requirements()->count());
    }

    public function test_worker_rechecks_sources_and_permissions_without_queueing_private_text(): void
    {
        Queue::fake();
        $p = $this->analyze()->assertSet('step', 'pending');
        $job = Queue::pushed(SuggestDataRequests::class)->first();
        $this->assertStringNotContainsString('Tanggal serah terima', serialize($job));
        $this->row('Laporan pembelian');
        app()->call([$job, 'handle']);
        $p->call('checkProgress')->assertSet('step', 'stale');
        $this->analyze();
        $this->project->update(['status' => 'completed']);
        app()->call([Queue::pushed(SuggestDataRequests::class)->last(), 'handle']);
        Http::assertNothingSent();
        $this->open()->assertForbidden();
    }

    public function test_rejects_forged_references_and_unselected_points(): void
    {
        $this->open()->set('points', ['P3'])->set('consent', true)->call('analyze')->assertHasErrors('selection');
        Http::assertNothingSent();
        $this->fake([array_replace($this->item(), ['points' => ['P2']])]);
        $this->analyze()->assertSet('step', 'failed');
        $this->assertSame(0, $this->sheets['D']->requestGroup->requirements()->count());
    }

    public function test_access_requires_an_editable_d1_and_a_project_writer(): void
    {
        $this->open('T')->assertForbidden();
        $this->actingAs(User::factory()->create());
        $this->open()->assertForbidden();
        $this->actingAs($this->user);
        $this->sheets['D']->forceFill(['status' => 'submitted'])->save();
        $this->open()->assertForbidden();
    }
}
