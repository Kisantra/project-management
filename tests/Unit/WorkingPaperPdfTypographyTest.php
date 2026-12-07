<?php

namespace Tests\Unit;

use App\Exports\WorkingPapers\WorkingPaperPdf;
use App\Models\WorkingPaper;
use Dompdf\FrameDecorator\Text;
use Tests\TestCase;

class WorkingPaperPdfTypographyTest extends TestCase
{
    public function test_words_and_amounts_stay_whole_and_within_the_printed_table(): void
    {
        $columns = ['month' => 'Masa', 'assignee' => 'Pelaksana', 'amount_a' => 'Menurut pembukuan',
            'amount_b' => 'Menurut pembanding', 'difference' => 'Selisih', 'note' => 'Keterangan'];
        $row = ['assignee' => 'Penanggungjawab', 'amount_a' => '123456789012345.67',
            'amount_b' => '234567890123456.78', 'difference' => '-111111101111111.11', 'note' => 'Catatan untuk penelaahan akhir'];
        $pdf = WorkingPaperPdf::document([[
            'definition' => WorkingPaper::SHEETS['E'], 'project' => 'Proyek uji', 'client' => null,
            'year' => 2026, 'revision' => 1, 'status' => 'Draf', 'preparer' => null,
            'sections' => [['title' => 'Ekualisasi per masa', 'layout' => 'table', 'columns' => $columns,
                'rows' => [['month' => 9] + $row, ['month' => 12] + $row]]],
        ]]);

        $lines = [];
        $rightEdges = [];
        $pdf->getDomPDF()->setCallbacks([['event' => 'end_frame', 'f' => static function ($frame) use (&$lines, &$rightEdges) {
            if ($frame instanceof Text) {
                $lines[] = trim($frame->get_text());
                $rightEdges[] = $frame->get_position('x') + $frame->get_margin_width();
            }
        }]]);
        $pdf->render();

        $bytes = $pdf->output();
        $this->assertStringContainsString('+ArialMT', $bytes);
        $this->assertStringContainsString('+Arial-BoldMT', $bytes);
        foreach (['September', 'Desember', 'Pelaksana', 'Penanggungjawab', 'Rp 123.456.789.012.345,67'] as $value) {
            $this->assertContains($value, $lines);
        }
        // A4, less the 18 mm right margin, allowing one point for rounding.
        $this->assertLessThan(546, max($rightEdges));
    }
}
