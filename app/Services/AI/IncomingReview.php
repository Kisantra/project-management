<?php

declare(strict_types=1);

namespace App\Services\AI;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use RuntimeException;

final class IncomingReview
{
    public const STATUSES = ['complete' => 'Sesuai dan lengkap', 'partial' => 'Sebagian diterima', 'mismatch' => 'Tidak sesuai permintaan', 'unclear' => 'Perlu konfirmasi'];

    public function analyze(array $packet): array
    {
        $codes = array_keys($packet['manifest']);
        $points = array_keys($packet['case']['poin']);
        $data = DocumentAnalysis::request('incoming', $packet['parts'], $this->schema($codes, $points));
        $result = Validator::make(['r' => $data], [
            'r' => 'array:status,summary,missing,follow_up,files',
            'r.status' => ['required', Rule::in(array_keys(self::STATUSES))],
            'r.summary' => 'required|string|max:1200', 'r.missing' => 'present|string|max:900',
            'r.follow_up' => 'present|string|max:850',
            'r.files' => 'required|array|size:'.count($codes),
            'r.files.*' => 'array:code,kind,period,finding,points,citations',
            'r.files.*.code' => ['required', 'string', 'distinct', Rule::in($codes)],
            'r.files.*.kind' => 'required|string|max:180', 'r.files.*.period' => 'required|string|max:220',
            'r.files.*.finding' => 'required|string|max:1000',
            'r.files.*.points' => 'present|array|max:25',
            'r.files.*.points.*' => ['string', Rule::in($points)],
            'r.files.*.citations' => 'required|array|min:1|max:4',
            'r.files.*.citations.*' => 'array:ref,quote',
            'r.files.*.citations.*.ref' => 'required|string|max:64',
            'r.files.*.citations.*.quote' => 'present|string|max:600',
        ])->validate()['r'];
        $files = [];
        $manual = false;
        foreach ($result['files'] as $file) {
            $code = $file['code'];
            if (! array_is_list($file['points']) || count(array_unique($file['points'])) !== count($file['points']) || ! array_is_list($file['citations'])) {
                throw new RuntimeException('Daftar rujukan tidak sesuai.');
            }
            $refs = [];
            foreach ($file['citations'] as $citation) {
                $id = $citation['ref'];
                $source = $packet['sources'][$id] ?? null;
                if (! $source || $source['code'] !== $code) {
                    throw new RuntimeException('Rujukan tidak sesuai lampiran.');
                }
                if (isset($source['cells'])) {
                    $refs[$id] = $source;

                    continue;
                }
                $normalize = static fn (string $s): string => trim(preg_replace('/\s+/u', ' ', $s));
                $text = $normalize($source['page_text']);
                $quote = $normalize($citation['quote']);
                if ($text !== '' && ($quote === '' || ! str_contains($text, $quote))) {
                    throw new RuntimeException('Kutipan tidak ditemukan pada halaman rujukan.');
                }
                unset($source['page_text']);
                $manual = $manual || $text === '';
                $refs[$id.'|'.$quote] = $source + ['quote' => $quote, 'scan' => $text === ''];
            }
            $file['citations'] = array_values($refs);
            $files[$code] = $file;
        }
        if (! array_is_list($result['files']) || array_diff($codes, array_keys($files))) {
            throw new RuntimeException('Pemeriksaan belum mencakup pilihan.');
        }
        $result['files'] = $files;
        $result['manual'] = $manual;
        if ($result['status'] === 'complete') {
            if ($manual || ! $packet['case']['semua_lampiran_dipilih'] || filled($result['missing'])) {
                $result['status'] = 'unclear';
                $result['summary'] = 'Periksa semua lampiran dan konfirmasikan cakupan sebelum menyatakan permintaan lengkap.';
            }
            $result['follow_up'] = '';
        } elseif (blank($result['missing'])) {
            throw new RuntimeException('Kekurangan belum dijelaskan.');
        }
        // Never include findings, issue codes or file metadata in client drafts.
        if (preg_match('/[<>@]|\[(?:klien|disamarkan)\]|\b(?:https?:\/\/|www\.|[UDPB]\d+|[ADBETKXR]-\d+|kata sandi|password|kode otp|token akses|api key|catatan internal)\b/iu', $result['follow_up'])) {
            $result['follow_up'] = '';
        }

        return $result;
    }

    public static function messages(string $body, int $year): array
    {
        if (blank($body)) {
            return [];
        }

        return [
            'whatsapp' => "Halo Bapak/Ibu,\n\nTerima kasih atas dokumen yang telah disampaikan.\n\n".trim($body),
            'subject' => "Tindak lanjut dokumen tahun pajak $year",
            'email' => "Yth. Bapak/Ibu,\n\nTerima kasih atas dokumen yang telah disampaikan untuk tahun pajak $year.\n\n".trim($body)."\n\nJika sudah disampaikan, mohon informasikan tanggal pengirimannya untuk kami cocokkan kembali.\n\nSalam,\nTim Konsultan",
        ];
    }

    private function schema(array $codes, array $points): array
    {
        $object = static fn (array $fields): array => ['type' => 'object', 'additionalProperties' => false, 'required' => array_keys($fields), 'properties' => $fields];
        $list = static fn (array $items): array => ['type' => 'array', 'items' => $items];
        $text = ['type' => 'string'];

        return $object([
            'status' => $text + ['enum' => array_keys(self::STATUSES)], 'summary' => $text, 'missing' => $text, 'follow_up' => $text,
            'files' => $list($object([
                'code' => $text + ['enum' => $codes], 'kind' => $text, 'period' => $text, 'finding' => $text,
                'points' => $list($points ? $text + ['enum' => $points] : $text),
                'citations' => $list($object(['ref' => $text, 'quote' => $text])),
            ])),
        ]);
    }
}
