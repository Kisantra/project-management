<?php

namespace App\Services\DepartmentChecklist;

use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;
use ZipArchive;

/** Update the checked cells in the original Excel template, retaining its tables and dropdowns. */
class ChecklistWorkbook
{
    private const SHEET_NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    public function export(string $template, array $rows): string
    {
        $path = tempnam(sys_get_temp_dir(), 'checklist-');
        $zip = new ZipArchive;
        try {
            if (! copy($template, $path) || $zip->open($path) !== true) {
                throw new RuntimeException('Template Excel tidak dapat dibuka.');
            }
            try {
                // The publisher validates this single-sheet template on import.
                $part = null;
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $name = $zip->getNameIndex($i);
                    if (preg_match('~^xl/worksheets/[^/]+\.xml$~', $name)) {
                        $part = $name;
                        break;
                    }
                }
                $doc = new DOMDocument;
                $xml = $part === null ? false : $zip->getFromName($part);
                if ($xml === false || ! $doc->loadXML($xml, LIBXML_NONET)) {
                    throw new RuntimeException('Sheet Checklist tidak ditemukan.');
                }
                $xpath = new DOMXPath($doc);
                $xpath->registerNamespace('s', self::SHEET_NS);
                $cells = [];
                foreach ($xpath->query('//s:sheetData/s:row/s:c') as $cell) {
                    $cells[$cell->getAttribute('r')] = $cell;
                }

                $counts = array_fill_keys(SharedChecklist::OPTIONS, 0);
                foreach ($rows as $row) {
                    $choice = $row['choice'];
                    $counts[$choice]++;
                    $cell = $cells['C'.$row['row']];
                    $cell->setAttribute('t', 'inlineStr');
                    while ($cell->firstChild) {
                        $cell->removeChild($cell->firstChild);
                    }
                    $inline = $cell->appendChild($doc->createElementNS(self::SHEET_NS, 'is'));
                    $inline->appendChild($doc->createElementNS(self::SHEET_NS, 't', $choice));
                }
                foreach (array_combine(['B6', 'C6', 'D6', 'E6'], [count($rows), ...array_values($counts)]) as $address => $count) {
                    $cell = $cells[$address] ?? null;
                    if ($cell instanceof DOMElement && $cell->getElementsByTagNameNS(self::SHEET_NS, 'f')->length) {
                        $value = $cell->getElementsByTagNameNS(self::SHEET_NS, 'v')->item(0) ?? $cell->appendChild($doc->createElementNS(self::SHEET_NS, 'v'));
                        $value->nodeValue = (string) $count;
                    }
                }
                if (! $zip->addFromString($part, $doc->saveXML())) {
                    throw new RuntimeException('Pilihan gagal ditulis ke Excel.');
                }
            } finally {
                if (! $zip->close()) {
                    throw new RuntimeException('Ekspor Excel gagal.');
                }
            }
        } catch (\Throwable $e) {
            @unlink($path);
            throw $e;
        }

        return $path;
    }
}
