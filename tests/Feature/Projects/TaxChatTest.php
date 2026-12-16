<?php

declare(strict_types=1);

namespace Tests\Feature\Projects;

use App\Filament\Pages\TaxChat;
use App\Models\CaseEvidence;
use App\Models\CaseIssue;
use App\Models\Client;
use App\Models\ClientDocument;
use App\Models\Project;
use App\Models\SubmittedDocument;
use App\Models\TaxConversation;
use App\Models\User;
use App\Models\Workspace;
use App\Services\AI\Chat\ChatSearch;
use App\Services\AI\Chat\ChatWorkspace;
use App\Services\Projects\ResponsePaper;
use App\Services\Projects\WorkingPaperSetup;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

final class TaxChatTest extends TestCase
{
    use DatabaseTransactions;

    private User $user;

    private Workspace $workspace;

    private Project $project;

    private string $scope;

    private CaseIssue $issue;

    protected function setUp(): void
    {
        parent::setUp();
        config(['broadcasting.default' => 'null', 'services.openai.key' => 'testing', 'services.openai.working_papers' => true,
            'services.openai.model' => 'gpt-6.2-sol']);
        Http::preventStrayRequests();
        $this->user = User::factory()->create();
        $this->user->assignRole(Role::findOrCreate('super-admin', 'web'));
        $this->workspace = $this->enterFixtureWorkspace($this->user);
        $this->actingAs($this->user)->withHeader('X-Chat-Workspace', (string) $this->workspace->id);
        $client = Client::withoutEvents(fn () => Client::create(['name' => 'PT Coba Chat', 'status' => 'Active']));
        $this->project = Project::withoutEvents(fn () => Project::create([
            'department_id' => $this->workspace->department_id, 'client_id' => $client->id, 'name' => 'Kasus khusus',
            'type' => 'single', 'status' => 'analysis', 'due_date' => now()->addMonth(),
        ]));
        $this->scope = 'project:'.$this->project->id;
        foreach (['A', 'B', 'D', 'E', 'K', 'T', 'X', 'R'] as $code) {
            $papers[$code] = WorkingPaperSetup::initialize($this->project, $code, 2023, $this->user->id)->refresh();
        }
        $this->issue = CaseIssue::create(['project_id' => $this->project->id, 'number' => 1, 'title' => 'Selisih DPP',
            'djp_question' => 'Jelaskan selisih penjualan.', 'amount_type' => 'tax_base', 'disputed_amount' => '150000000']);
        $papers['A']->explanations()->create(['case_issue_id' => $this->issue->id, 'facts' => 'PT Coba Chat mencatat retur. office@contoh.test']);
        $proof = CaseEvidence::create(['project_id' => $this->project->id, 'index_code' => 'B-1', 'name' => 'privat.pdf',
            'origin' => 'client', 'proves' => 'Retur terdaftar', 'file_path' => 'jangan-kirim/file.pdf']);
        $proof->issues()->attach($this->issue->id);
        ResponsePaper::pull($papers['T']);
        $papers['T']->responses()->sole()->update(['internal_note' => 'Rahasia manajer', 'argument' => 'Tanggapan resmi']);
        $papers['X']->riskItems()->create(['case_issue_id' => $this->issue->id, 'potential_principal' => '1234', 'potential_penalty' => '0']);
    }

    private function fake(string $end = 'response.completed', array $plans = [], string $answer = 'retur [S1].'): void
    {
        $sse = 'event: response.created'."\n".'data: {"type":"response.created"}'."\n\n";
        foreach (['Catatan ', $answer] as $token) {
            $sse .= 'data: '.json_encode(['type' => 'response.output_text.delta', 'delta' => $token])."\n\n";
        }
        $sse .= 'data: '.json_encode(['type' => $end, 'response' => ['status' => 'completed']])."\n\n";
        Http::fake(['https://api.openai.com/v1/responses' => function (Request $request) use ($sse, &$plans) {
            if (isset($request['tools'])) {
                $plan = array_shift($plans);

                return Http::response(['status' => 'completed', 'output' => [[
                    'type' => 'function_call', 'name' => 'cari_data', 'arguments' => json_encode($plan),
                ]]]);
            }

            return Http::response($sse, 200, ['Content-Type' => 'text/event-stream']);
        }]);
    }

    private function plan(string $action, array $filters = []): array
    {
        return $filters + ['action' => $action, 'keyword' => '', 'project_id' => null, 'reference' => null,
            'status' => 'all', 'due' => 'all', 'tax_year' => null, 'sheet' => 'auto'];
    }

    private function packet(?string $scope = null): array
    {
        $scope ??= $this->scope;
        $preview = $this->postJson('/tax-chat/preview', compact('scope'))->assertOk();

        return ['scope' => $scope, 'question' => 'Apa yang perlu diperiksa?', 'conversation' => null,
            'version' => 0, 'confirmed' => true, 'fingerprint' => $preview->json('fingerprint')];
    }

    private function stream(array $packet): array
    {
        $stream = $this->postJson('/tax-chat/stream', $packet)->assertOk()->streamedContent();

        return array_map(fn ($line) => json_decode($line, true, 64, JSON_THROW_ON_ERROR), explode("\n", trim($stream)));
    }

    private function chatFile(string $name, string $bytes): string
    {
        $path = "working-papers/{$this->project->id}/evidence/$name";
        Storage::disk('local')->put($path, $bytes);
        CaseEvidence::create(['project_id' => $this->project->id, 'index_code' => 'B-'.(CaseEvidence::count() + 1),
            'name' => $name, 'origin' => 'client', 'file_path' => $path]);

        return $path;
    }

    public function test_chat_checks_consent_scope_question_and_file_contents_before_sharing_any_bytes(): void
    {
        Storage::fake('local');
        $path = $this->chatFile('mutasi.csv', "Nomor,Nilai\nINV-123,1200");
        $this->chatFile('lain.csv', "Nomor,Nilai\nINV-456,300");
        $packet = ['scope' => $this->scope, 'question' => 'Periksa berkas mutasi', 'conversation' => null, 'version' => 0];
        $this->postJson('/tax-chat/preview', $packet)->assertOk()->assertJsonMissingPath('catalog');
        $preview = $this->postJson('/tax-chat/preview', $packet + ['include_documents' => true])->assertOk()
            ->assertJsonCount(2, 'catalog.files')->assertJsonPath('catalog.files.0.name', 'mutasi.csv')
            ->assertDontSee('working-papers')->assertDontSee('INV-123');
        $ids = array_column($preview->json('catalog.files'), 'id');
        $chosen = $packet + ['documents' => [$ids[0]]];
        $review = $this->postJson('/tax-chat/preview', $chosen)->assertOk()->assertDontSee('INV-123');
        $send = $chosen + ['delivery' => 'review', 'fingerprint' => $review->json('fingerprint'), 'confirmed' => true];
        $this->postJson('/tax-chat/stream', $chosen + ['delivery' => 'direct'])->assertUnprocessable();
        $this->postJson('/tax-chat/stream', $send)->assertUnprocessable()->assertJsonValidationErrors('documents_confirmed');
        $send['documents_confirmed'] = true;
        $this->postJson('/tax-chat/stream', ['documents' => [$ids[1]]] + $send)->assertConflict();
        $this->postJson('/tax-chat/stream', ['question' => 'Bandingkan semuanya'] + $send)->assertConflict();
        $this->postJson('/tax-chat/preview', ['documents' => [$ids[0], $ids[0]]] + $packet)->assertUnprocessable();
        $this->postJson('/tax-chat/preview', ['documents' => array_map(fn ($i) => hash('sha256', (string) $i), range(1, 6))] + $packet)
            ->assertUnprocessable()->assertJsonValidationErrors('documents');
        $this->postJson('/tax-chat/preview', ['documents' => ['../mutasi.csv']] + $packet)->assertUnprocessable();
        $this->postJson('/tax-chat/preview', ['scope' => 'general'] + $chosen)->assertConflict();
        $this->postJson('/tax-chat/preview', ['documents' => [str_repeat('a', 64)]] + $packet)->assertConflict();
        Storage::disk('local')->put($path, "Nomor,Nilai\nINV-123,9999");
        $this->postJson('/tax-chat/stream', $send)->assertConflict();
        $this->get($review->json('attachments.0.url'))->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_automatic_chat_reuses_search_and_cites_only_selected_pdf_pages_and_table_rows(): void
    {
        Storage::fake('local');
        $pdf = file_get_contents(base_path('docs/kertas-kerja/contoh-sp2dk.pdf'));
        $this->chatFile('nama-privat.pdf', $pdf);
        $this->chatFile('Jurnal.csv', "Nomor;DPP\n\nINV-123;1200");
        $this->chatFile('lain.csv', "Nomor;DPP\nINV-456;300");
        $this->fake(plans: [$this->plan('detail', ['project_id' => $this->project->id])],
            answer: 'Bukti [F1/P2] dan jurnal [F2/S1/R3]. Salah [F1/P3] [F2/S1/R2].');
        $packet = ['scope' => 'auto', 'question' => 'Cocokkan berkas di Kasus khusus', 'conversation' => null, 'version' => 0];
        $catalog = $this->postJson('/tax-chat/preview', $packet + ['include_documents' => true])->assertOk();
        $ids = array_column($catalog->json('catalog.files'), 'id', 'name');
        $packet += ['search' => $catalog->json('search'), 'documents' => [$ids['nama-privat.pdf'], $ids['Jurnal.csv']]];
        $preview = $this->postJson('/tax-chat/preview', $packet)->assertOk()->assertJsonCount(2, 'attachments')
            ->assertJsonPath('attachments.0.scope', '2 halaman')->assertJsonPath('attachments.1.scope', '2 baris');
        Http::assertSentCount(1);
        $done = last($this->stream($packet + ['delivery' => 'review', 'confirmed' => true, 'documents_confirmed' => true,
            'fingerprint' => $preview->json('fingerprint')]));
        Http::assertSentCount(2);
        $parts = last(Http::recorded()->last()[0]['input'])['content'];
        $this->assertSame('F1.pdf', collect($parts)->firstWhere('type', 'input_file')['filename']);
        $this->assertSame('data:application/pdf;base64,'.base64_encode($pdf), collect($parts)->firstWhere('type', 'input_file')['file_data']);
        $this->assertStringContainsString('INV-123', json_encode($parts));
        foreach (['nama-privat', 'Jurnal.csv', 'INV-456', 'working-papers/'] as $secret) {
            $this->assertStringNotContainsString($secret, json_encode($parts));
        }
        $links = $done['turn']['sources'];
        $this->assertSame('/projects/'.$this->project->id.'#ringkasan', $links['S1']['url']);
        $this->assertSame('nama-privat.pdf · Hlm. 2', $links['F1/P2']['label']);
        $this->assertStringEndsWith('#page=2', $links['F1/P2']['url']);
        $this->assertSame('Jurnal.csv · CSV · Baris 3', $links['F2/S1/R3']['label']);
        $this->assertSame(2, substr_count($done['turn']['answer'], '[rujukan berkas tidak tersedia]'));
        $this->get($preview->json('attachments.0.url'))->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertContent($pdf);
        $this->getJson('/tax-chat/sessions/'.$done['chat']['id'])->assertOk()->assertDontSee('INV-123')->assertDontSee('base64,');
        $this->project->client->update(['status' => 'Inactive']);
        $this->get($links['F2/S1/R3']['url'])->assertNotFound();
    }

    public function test_project_reference_finds_checklist_uploads_without_working_papers_and_preserves_uncited_files(): void
    {
        Storage::fake('public');
        $project = Project::withoutEvents(fn () => Project::create([
            'department_id' => $this->workspace->department_id, 'client_id' => $this->project->client_id,
            'name' => 'Proyek baru', 'type' => 'single', 'status' => 'analysis', 'due_date' => now()->addMonth(),
        ]));
        $step = $project->steps()->create(['name' => 'Persiapan', 'order' => 1]);
        $required = $step->requiredDocuments()->create(['name' => 'Jurnal']);
        Storage::disk('public')->put('uploads/jurnal.csv', "Nomor,Nilai\nINV-9,2100");
        SubmittedDocument::withoutEvents(fn () => $required->submittedDocuments()->create(['user_id' => $this->user->id,
            'file_path' => 'uploads/jurnal.csv']));
        $this->fake(plans: [$this->plan('detail', ['project_id' => $project->id])], answer: 'Periksa [S1].');
        $first = last($this->stream(['scope' => 'auto', 'conversation' => null, 'version' => 0,
            'delivery' => 'direct', 'question' => 'Jelaskan Proyek baru']));
        $packet = ['scope' => 'auto', 'conversation' => $first['chat']['id'], 'version' => 1, 'question' => 'Cek dokumen S1'];
        $catalog = $this->postJson('/tax-chat/preview', $packet + ['include_documents' => true])->assertOk()
            ->assertJsonCount(1, 'catalog.files')->assertJsonPath('catalog.files.0.name', 'jurnal.csv');
        $ids = [$catalog->json('catalog.files.0.id')];
        $this->postJson('/tax-chat/preview', ['scope' => $this->scope, 'question' => 'Cek dokumen', 'documents' => $ids])->assertConflict();
        $packet += ['documents' => $ids, 'search' => $catalog->json('search')];
        $review = $this->postJson('/tax-chat/preview', $packet)->assertOk();
        Http::assertSentCount(2);
        $turn = last($this->stream($packet + ['delivery' => 'review', 'confirmed' => true, 'documents_confirmed' => true,
            'fingerprint' => $review->json('fingerprint')]))['turn'];
        $this->assertSame('jurnal.csv · Lampiran', $turn['sources']['F1']['label']);
        $this->assertSame($review->json('attachments.0.url'), $turn['sources']['F1']['url']);
    }

    public function test_chat_can_read_checklist_images_linked_client_documents_and_excel_deliverables(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $step = $this->project->steps()->create(['name' => 'Persiapan', 'order' => 1]);
        $required = $step->requiredDocuments()->create(['name' => 'Pindaian']);
        Storage::disk('public')->put('uploads/scan.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII='));
        SubmittedDocument::withoutEvents(fn () => $required->submittedDocuments()->create(['user_id' => $this->user->id,
            'file_path' => 'uploads/scan.png']));
        $d = $this->project->workingPapers()->where('index_code', 'D-1')->sole();
        $row = $d->requestGroup->requirements()->create(['client_id' => $this->project->client_id, 'created_by' => $this->user->id,
            'name' => 'Tagihan', 'receipt_status' => 'pending']);
        Storage::disk('public')->put('tagihan.csv', "Nomor;Nilai\nINV-2;1500");
        ClientDocument::withoutEvents(fn () => $row->documents()->create(['client_id' => $this->project->client_id,
            'file_path' => 'tagihan.csv', 'original_filename' => 'Tagihan.csv', 'status' => 'pending_review']));
        $temp = tmpfile();
        $path = stream_get_meta_data($temp)['uri'];
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('Jurnal');
        $writer->addRow(Row::fromValues(['INV-3', 1600]));
        $writer->close();
        Storage::disk('public')->put('hasil.xlsx', file_get_contents($path));
        fclose($temp);
        $this->project->forceFill(['deliverable_files' => [['path' => 'hasil.xlsx', 'name' => 'Hasil.xlsx']]])->saveQuietly();
        $this->fake(answer: 'Gambar [F1/P1], data [F2/S1/R2] dan jurnal [F3/S1/R1].');
        $packet = ['scope' => $this->scope, 'question' => 'Periksa progres dan dokumen', 'conversation' => null, 'version' => 0];
        $catalog = $this->postJson('/tax-chat/preview', $packet + ['include_documents' => true])->assertOk()->assertJsonCount(3, 'catalog.files');
        $ids = array_column($catalog->json('catalog.files'), 'id', 'name');
        $packet['documents'] = [$ids['scan.png'], $ids['Tagihan.csv'], $ids['Hasil.xlsx']];
        $preview = $this->postJson('/tax-chat/preview', $packet)->assertOk();
        $done = last($this->stream($packet + ['delivery' => 'review', 'confirmed' => true, 'documents_confirmed' => true,
            'fingerprint' => $preview->json('fingerprint')]));
        $parts = last(Http::recorded()->last()[0]['input'])['content'];
        $this->assertStringStartsWith('data:image/png;base64,', collect($parts)->firstWhere('type', 'input_image')['image_url']);
        $this->assertStringContainsString('INV-2', json_encode($parts));
        $this->assertStringContainsString('INV-3', json_encode($parts));
        $this->assertSame('Hasil.xlsx · Jurnal · Baris 1', $done['turn']['sources']['F3/S1/R1']['label']);
        $this->assertSame('scan.png · Gambar asli', $done['turn']['sources']['F1/P1']['label']);
    }

    public function test_menu_and_catalog_show_only_permitted_project_and_sheet_contexts(): void
    {
        $this->assertTrue(TaxChat::canAccess());
        $this->assertTrue(TaxChat::shouldRegisterNavigation());
        $this->getJson('/tax-chat/sessions')->assertOk()->assertJsonPath("scopes.{$this->scope}.label", 'Kasus khusus')
            ->assertJsonPath('scopes.sheet:'.$this->project->id.':A.group', 'Kertas kerja');
        $this->postJson('/tax-chat/preview', ['scope' => 'sheet:'.$this->project->id.':A'])->assertOk()
            ->assertJsonCount(1, 'sources')->assertSee('Selisih DPP')->assertDontSee('Retur terdaftar')->assertDontSee('Tanggapan resmi');
        $this->postJson('/tax-chat/preview', ['scope' => 'general'])->assertOk()->assertJsonCount(0, 'sources');
        foreach (['all', 'client:'.$this->project->client_id] as $scope) {
            $this->postJson('/tax-chat/preview', compact('scope'))->assertOk()->assertSee('1234.00')
                ->assertDontSee('Selisih DPP')->assertDontSee('Rahasia manajer');
        }
        Http::assertNothingSent();
    }

    public function test_stream_is_grounded_encrypted_and_follow_up_uses_the_same_chat(): void
    {
        $this->fake();
        $packet = $this->packet();
        $events = $this->stream($packet);
        $this->assertSame(['start', 'delta', 'delta', 'done'], array_column($events, 'type'));
        $this->assertSame('/projects/'.$this->project->id.'#ringkasan', $events[3]['turn']['sources']['S1']['url']);
        $id = $events[3]['chat']['id'];
        $chat = TaxConversation::findOrFail($id);
        $this->assertStringNotContainsString('Apa yang', $chat->getRawOriginal('title'));
        $this->assertStringNotContainsString('Catatan', $chat->turns()->sole()->getRawOriginal('answer'));
        $this->getJson('/tax-chat/sessions/'.$id)->assertOk()->assertJsonPath('turns.0.answer', 'Catatan retur [S1].');
        $packet['version'] = 1;
        $packet['conversation'] = $id;
        $packet['question'] = 'Ada data lainnya?';
        $this->assertSame(2, $this->stream($packet)[3]['chat']['version']);
        $this->assertSame(2, $chat->turns()->count());
        Http::assertSentCount(2);
        Http::assertSent(function (Request $request) {
            $input = $request['input'];
            if (count($input) !== 3) {
                return false;
            }
            $this->assertSame('Apa yang perlu diperiksa?', $input[0]['content']);
            $this->assertSame('assistant', $input[1]['role']);
            $this->assertStringContainsString('Selisih DPP', $input[2]['content']);
            $this->assertStringContainsString('Retur terdaftar', $input[2]['content']);
            $this->assertStringContainsString('Tanggapan resmi', $input[2]['content']);
            foreach (['PT Coba Chat', 'office@contoh.test', 'privat.pdf', 'jangan-kirim', 'Rahasia manajer'] as $secret) {
                $this->assertStringNotContainsString($secret, $input[2]['content']);
            }

            return $request['store'] === false && $request['stream'] && $request['model'] === 'gpt-6.2-sol';
        });
        $this->postJson('/tax-chat/stream', $packet)->assertStatus(409);
    }

    public function test_direct_chat_selects_the_requested_sheet_and_resolves_follow_ups_from_the_private_conversation(): void
    {
        $this->fake();
        $first = last($this->stream(['delivery' => 'direct', 'question' => 'Berapa eksposur di X-1?',
            'scope' => $this->scope, 'conversation' => null, 'version' => 0]));
        $this->assertSame($this->scope, $first['chat']['scope']);
        $this->assertStringContainsString('?lembar=X#', $first['turn']['sources']['S1']['url']);
        $next = ['delivery' => 'direct', 'conversation' => $first['chat']['id'], 'version' => 1];
        $this->postJson('/tax-chat/stream', $next + ['scope' => 'all', 'question' => 'Apa saja?'])->assertForbidden();
        $this->postJson('/tax-chat/preview', $next + ['scope' => 'general'])->assertForbidden();
        $second = last($this->stream($next + ['question' => 'Jelaskan angka tadi.']));
        $this->assertSame($this->scope, $second['chat']['scope']);
        $this->stream(['question' => 'Ringkas jawaban tadi.', 'version' => 2] + $next);

        Http::assertSentCount(3);
        foreach (Http::recorded() as $index => [$request]) {
            $messages = $request['input'];
            $this->assertCount(1 + 2 * $index, $messages);
            $sources = json_decode(last($messages)['content'], true)['sumber'];
            if ($index === 2) {
                $this->assertSame([], $sources);
            } else {
                $this->assertCount(1, $sources);
                $this->assertSame('X-1 · Peta risiko', $sources['S1']['lembar']);
                $this->assertStringContainsString('1234', last($messages)['content']);
                $this->assertStringNotContainsString('Tanggapan resmi', last($messages)['content']);
            }
        }
    }

    public function test_direct_chat_without_a_scope_is_general_and_ignores_injected_data(): void
    {
        $this->fake();
        $packet = ['delivery' => 'direct', 'conversation' => null, 'version' => 0, 'question' => 'Apa itu SP2DK?'];
        $this->postJson('/tax-chat/stream', $packet + ['scope' => 'project:99999999'])->assertForbidden();
        $this->postJson('/tax-chat/stream', ['delivery' => 'other'] + $packet)->assertUnprocessable();
        $this->postJson('/tax-chat/stream', $packet + ['fingerprint' => str_repeat('a', 64)])->assertUnprocessable();
        $done = last($this->stream($packet + ['sumber' => ['data rahasia']]));
        $this->assertSame('general', $done['chat']['scope']);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => json_decode(last($request['input'])['content'], true)['sumber'] === []);
    }

    public function test_an_optional_review_only_covers_the_selected_sources_and_rejects_stale_data(): void
    {
        $this->fake();
        $packet = ['delivery' => 'review', 'question' => 'Lihat A-1.', 'scope' => $this->scope, 'version' => 0, 'conversation' => null];
        $preview = $this->postJson('/tax-chat/preview', $packet)->assertOk()->assertJsonCount(1, 'sources')
            ->assertSee('Selisih DPP')->assertDontSee('Tanggapan resmi');
        $packet['fingerprint'] = $preview->json('fingerprint');
        $this->postJson('/tax-chat/stream', $packet)->assertUnprocessable()->assertJsonValidationErrors('confirmed');
        $packet['confirmed'] = true;
        $this->postJson('/tax-chat/stream', ['question' => 'Bandingkan A-1 dan X-1'] + $packet)->assertConflict();
        $this->issue->update(['title' => 'Perubahan data']);
        $this->postJson('/tax-chat/stream', $packet)->assertConflict();
        Http::assertNothingSent();
        $packet['fingerprint'] = $this->postJson('/tax-chat/preview', $packet)->assertOk()->json('fingerprint');
        $this->assertSame('done', last($this->stream($packet))['type']);
        Http::assertSentCount(1);
    }

    public function test_a_project_question_can_target_related_sheets_or_only_the_overview(): void
    {
        $preview = fn ($question) => $this->postJson('/tax-chat/preview', ['scope' => $this->scope, 'question' => $question])->assertOk();
        $preview('Bukti apa yang masih kurang?')->assertJsonCount(3, 'sources')
            ->assertSee('Selisih DPP')->assertSee('Retur terdaftar')->assertSee('Tanggapan resmi');
        $preview('Bandingkan A-1 dan X-1')->assertJsonCount(2, 'sources')->assertSee('1234')->assertSee('Selisih DPP');
        $preview('Apa tenggat proyek?')->assertJsonCount(1, 'sources')->assertSee('tenggat_proyek')->assertDontSee('Selisih DPP');
        $preview('Apa tenggat proyek dan eksposur X-1?')->assertJsonCount(2, 'sources')->assertSee('tenggat_proyek')->assertSee('1234');
        $preview('Cek P-1')->assertJsonCount(1, 'sources')->assertSee('tenggat_proyek')->assertDontSee('Tanggapan resmi');
        $preview('Ringkas jawaban tadi.')->assertSee('Selisih DPP');
        Http::assertNothingSent();
    }

    public function test_project_counts_do_not_send_individual_project_details(): void
    {
        $scope = 'client:'.$this->project->client_id;
        foreach (['Ada berapa project sekarang?', 'Berapa jumlah proyek per status?'] as $question) {
            $this->postJson('/tax-chat/preview', compact('scope', 'question'))->assertOk()
                ->assertJsonCount(1, 'sources')->assertJsonPath('sources.S1.data.jumlah_proyek', 1)
                ->assertSee('jumlah_per_status')->assertDontSee('1234.00')->assertDontSee('tenggat_proyek')
                ->assertDontSee('Kasus khusus');
        }
        Http::assertNothingSent();
    }

    public function test_invoice_input_uses_the_application_guide_without_project_search_or_case_data(): void
    {
        $this->fake();
        $packet = ['question' => 'input faktur ke aplikasi ini', 'version' => 0, 'conversation' => null];
        foreach (['auto', 'general', $this->scope, 'sheet:'.$this->project->id.':X'] as $scope) {
            $done = last($this->stream($packet + ['scope' => $scope, 'delivery' => 'direct']));
            $this->assertSame('done', $done['type']);
            $this->assertSame([], $done['turn']['sources']);
        }
        Http::assertSentCount(4);
        foreach (Http::recorded() as [$request]) {
            $this->assertTrue($request['stream']);
            $this->assertSame([], json_decode($request['input'][0]['content'], true)['sumber']);
            foreach (['Laporan Pajak', 'PPN → Faktur', 'Input manual', 'Faktur baru', 'Proses dengan ChatGPT', 'Impor JSON', 'kontrak PPN', 'Impor SP2DK', 'X-1 · Peta risiko'] as $label) {
                $this->assertStringContainsString($label, $request['instructions']);
            }
            $this->assertStringNotContainsString('PT Coba Chat', $request['instructions']);
        }
    }

    public function test_guide_respects_hidden_tax_menu_and_review_still_works_without_case_sources(): void
    {
        $this->workspace->update(['hidden_menus' => ['tax-reports']]);
        $this->fake();
        $packet = ['scope' => 'auto', 'question' => 'Gimana cara input faktur pajak di sini?', 'version' => 0, 'conversation' => null];
        $preview = $this->postJson('/tax-chat/preview', $packet)->assertOk()->assertJsonCount(0, 'sources');
        $this->stream($packet + ['delivery' => 'review', 'confirmed' => true, 'search' => $preview->json('search'), 'fingerprint' => $preview->json('fingerprint')]);
        Http::assertSentCount(1);
        $instructions = Http::recorded()->first()[0]['instructions'];
        $this->assertStringContainsString('menu ini tidak tersedia', $instructions);
        $this->assertStringNotContainsString('Proses dengan ChatGPT', $instructions);
    }

    public function test_asking_for_guidance_and_real_project_data_keeps_the_search_path(): void
    {
        $this->fake(plans: [$this->plan('count')]);
        $this->stream(['delivery' => 'direct', 'version' => 0, 'scope' => 'auto', 'conversation' => null,
            'question' => 'Cara input faktur ke aplikasi ini dan berapa jumlah proyek saya?']);
        Http::assertSentCount(2);
        [$planner, $responder] = Http::recorded()->pluck(0)->all();
        $this->assertStringContainsString('petunjuk penggunaan Kisantra', $planner['instructions']);
        $this->assertSame(1, json_decode($responder['input'][0]['content'], true)['sumber']['S1']['jumlah_proyek']);
        $this->assertStringContainsString('PPN → Faktur', $responder['instructions']);
    }

    public function test_automatic_counts_use_filtered_sql_and_only_send_the_aggregate_to_the_answer_model(): void
    {
        $this->fake(plans: [$this->plan('count', ['keyword' => 'khusus', 'status' => 'open', 'tax_year' => 2023])]);
        $packet = ['scope' => 'auto', 'conversation' => null, 'version' => 0, 'delivery' => 'direct',
            'question' => 'Ada berapa project aktif PT Coba Chat untuk 2023?'];
        $answer = last($this->stream($packet));
        $this->assertSame('auto', $answer['chat']['scope']);
        $this->assertSame('/projects', $answer['turn']['sources']['S1']['url']);
        $this->assertSame([$this->project->id => $this->project->client_id], TaxConversation::find($answer['chat']['id'])->project_map);
        Http::assertSentCount(2);
        [$planner, $responder] = Http::recorded()->pluck(0)->all();
        $this->assertTrue($planner['tools'][0]['strict']);
        $this->assertFalse($planner['store']);
        $this->assertStringNotContainsString('PT Coba Chat', $planner['input']);
        $this->assertStringNotContainsString('Selisih DPP', $planner['input']);
        $data = json_decode($responder['input'][0]['content'], true);
        $this->assertSame(1, $data['sumber']['S1']['jumlah_proyek']);
        $this->assertSame(['jumlah_proyek', 'jumlah_per_status'], array_keys($data['sumber']['S1']));
    }

    public function test_project_names_stay_local_and_both_models_get_the_same_calendar_day(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 15)->setTime(0, 10));
        $this->project->forceFill(['due_date' => '2026-09-21'])->saveQuietly();
        $this->fake(plans: [$this->plan('list', ['status' => 'open'])]);
        $events = $this->stream(['scope' => 'auto', 'question' => 'Prioritas hari ini apa?',
            'delivery' => 'direct', 'version' => 0, 'conversation' => null]);
        $this->assertSame('Kasus khusus', $events[0]['sources']['S1']['label']);
        $this->assertSame('21 Sep 2026 · Lewat 85 hari', $events[0]['sources']['S1']['deadline']);
        $this->assertSame($events[0]['sources'], last($events)['turn']['sources']);
        $this->assertArrayNotHasKey('data', $events[0]['sources']['S1']);
        [$planner, $responder] = Http::recorded()->pluck(0)->all();
        foreach ([$planner['input'], $responder['input'][0]['content']] as $json) {
            $input = json_decode($json, true);
            $this->assertSame('2026-12-15', $input['tanggal_acuan']);
            $this->assertSame('Asia/Makassar', $input['zona_waktu']);
            $this->assertStringNotContainsString('Kasus khusus', $json);
        }
        $this->assertSame('Lewat 85 hari', $input['sumber']['S1']['status_tenggat']);
        $this->postJson('/tax-chat/preview', ['scope' => $this->scope, 'question' => 'Apa tenggat proyek?'])
            ->assertOk()->assertJsonPath('sources.S1.data.status_tenggat', 'Lewat 85 hari');
    }

    public function test_deadlines_use_calendar_days_and_separate_overdue_today_and_future_work(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 15)->setTime(23, 59));
        $this->project->forceFill(['due_date' => '2026-12-16'])->saveQuietly();
        $this->assertSame(1, $this->project->days_until_due);
        foreach ([
            ['2026-12-31', 'draft'], ['2026-11-22', 'analysis'], ['2026-10-30', 'in_progress'],
            ['2026-12-15', 'in_progress'], ['2026-12-22', 'analysis'], ['2026-12-23', 'analysis'],
            ['2026-12-14', 'completed'], ['2026-12-14', 'canceled'], ['2025-02-27', 'analysis'],
        ] as [$date, $status]) {
            Project::withoutEvents(fn () => Project::create(['name' => "Proyek $date", 'status' => $status,
                'client_id' => $this->project->client_id, 'department_id' => $this->workspace->department_id,
                'due_date' => $date, 'type' => 'single']));
        }
        $search = new ChatSearch(new ChatWorkspace($this->user), 'Urutan prioritas', null);
        $all = $search->execute($this->plan('list'))->data();
        $this->assertSame([
            'Lewat 656 hari', 'Lewat 46 hari', 'Lewat 23 hari', 'Proyek selesai atau ditutup', 'Proyek selesai atau ditutup',
            'Hari ini', '1 hari lagi', '7 hari lagi', '8 hari lagi', '16 hari lagi',
        ], array_column($all, 'status_tenggat'));
        foreach (['overdue' => 3, 'today' => 1, 'next7' => 2, 'upcoming' => 4] as $due => $count) {
            $this->assertSame($count, $search->execute($this->plan('count', compact('due')))->data()['S1']['jumlah_proyek']);
        }
    }

    public function test_department_totals_cover_all_permitted_projects_and_follow_up_reads_the_exact_checklist(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 15)->setTime(17, 5));
        $this->project->forceFill(['due_date' => '2026-12-15'])->saveQuietly();
        $client = Client::withoutEvents(fn () => Client::create(['name' => 'PT Niaga', 'status' => 'Active']));
        $first = Project::withoutEvents(fn () => Project::create(['name' => 'Lapor SPT Tahunan',
            'client_id' => $client->id, 'department_id' => $this->workspace->department_id, 'pic_id' => $this->user->id,
            'type' => 'single', 'status' => 'in_progress', 'due_date' => '2025-02-27']));
        $first->steps()->create(['name' => 'Persiapan', 'status' => 'completed', 'order' => 1]);
        $step = $first->steps()->create(['name' => 'Rekonsiliasi', 'status' => 'in_progress', 'order' => 2, 'description' => 'privat']);
        $step->tasks()->create(['title' => 'Periksa saldo PT Niaga', 'status' => 'blocked', 'description' => 'rahasia']);
        $step->requiredDocuments()->create(['name' => 'Neraca', 'is_required' => true]);
        for ($i = 0; $i < 12; $i++) {
            Project::withoutEvents(fn () => Project::create(['name' => $i === 0 ? 'Lapor SPT Tahunan' : "Kandidat $i",
                'client_id' => $this->project->client_id, 'department_id' => $this->workspace->department_id,
                'type' => 'single', 'status' => $i === 11 ? 'completed' : 'draft', 'due_date' => '2026-12-31']));
        }
        $this->fake(plans: [$this->plan('departments')]);
        $question = 'Departemen mana yang paling aktif?';
        $result = last($this->stream(['scope' => 'auto', 'conversation' => null, 'version' => 0, 'delivery' => 'direct', 'question' => $question]));
        $sources = $result['turn']['sources'];
        $this->assertSame('Lapor SPT Tahunan · PT Niaga', $sources['S1']['label']);
        $this->assertSame('department', $sources['S13']['kind']);
        $this->assertSame($this->workspace->department->name, $sources['S13']['label']);
        $this->assertCount(14, TaxConversation::find($result['chat']['id'])->project_map);
        $body = Http::recorded()->last()[0]['input'][0]['content'];
        $this->assertStringNotContainsString('PT Niaga', $body);
        $this->assertStringNotContainsString('Rekonsiliasi', $body);
        $summary = json_decode($body, true)['sumber']['S13']['rekap_departemen'];
        $this->assertSame(14, $summary['jumlah_proyek']);
        $this->assertSame(2, $summary['sedang_dikerjakan']);
        $this->assertSame(11, $summary['belum_mulai']);
        $this->assertSame(1, $summary['terbuka_lewat_tenggat']);
        $this->assertSame(1, $summary['terbuka_hari_ini']);
        $this->assertSame(11, $summary['terbuka_akan_datang']);
        $this->postJson('/tax-chat/preview', ['scope' => 'all', 'question' => $question])->assertOk()
            ->assertJsonPath('sources.S13.data.rekap_departemen.jumlah_proyek', 14);

        $detail = last($this->stream(['conversation' => $result['chat']['id'], 'delivery' => 'direct', 'version' => 1,
            'question' => 'coba jelasin yang S1']));
        $this->assertSame($sources['S1'], $detail['turn']['sources']['S1']);
        $input = last(Http::recorded()->last()[0]['input'])['content'];
        foreach (['privat', 'rahasia', 'PT Niaga', 'Lapor SPT Tahunan', 'Selisih DPP'] as $secret) {
            $this->assertStringNotContainsString($secret, $input);
        }
        $overview = json_decode($input, true)['sumber']['S1'];
        $this->assertSame([], $overview['lembar']);
        $this->assertSame('Lewat 656 hari', $overview['status_tenggat']);
        $progress = $overview['progres'];
        $this->assertTrue($progress['pengguna_adalah_pic']);
        $this->assertSame(50, $progress['persen_tahap_selesai']);
        $this->assertSame(['blocked' => 1], $progress['tugas_per_status']);
        $this->assertSame(1, $progress['dokumen_wajib_belum_disetujui']);
        $this->assertSame('Periksa saldo [klien]', $progress['rincian_tahap_terbuka'][0]['contoh_tugas_terbuka'][0]['tugas']);
        $this->assertSame('Neraca', $progress['rincian_tahap_terbuka'][0]['contoh_dokumen_wajib_terbuka'][0]['dokumen']);
    }

    public function test_ambiguous_search_can_be_narrowed_in_the_same_chat_without_reading_every_sheet(): void
    {
        $other = Project::withoutEvents(fn () => Project::create(['name' => 'Kasus kedua', 'status' => 'analysis',
            'client_id' => $this->project->client_id, 'department_id' => $this->workspace->department_id, 'due_date' => now()->addMonth(), 'type' => 'single']));
        WorkingPaperSetup::initialize($other, 'X', 2023, $this->user->id);
        $this->fake(plans: [
            $this->plan('detail', ['keyword' => 'Kasus']),
        ]);
        $done = last($this->stream(['scope' => 'auto', 'question' => 'Cek kasus PT Coba Chat.',
            'delivery' => 'direct', 'conversation' => null, 'version' => 0]));
        $this->assertCount(2, $done['turn']['sources']);
        $this->assertSame('/projects/'.$other->id.'#ringkasan', $done['turn']['sources']['S2']['url']);
        $first = Http::recorded()->last()[0]['input'][0]['content'];
        $this->assertTrue(json_decode($first, true)['sumber']['S1']['hasil_pencarian']['perlu_pilihan']);
        $this->assertStringNotContainsString('Selisih DPP', $first);
        $this->assertStringNotContainsString('Kasus kedua', $first);
        $next = ['delivery' => 'direct', 'conversation' => $done['chat']['id']];
        $result = last($this->stream($next + ['question' => 'S2, cek X-1.', 'version' => 1]));
        $this->assertSame('/projects/'.$other->id.'?lembar=X#kertas-kerja', $result['turn']['sources']['S2']['url']);
        $this->assertSame(['S2'], array_keys(json_decode(last(Http::recorded()->last()[0]['input'])['content'], true)['sumber']));
        $this->stream($next + ['question' => 'Ringkas jawaban tadi', 'version' => 2]);
        $this->assertSame([], json_decode(last(Http::recorded()->last()[0]['input'])['content'], true)['sumber']);
        $this->assertCount(2, TaxConversation::find($done['chat']['id'])->project_map);
        $other->deleteQuietly();
        $this->getJson('/tax-chat/sessions/'.$done['chat']['id'])->assertNotFound();
    }

    public function test_project_reference_still_names_the_overview_when_there_are_multiple_sheets(): void
    {
        Project::withoutEvents(fn () => Project::create(['name' => 'Proyek lebih awal', 'status' => 'analysis',
            'client_id' => $this->project->client_id, 'department_id' => $this->workspace->department_id,
            'type' => 'single', 'due_date' => today()->subDay()]));
        $this->fake(plans: [$this->plan('list')]);
        $list = last($this->stream(['scope' => 'auto', 'conversation' => null, 'version' => 0,
            'delivery' => 'direct', 'question' => 'Daftar proyek']));
        $events = $this->stream(['conversation' => $list['chat']['id'], 'version' => 1,
            'delivery' => 'direct', 'question' => 'Jelaskan S2 lebih rinci']);
        $this->assertSame($list['turn']['sources']['S2'], $events[0]['sources']['S2']);
        $this->assertStringContainsString('?lembar=', $events[0]['sources']['S1']['url']);
        $input = json_decode(last(Http::recorded()->last()[0]['input'])['content'], true);
        $this->assertSame(0, $input['sumber']['S2']['progres']['jumlah_tahap']);
        $this->assertNull($input['sumber']['S2']['progres']['persen_tahap_selesai']);
        Http::assertSentCount(3);
    }

    public function test_search_does_not_execute_sql_or_accept_an_arbitrary_operation_from_model_or_browser(): void
    {
        $this->fake(plans: [$this->plan('delete'), $this->plan('list', ['sql' => 'not a filter'])]);
        $request = ['question' => 'Ubah proyek', 'scope' => 'auto', 'delivery' => 'direct', 'conversation' => null, 'version' => 0];
        $this->postJson('/tax-chat/stream', $request + ['search' => 'sql'])->assertUnprocessable();
        $this->postJson('/tax-chat/stream', $request)->assertStatus(503);
        $this->postJson('/tax-chat/stream', $request)->assertStatus(503);
        Http::assertSentCount(2);
        $this->assertDatabaseHas('projects', ['id' => $this->project->id, 'name' => 'Kasus khusus']);
        $this->assertDatabaseMissing('tax_conversations', ['user_id' => $this->user->id]);
    }

    public function test_auto_review_is_bound_to_the_question_and_rechecks_the_selected_rows(): void
    {
        $this->fake(plans: [$this->plan('detail', ['keyword' => 'kasus', 'sheet' => 'A'])]);
        $packet = ['scope' => 'auto', 'question' => 'Periksa Kasus khusus A-1', 'conversation' => null, 'version' => 0];
        $preview = $this->postJson('/tax-chat/preview', $packet)->assertOk()->assertJsonCount(1, 'sources')
            ->assertSee('Selisih DPP')->assertDontSee('Rahasia manajer');
        $packet += ['confirmed' => true, 'delivery' => 'review', 'search' => $preview->json('search'),
            'fingerprint' => $preview->json('fingerprint')];
        $this->postJson('/tax-chat/stream', ['question' => 'Cek data lain'] + $packet)->assertConflict();
        $this->postJson('/tax-chat/stream', ['search' => 'invalid'] + $packet)->assertConflict();
        $this->issue->update(['title' => 'Data diubah']);
        $this->postJson('/tax-chat/stream', $packet)->assertConflict();
        $this->issue->update(['title' => 'Selisih DPP']);
        $this->assertSame('done', last($this->stream($packet))['type']);
        Http::assertSentCount(2);
    }

    public function test_search_only_reads_authorized_projects_even_if_a_specific_id_is_requested(): void
    {
        $staff = User::factory()->create();
        $this->enterFixtureWorkspace($staff);
        $permission = Permission::findOrCreate('tax-chat.*', 'web');
        $permission->forceFill(['http_path' => 'tax-chat*,projects/*'])->save();
        $staff->givePermissionTo($permission);
        $this->actingAs($staff->fresh());
        $this->fake(plans: [$this->plan('detail', ['project_id' => $this->project->id, 'sheet' => 'A'])]);
        $this->postJson('/tax-chat/preview', ['scope' => 'auto', 'question' => 'Cek Kasus khusus'])->assertOk()
            ->assertJsonPath('sources.S1.data.jumlah_proyek', 0)->assertDontSee('Selisih DPP');
        Http::assertSentCount(1);
    }

    public function test_search_executes_only_selects_and_honours_due_dates_sheet_year_and_limits(): void
    {
        $this->project->forceFill(['due_date' => today()->addDay()])->saveQuietly();
        for ($i = 0; $i < 13; $i++) {
            Project::withoutEvents(fn () => Project::create(['name' => "Arsip demo $i", 'status' => 'analysis',
                'client_id' => $this->project->client_id, 'department_id' => $this->workspace->department_id, 'due_date' => now()->addMonth(), 'type' => 'single']));
        }
        $search = new ChatSearch(new ChatWorkspace($this->user), 'Proyek PT Coba Chat', null);
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $projects = $search->execute($this->plan('list'))->preview();
            $this->assertCount(ChatSearch::LIMIT, $projects);
            $this->assertSame(14, $projects['S1']['data']['hasil_pencarian']['ditemukan']);
            $this->assertSame(1, $search->execute($this->plan('count', ['due' => 'next7']))->data()['S1']['jumlah_proyek']);
            $this->assertSame(0, $search->execute($this->plan('count', ['due' => 'overdue']))->data()['S1']['jumlah_proyek']);
            $this->assertSame(0, $search->execute($this->plan('count', ['tax_year' => 2024]))->data()['S1']['jumlah_proyek']);
            $risk = $search->execute($this->plan('risks', ['sheet' => 'X', 'tax_year' => 2023]))->data();
            $this->assertSame('1234.00', $risk['S1']['X-1']['exposure']);
            foreach (DB::getQueryLog() as $query) {
                $this->assertStringStartsWith('select ', strtolower($query['query']));
            }
        } finally {
            DB::disableQueryLog();
        }
    }

    public function test_stale_or_unconfirmed_sources_fail_before_any_external_request(): void
    {
        $packet = $this->packet();
        $this->postJson('/tax-chat/stream', ['confirmed' => false] + $packet)->assertUnprocessable();
        $this->issue->update(['title' => 'Urusan baru']);
        $this->postJson('/tax-chat/stream', $packet)->assertStatus(409);
        $this->postJson('/tax-chat/preview', ['scope' => 'project:99999999'])->assertForbidden();
        $this->postJson('/tax-chat/preview', ['scope' => 'sheet:'.$this->project->id.':Q'])->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_failed_or_truncated_streams_do_not_create_a_completed_turn(): void
    {
        $this->fake('response.incomplete');
        $events = $this->stream($this->packet('general'));
        $this->assertSame('error', last($events)['type']);
        $this->assertFalse(TaxConversation::where('user_id', $this->user->id)->exists());
    }

    public function test_history_management_and_context_boundaries(): void
    {
        $this->fake();
        $done = last($this->stream($this->packet()));
        $id = $done['chat']['id'];
        $url = '/tax-chat/sessions/'.$id;
        $this->patchJson($url, ['title' => 'Diskusi', 'pinned' => true, 'scope' => 'general'])->assertOk()
            ->assertJsonPath('scope', $this->scope)->assertJsonPath('pinned', true)->assertJsonPath('title', 'Diskusi');
        $this->postJson('/tax-chat/stream', ['conversation' => $id, 'version' => 1] + $this->packet('general'))->assertForbidden();
        $this->patchJson($url, ['archived' => true])->assertOk()->assertJsonPath('archived', true);
        $this->postJson('/tax-chat/stream', ['conversation' => $id, 'version' => 1] + $this->packet())->assertForbidden();
        $this->patchJson($url, ['archived' => false])->assertOk();
        $this->deleteJson($url)->assertOk();
        $this->assertDatabaseMissing('tax_chat_turns', ['conversation_id' => $id]);
        $this->getJson($url)->assertNotFound();
        Http::assertSentCount(1);
    }

    public function test_conversations_are_private_even_for_another_admin_in_the_same_workspace(): void
    {
        $this->fake();
        $id = last($this->stream($this->packet()))['chat']['id'];
        $other = User::factory()->create();
        $other->assignRole('super-admin');
        $this->enterFixtureWorkspace($other);
        $this->actingAs($other);
        $this->getJson('/tax-chat/sessions')->assertOk()->assertDontSee($id);
        $this->getJson('/tax-chat/sessions/'.$id)->assertNotFound();
        $this->patchJson('/tax-chat/sessions/'.$id, ['title' => 'Timpa'])->assertNotFound();
        $this->deleteJson('/tax-chat/sessions/'.$id)->assertNotFound();
        $this->withHeader('X-Chat-Workspace', '999999')->getJson('/tax-chat/sessions')->assertStatus(409);
    }

    public function test_portfolio_history_is_hidden_after_losing_access_to_a_source_project(): void
    {
        $this->fake();
        $id = last($this->stream($this->packet('all')))['chat']['id'];
        $this->project->client->update(['status' => 'Inactive']);
        $this->getJson('/tax-chat/sessions')->assertOk()->assertDontSee($id);
        $this->getJson('/tax-chat/sessions/'.$id)->assertNotFound();
    }

    public function test_permission_and_feature_flag_are_enforced_on_every_endpoint(): void
    {
        $staff = User::factory()->create();
        $this->enterFixtureWorkspace($staff);
        $this->actingAs($staff);
        $this->getJson('/tax-chat/sessions')->assertForbidden();
        $permission = Permission::findOrCreate('tax-chat.*', 'web');
        $permission->forceFill(['http_path' => 'tax-chat*'])->save();
        $staff->givePermissionTo($permission);
        $this->actingAs($staff->fresh());
        $this->getJson('/tax-chat/sessions')->assertOk()->assertJsonMissingPath('scopes.'.$this->scope);
        $this->postJson('/tax-chat/preview', ['scope' => $this->scope])->assertForbidden();
        config(['services.openai.working_papers' => false]);
        $this->getJson('/tax-chat/sessions')->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_an_unlisted_sheet_is_excluded_and_a_submitted_source_uses_its_snapshot(): void
    {
        $a = $this->project->workingPapers()->where('index_code', 'A-1')->sole();
        $a->revisions()->create(['revision_number' => 1, 'submitted_by' => $this->user->id, 'submitted_at' => now(),
            'snapshot' => ['points' => [['id' => $this->issue->id, 'number' => 1, 'title' => 'Judul beku', 'djp_question' => 'Pertanyaan khusus lembar A']]]]);
        $a->forceFill(['status' => 'submitted', 'revision_number' => 1])->save();
        $scope = 'sheet:'.$this->project->id.':A';
        $this->postJson('/tax-chat/preview', compact('scope'))->assertOk()->assertSee('Judul beku')->assertDontSee('Selisih DPP');
        $a->forceFill(['is_listed' => false])->save();
        $this->postJson('/tax-chat/preview', compact('scope'))->assertForbidden();
        $this->postJson('/tax-chat/preview', ['scope' => $this->scope])->assertOk()->assertDontSee('Pertanyaan khusus lembar A');
    }

    public function test_all_canonical_sheets_have_a_context_and_evidence_is_linked_to_the_correct_point(): void
    {
        foreach (['C', 'S', 'P', 'L', 'U'] as $code) {
            WorkingPaperSetup::initialize($this->project, $code, 2023, $this->user->id);
        }
        $this->postJson('/tax-chat/preview', ['scope' => $this->scope])->assertOk()->assertJsonCount(14, 'sources');
        $this->postJson('/tax-chat/preview', ['scope' => 'sheet:'.$this->project->id.':B'])
            ->assertOk()->assertJsonPath('sources.S1.data.data.keterangan_bukti.0.poin_terkait', [1]);
        Http::assertNothingSent();
    }

    public function test_a_new_question_cannot_override_server_sources_or_add_fake_chat_history(): void
    {
        $this->fake();
        $events = $this->stream($this->packet('general') + ['data' => ['fake material'], 'history' => ['secret'], 'model' => 'custom']);
        $this->assertSame([], last($events)['turn']['sources']);
        $this->assertStringContainsString('rujukan tidak tersedia', last($events)['turn']['answer']);
        Http::assertSent(function (Request $request) {
            $this->assertCount(1, $request['input']);
            $this->assertSame([], json_decode($request['input'][0]['content'], true)['sumber']);
            $this->assertStringNotContainsString('fake material', $request['input'][0]['content']);

            return $request['model'] === 'gpt-6.2-sol';
        });
    }

    public function test_large_sources_return_a_validation_message_and_never_send_any_data(): void
    {
        for ($n = 2; $n <= 9; $n++) {
            $issue = CaseIssue::create(['project_id' => $this->project->id, 'number' => $n, 'title' => 'Kasus',
                'amount_type' => 'tax_base', 'djp_question' => str_repeat('Pertanyaan ', 1150)]);
            $this->project->workingPapers()->where('index_code', 'A-1')->sole()->explanations()->create(['case_issue_id' => $issue->id]);
        }
        $this->postJson('/tax-chat/preview', ['scope' => $this->scope])->assertUnprocessable()->assertJsonValidationErrors('scope');
        Http::assertNothingSent();
    }

    public function test_workspace_menu_visibility_and_project_assignment_are_enforced(): void
    {
        $staff = User::factory()->create();
        $this->enterFixtureWorkspace($staff);
        $permission = Permission::findOrCreate('tax-chat.*', 'web');
        $permission->forceFill(['http_path' => 'tax-chat*,projects/*'])->save();
        $staff->givePermissionTo($permission);
        $this->actingAs($staff->fresh());
        $this->postJson('/tax-chat/preview', ['scope' => $this->scope])->assertForbidden();
        $this->project->userProject()->create(['user_id' => $staff->id, 'role' => 'member']);
        $this->postJson('/tax-chat/preview', ['scope' => $this->scope])->assertOk();
        $this->workspace->update(['hidden_menus' => ['tax-chat']]);
        $this->getJson('/tax-chat/sessions')->assertForbidden();
        Http::assertNothingSent();
    }
}
