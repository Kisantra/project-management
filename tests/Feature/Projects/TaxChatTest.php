<?php

declare(strict_types=1);

namespace Tests\Feature\Projects;

use App\Filament\Pages\TaxChat;
use App\Models\CaseEvidence;
use App\Models\CaseIssue;
use App\Models\Client;
use App\Models\Project;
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

    private function fake(string $end = 'response.completed', array $plans = []): void
    {
        $sse = 'event: response.created'."\n".'data: {"type":"response.created"}'."\n\n";
        foreach (['Catatan ', 'retur [S1].'] as $token) {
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
