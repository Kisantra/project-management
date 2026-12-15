<?php

declare(strict_types=1);

namespace Tests\Feature\TaxReport;

use App\Livewire\TaxReport\Ppn\BulkInvoiceAIImport;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\TaxReport;
use App\Models\User;
use App\Services\InvoiceAIService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

final class InvoiceAIImportTest extends TestCase
{
    use DatabaseTransactions;

    private TaxReport $report;

    private const ENDPOINT = 'https://api.openai.com/v1/responses';

    private const PDF = "%PDF-1.4\n% SIMULASI\n%%EOF";

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['broadcasting.default' => 'null', 'services.openai.key' => 'testing', 'services.openai.model' => 'gpt-6.2-sol']);
        Storage::fake('local');
        Storage::fake('public');
        $this->actingAs(User::factory()->create());
        $client = Client::forceCreate(['name' => 'CV. KLIEN INTERNAL', 'NPWP' => '01.234.567.8-901.000', 'ppn_contract' => true]);
        $this->report = TaxReport::forceCreate(['client_id' => $client->id, 'month' => 'December', 'year' => 2026]);
    }

    private function response(array $overrides = []): array
    {
        $data = $overrides + [
            'status' => 'ok', 'invoice_number' => '040.000-26.00001234', 'invoice_date' => '2026-12-15',
            'pengusaha_kena_pajak' => ['nama' => 'PT Penjual Simulasi', 'npwp' => '02.345.678.9-012.000'],
            'pembeli' => ['nama' => 'Nama Cetak Lain', 'npwp' => '0012345678901000'],
            'dpp' => 11000000, 'ppn' => 1320000,
        ];

        return ['status' => 'completed', 'output' => [
            ['type' => 'reasoning'],
            ['type' => 'message', 'content' => [['type' => 'output_text', 'text' => json_encode($data, JSON_THROW_ON_ERROR)]]],
        ]];
    }

    public function test_pdf_uses_only_openai_and_the_staff_member_reviews_before_saving(): void
    {
        Http::fake([self::ENDPOINT => Http::response($this->response())]);
        $component = Livewire::test(BulkInvoiceAIImport::class, ['taxReportId' => $this->report->id])
            ->assertSee('dikirim ke OpenAI')
            ->set('uploadedFiles', [UploadedFile::fake()->createWithContent('dokumen-privat.pdf', self::PDF)])
            ->assertSee('Proses dengan ChatGPT');
        Http::assertNothingSent();
        $component->call('processAll')->assertSet('step', 'review')
            ->assertSet('items.0.status', 'completed')->assertSet('items.0.selected', true)
            ->assertSet('items.0.form.invoice_number', '040.000-26.00001234')
            ->assertSet('items.0.form.invoice_date', '2026-12-15')
            ->assertSet('items.0.form.type', 'Faktur Masuk')
            ->assertSet('items.0.form.npwp', '02.345.678.9-012.000')
            ->assertSet('items.0.form.company_name', 'PT Penjual Simulasi')
            ->assertSet('items.0.form.ppn_percentage', '12')
            ->assertSet('items.0.form.dpp_nilai_lainnya', 11000000)
            ->assertSet('items.0.form.ppn', 1320000);
        Http::assertSentCount(1);
        Http::assertSent(function (Request $request) {
            $this->assertSame(self::ENDPOINT, $request->url());
            $this->assertTrue($request->hasHeader('Authorization', 'Bearer testing'));
            $this->assertSame('gpt-6.2-sol', $request['model']);
            $this->assertFalse($request['store']);
            $this->assertTrue($request['text']['format']['strict']);
            $this->assertSame('json_schema', $request['text']['format']['type']);
            $content = $request['input'][0]['content'][0];
            $this->assertSame('input_file', $content['type']);
            $this->assertSame('faktur.pdf', $content['filename']);
            $this->assertSame('data:application/pdf;base64,'.base64_encode(self::PDF), $content['file_data']);
            foreach (['KLIEN INTERNAL', 'dokumen-privat', '01.234.567.8-901.000'] as $private) {
                $this->assertStringNotContainsString($private, $request->body());
            }

            return true;
        });
        $this->assertFalse(Invoice::where('tax_report_id', $this->report->id)->exists());
        $component->call('updateField', 0, 'company_name', 'PT Koreksi')->call('saveAll')
            ->assertSet('items.0.status', 'saved')->assertDispatched('faktur-bulk-saved');
        $invoice = Invoice::where('tax_report_id', $this->report->id)->sole();
        $this->assertSame('PT Koreksi', $invoice->company_name);
        Storage::disk('public')->assertExists($invoice->file_path);
    }

    public function test_a_failed_document_does_not_affect_an_image_or_expose_provider_details_and_can_be_retried(): void
    {
        $sale = $this->response([
            'invoice_number' => '01000026000098765',
            'pengusaha_kena_pajak' => ['nama' => 'Klien Internal', 'npwp' => null],
            'pembeli' => ['nama' => 'PT Pembeli', 'npwp' => '03.456.789.0-123.000'],
            'dpp' => 1000000, 'ppn' => 110000,
        ]);
        Http::fake([self::ENDPOINT => Http::sequence()->push($sale)->push('PRIVATE RESPONSE', 429)->push($this->response())]);
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+X2ZkAAAAASUVORK5CYII=');
        $component = Livewire::test(BulkInvoiceAIImport::class, ['taxReportId' => $this->report->id])
            ->set('uploadedFiles', [
                UploadedFile::fake()->createWithContent('uji.png', $png),
                UploadedFile::fake()->createWithContent('uji.pdf', self::PDF),
            ])->call('processAll')
            ->assertSet('items.0.status', 'completed')->assertSet('items.0.form.type', 'Faktur Keluaran')
            ->assertSet('items.0.form.company_name', 'PT Pembeli')->assertSet('items.0.form.ppn_percentage', '11')
            ->assertSet('items.1.status', 'error')->assertSee('Batas penggunaan OpenAI')->assertDontSee('PRIVATE RESPONSE');
        Http::assertSentCount(2);
        $input = Http::recorded()->first()[0]['input'][0]['content'][0];
        $this->assertSame('input_image', $input['type']);
        $this->assertSame('data:image/png;base64,'.base64_encode($png), $input['image_url']);
        $component->call('processItem', 1)->assertSet('items.1.status', 'completed')->assertSet('items.1.error', null);
        Http::assertSentCount(3);
    }

    public function test_ambiguous_or_incomplete_extractions_do_not_silently_create_values(): void
    {
        $sequence = Http::sequence();
        $invalid = [
            ['status' => 'beberapa_faktur'], ['status' => 'dibatalkan'], ['status' => 'bukan_faktur'],
            ['invoice_date' => '2026-02-31'], ['dpp' => null], ['ppn' => null],
            ['pembeli' => ['nama' => 'Klien Internal', 'npwp' => '09.999.999.9-999.999']],
            ['pengusaha_kena_pajak' => ['nama' => 'Klien Internal', 'npwp' => null]],
        ];
        foreach ($invalid as $data) {
            $sequence->push($this->response($data));
        }
        $sequence->push(['status' => 'incomplete'])->push(['status' => 'completed', 'output' => []]);
        Http::fake([self::ENDPOINT => $sequence]);
        $service = app(InvoiceAIService::class);
        $file = UploadedFile::fake()->createWithContent('uji.pdf', self::PDF);
        for ($i = 0; $i < count($invalid) + 2; $i++) {
            $result = $service->processInvoice($file, 'Klien Internal', '01.234.567.8-901.000');
            $this->assertFalse($result['success']);
            $this->assertArrayNotHasKey('data', $result);
        }
        Http::assertSentCount(count($invalid) + 2);
    }

    public function test_mismatched_ppn_is_visible_and_not_preselected(): void
    {
        Http::fake([self::ENDPOINT => Http::response($this->response(['dpp' => 1000000, 'ppn' => 0]))]);
        Livewire::test(BulkInvoiceAIImport::class, ['taxReportId' => $this->report->id])
            ->set('uploadedFiles', [UploadedFile::fake()->createWithContent('uji.pdf', self::PDF)])
            ->call('processAll')->assertSet('items.0.selected', false)->assertSee('ChatGPT membaca PPN Rp0')
            ->assertSee('Hasil hitung aplikasi Rp110.000')->call('saveAll');
        $this->assertFalse(Invoice::where('tax_report_id', $this->report->id)->exists());
    }

    public function test_an_inactive_ppn_contract_prevents_sending_documents(): void
    {
        Http::fake();
        $this->report->client->forceFill(['ppn_contract' => false])->save();
        Livewire::test(BulkInvoiceAIImport::class, ['taxReportId' => $this->report->id])
            ->set('uploadedFiles', [UploadedFile::fake()->createWithContent('uji.pdf', self::PDF)])
            ->call('processAll')->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_another_upload_with_the_same_name_does_not_reuse_extracted_data(): void
    {
        Http::fake([self::ENDPOINT => Http::response($this->response())]);
        Livewire::test(BulkInvoiceAIImport::class, ['taxReportId' => $this->report->id])
            ->set('uploadedFiles', [UploadedFile::fake()->createWithContent('uji.pdf', self::PDF)])
            ->call('processAll')->assertSet('items.0.status', 'completed')
            ->call('goBackToUpload')
            ->set('uploadedFiles', [UploadedFile::fake()->createWithContent('uji.pdf', self::PDF."\n% 2")])
            ->assertSet('items.0.status', 'idle')->assertSet('items.0.form.invoice_number', '')
            ->assertSet('items.0.document_ppn', null);
        Http::assertSentCount(1);
    }

    public function test_invalid_uploads_and_missing_configuration_never_send_files(): void
    {
        Http::fake();
        $service = app(InvoiceAIService::class);
        foreach ([
            UploadedFile::fake()->createWithContent('salah.pdf', 'ini teks'),
            UploadedFile::fake()->create('besar.pdf', 10241, 'application/pdf'),
        ] as $file) {
            $this->assertFalse($service->processInvoice($file, 'Klien Internal')['success']);
        }
        config(['services.openai.key' => null]);
        $result = $service->processInvoice(UploadedFile::fake()->createWithContent('uji.pdf', self::PDF), 'Klien Internal');
        $this->assertFalse($result['success']);
        $this->assertStringContainsString('belum dikonfigurasi', $result['error']);
        Http::assertNothingSent();
    }
}
