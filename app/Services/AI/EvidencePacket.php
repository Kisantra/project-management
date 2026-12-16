<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Models\CaseEvidence;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** Callers resolve and authorize each source. Files, limits and citation IDs are handled identically in B and D-1. */
final class EvidencePacket
{
    /** Read only an already authorized attachment and stop at the same limit for previews and analysis. */
    public static function read(string $disk, string $path, string $code, int $limit = EvidenceContext::MAX_BYTES): string
    {
        $stream = Storage::disk($disk)->readStream($path);
        if (! is_resource($stream)) {
            throw ValidationException::withMessages(['files' => "Berkas $code tidak tersedia. Periksa lampiran sumber."]);
        }
        try {
            $bytes = stream_get_contents($stream, $limit + 1);
        } finally {
            fclose($stream);
        }
        if ($bytes === false || $bytes === '' || strlen($bytes) > $limit) {
            throw ValidationException::withMessages(['files' => 'Berkas harus berisi data dan totalnya maksimal 10 MB.']);
        }

        return $bytes;
    }

    public static function build(array $case, array $version, array $files, bool $parse): array
    {
        $remaining = EvidenceContext::MAX_BYTES;
        $pages = $textSize = 0;
        $parts = $sources = $manifest = $hashes = [];
        foreach ($files as $code => $file) {
            ['disk' => $disk,'path' => $path,'format' => $type] = $file;
            if (! $path || str_contains($path, '..') || ! in_array($type, ['pdf', 'xlsx', 'csv', 'jpg', 'jpeg', 'png'], true)) {
                throw ValidationException::withMessages(['files' => "Periksa lokasi atau jenis berkas $code."]);
            }
            $bytes = self::read($disk, $path, $code, $remaining);
            $remaining -= strlen($bytes);
            $hash = hash('sha256', $bytes);
            if (isset($hashes[$hash])) {
                throw ValidationException::withMessages(['files' => "$code identik dengan {$hashes[$hash]}. Pilih salah satu saja."]);
            }
            $hashes[$hash] = $code;
            $version[] = [$file, $hash];
            if (! $parse) {
                continue;
            }
            $manifest[$code] = array_intersect_key($file, array_flip(['id', 'name', 'format', 'origin']));
            $meta = ['kode' => $code, 'asal' => CaseEvidence::ORIGINS[$file['origin']]];
            if (in_array($type, ['jpg', 'jpeg', 'png'], true)) {
                $info = @getimagesizefromstring($bytes);
                $mime = $type === 'png' ? 'image/png' : 'image/jpeg';
                if (! $info || $info['mime'] !== $mime || min($info[0], $info[1]) < 1 || $info[0] * $info[1] > 25000000) {
                    throw ValidationException::withMessages(['files' => "Gambar $code tidak sesuai format atau melebihi 25 megapiksel."]);
                }
                if (++$pages > Sp2dkPdf::MAX_PAGES) {
                    throw ValidationException::withMessages(['files' => 'Gabungan PDF dan gambar maksimal 20 halaman.']);
                }
                $manifest[$code]['scope'] = "{$info[0]} × {$info[1]} px";
                $sources["$code/P1"] = ['code' => $code, 'page' => 1, 'label' => 'Gambar asli', 'page_text' => ''];
                $parts[] = self::text($meta + ['rujukan' => "$code/P1"]);
                $parts[] = ['type' => 'input_image', 'detail' => 'high', 'image_url' => "data:$mime;base64,".base64_encode($bytes)];
            } elseif ($type === 'pdf') {
                $pdf = app(Sp2dkPdf::class);
                $count = $pdf->pages($bytes);
                if (($pages += $count) > Sp2dkPdf::MAX_PAGES) {
                    throw ValidationException::withMessages(['files' => 'Gabungan PDF dan gambar maksimal 20 halaman.']);
                }
                $manifest[$code]['scope'] = "$count halaman";
                $manifest[$code]['digest'] = $hash;
                $texts = $pdf->pageTexts($bytes);
                for ($p = 1; $p <= $count; $p++) {
                    $sources["$code/P$p"] = [
                        'code' => $code, 'page' => $p, 'label' => "Hlm. $p", 'page_text' => $texts[$p - 1] ?? '',
                    ];
                }
                $parts[] = self::text($meta + ['halaman' => $count, 'rujukan' => "$code/P1 sampai $code/P$count"]);
                $parts[] = DocumentAnalysis::pdf("$code.pdf", $bytes);
            } else {
                $rows = app(EvidenceTable::class)->read($bytes, $type, $code);
                $part = self::text($meta + ['baris' => $rows]);
                if (($textSize += strlen($part['text'])) > EvidenceTable::MAX_TEXT) {
                    throw ValidationException::withMessages(['files' => 'Gabungan tabel terlalu besar. Pilih lebih sedikit dokumen.']);
                }
                $manifest[$code]['scope'] = count($rows).' baris';
                $headings = [];
                foreach ($rows as $ref => $row) {
                    $sheet = $row['sheet'];
                    $sources[$ref] = [
                        'code' => $code, 'label' => $sheet.' · Baris '.$row['row'], 'cells' => $row['cells'],
                        'heading' => $headings[$sheet] ?? null,
                    ];
                    if (! isset($headings[$sheet]) && count($row['cells']) > 1
                        && preg_match('/\b(tanggal|nomor|referensi|keterangan|uraian|DPP|nominal|debit|kredit)\b/iu', implode(' ', $row['cells']))
                        && ! array_filter($row['cells'], 'is_numeric')) {
                        $headings[$sheet] = ['number' => $row['row'], 'labels' => $row['cells']];
                    }
                }
                $parts[] = $part;
            }
        }
        $fingerprint = hash('sha256', json_encode($version, JSON_THROW_ON_ERROR));
        array_unshift($parts, self::text($case));

        return compact('case', 'manifest', 'sources', 'parts', 'fingerprint') + ['digests' => array_flip($hashes)];
    }

    private static function text(array $data): array
    {
        return ['type' => 'input_text', 'text' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)];
    }
}
