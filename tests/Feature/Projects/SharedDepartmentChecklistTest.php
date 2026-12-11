<?php

namespace Tests\Feature\Projects;

use App\Services\DepartmentChecklist\SharedChecklist;
use Illuminate\Support\Facades\File;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Table;
use Tests\TestCase;

class SharedDepartmentChecklistTest extends TestCase
{
    private string $token;
    private string $source;

    protected function setUp(): void
    {
        parent::setUp();
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Checklist');
        $sheet->setCellValue('B9', 'SOP Pelaporan');
        $sheet->fromArray([
            ['Nama proyek', 'Departemen', 'Klien', 'Departemen di server', 'Status proyek', 'Jatuh tempo', 'ID proyek'],
            ['Laporan tahunan', 'Belum dipilih', 'Klien contoh', 'Legal', 'Draft', 46000, '23'],
        ], null, 'B10');
        $sheet->addTable(new Table('B10:H11', 'Daftar'));
        $this->source = tempnam(sys_get_temp_dir(), 'pengujian-checklist-');
        IOFactory::createWriter($book, 'Xlsx')->save($this->source);
        $this->token = app(SharedChecklist::class)->create($this->source);
    }

    protected function tearDown(): void
    {
        if (isset($this->token)) {
            File::deleteDirectory(storage_path('app/private/checklist-departemen/'.hash('sha256', $this->token)));
        }
        if (isset($this->source)) {
            File::delete($this->source);
        }
        parent::tearDown();
    }

    public function test_guest_can_review_and_export_the_shared_choices(): void
    {
        $url = route('shared-checklist.show', $this->token);
        $this->get($url)->assertOk()->assertSee('Klien contoh')->assertSee('SOP Pelaporan');
        $this->patchJson($url.'/proyek/23', ['choice' => 'Tax Audit', 'version' => 0])
            ->assertOk()->assertJson(['version' => 1, 'conflict' => false]);
        $this->patchJson($url.'/proyek/23', ['choice' => 'Tax Audit', 'version' => 0])
            ->assertOk()->assertJson(['version' => 1]);
        $this->patchJson($url.'/proyek/23', ['choice' => 'Tax Compliance', 'version' => 0])
            ->assertConflict()->assertJson(['choice' => 'Tax Audit', 'conflict' => true]);
        $this->get($url)->assertOk()->assertSee('data-choice="Tax Audit"', false);
        $download = $this->get($url.'/ekspor')->assertDownload('Checklist Klien Aktif per SOP.xlsx');
        $file = $download->baseResponse->getFile()->getPathname();
        try {
            $sheet = IOFactory::load($file)->getActiveSheet();
            $this->assertSame('Tax Audit', $sheet->getCell('C11')->getFormattedValue());
            $this->assertSame('Legal', $sheet->getCell('E11')->getValue());
        } finally {
            File::delete($file);
        }
        $this->patchJson($url.'/proyek/23', ['choice' => 'Belum dipilih', 'version' => 1])
            ->assertOk()->assertJson(['version' => 2]);
    }

    public function test_only_checklist_projects_and_departments_are_editable(): void
    {
        $url = route('shared-checklist.show', $this->token);
        $this->patchJson($url.'/proyek/23', ['choice' => 'Legal', 'version' => 0])->assertUnprocessable();
        $this->patchJson($url.'/proyek/24', ['choice' => 'Tax Audit', 'version' => 0])->assertNotFound();
        $other = route('shared-checklist.show', str_repeat('a', 48));
        $this->get($other)->assertNotFound()->assertDontSee('Klien contoh');
        $this->get($other.'/ekspor')->assertNotFound();
        $this->patchJson($other.'/proyek/23', ['choice' => 'Tax Audit', 'version' => 0])->assertNotFound();
    }
}
