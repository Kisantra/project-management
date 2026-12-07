<?php

namespace App\Exports\WorkingPapers;

use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as Document;
use DOMElement;

final class WorkingPaperPdf
{
    public static function document(array $sheets): Document
    {
        $pdf = Pdf::setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isFontSubsettingEnabled' => true]);
        $metrics = $pdf->getDomPDF()->getFontMetrics();
        foreach ([
            ['arial.ttf', 400, 'normal'],
            ['arialbd.ttf', 700, 'normal'],
            ['ariali.ttf', 400, 'italic'],
        ] as [$file, $weight, $style]) {
            $registered = $metrics->registerFont(['family' => PdfPaperLayout::FONT_FAMILY, 'weight' => $weight, 'style' => $style], resource_path('fonts/'.$file));
            if (! $registered) {
                throw new \RuntimeException('Gagal memuat font PDF '.$file);
            }
        }
        $layout = new PdfPaperLayout($metrics);
        $pdf->loadView('pdf.working-papers', compact('sheets', 'layout'))->setPaper('a4');

        $starts = [];
        $current = '';
        $pdf->getDomPDF()->setCallbacks([
            ['event' => 'begin_frame', 'f' => static function ($frame, $canvas) use (&$starts) {
                $node = $frame->get_node();
                if ($node instanceof DOMElement && $node->hasAttribute('data-sheet-footer')) {
                    $starts[$canvas->get_page_number()] = $node->getAttribute('data-sheet-footer');
                }
            }],
            ['event' => 'end_document', 'f' => static function ($page, $total, $canvas, $metrics) use (&$starts, &$current) {
                $current = $starts[$page] ?? $current;
                $font = $metrics->getFont(PdfPaperLayout::FONT_FAMILY);
                $ink = [.27, .27, .27];
                $pageLabel = "Halaman {$page} dari {$total}";
                $right = $canvas->get_width() - 51 - $canvas->get_text_width($pageLabel, $font, 9);
                $canvas->text(51, 750, $current, $font, 9, $ink);
                $canvas->text($right, 750, $pageLabel, $font, 9, $ink);
            }],
        ]);

        return $pdf;
    }
}
