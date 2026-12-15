<?php

declare(strict_types=1);

namespace App\Services;

use App\Services\AI\DocumentAnalysis;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Throwable;

final class InvoiceAIService
{
    private const MAX_BYTES = 10 * 1024 * 1024;

    private const TYPES = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'];

    /** Only the uploaded document leaves the app. Match the client locally. */
    public function processInvoice(UploadedFile $file, string $clientName, ?string $clientNpwp = null): array
    {
        if (blank(config('services.openai.key')) || blank(config('services.openai.model'))) {
            return $this->failed('OpenAI belum dikonfigurasi. Hubungi admin atau gunakan Input manual.');
        }

        try {
            if ($file->getSize() > self::MAX_BYTES) {
                return $this->failed('Ukuran berkas melebihi 10 MB.');
            }

            $bytes = $file->get();
            if (! is_string($bytes) || $bytes === '' || strlen($bytes) > self::MAX_BYTES) {
                return $this->failed('Berkas kosong atau tidak dapat dibaca. Unggah ulang berkas hingga 10 MB.');
            }
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
            if (! in_array($mime, self::TYPES, true)) {
                return $this->failed('Gunakan berkas PDF, JPG, PNG, atau WebP.');
            }

            $document = $mime === 'application/pdf'
                ? DocumentAnalysis::pdf('faktur.pdf', $bytes)
                : ['type' => 'input_image', 'image_url' => 'data:'.$mime.';base64,'.base64_encode($bytes), 'detail' => 'high'];

            $result = DocumentAnalysis::request('invoice', [
                $document,
                ['type' => 'input_text', 'text' => 'Baca satu faktur pajak dari berkas ini sesuai panduan.'],
            ], $this->schema());

            return $this->parse($result, $clientName, $clientNpwp);
        } catch (Throwable $e) {
            // Provider bodies and exception messages can contain the original document.
            Log::warning('Pembacaan faktur dengan OpenAI gagal.', ['type' => $e::class, 'code' => $e->getCode()]);

            return $this->failed(match (true) {
                $e instanceof ConnectionException => 'Koneksi ke OpenAI terputus. Coba lagi.',
                in_array($e->getCode(), [401, 403], true) => 'Akses OpenAI ditolak. Hubungi admin.',
                $e->getCode() === 429 => 'Batas penggunaan OpenAI tercapai. Coba lagi nanti atau hubungi admin.',
                default => 'ChatGPT belum dapat membaca faktur ini. Coba lagi atau gunakan Input manual.',
            });
        }
    }

    private function schema(): array
    {
        $object = static fn (array $properties): array => [
            'type' => 'object', 'additionalProperties' => false,
            'properties' => $properties, 'required' => array_keys($properties),
        ];
        $text = ['type' => ['string', 'null']];
        $amount = ['type' => ['integer', 'null']];
        $party = $object(['nama' => $text, 'npwp' => $text]);

        return $object([
            'status' => ['type' => 'string', 'enum' => ['ok', 'beberapa_faktur', 'bukan_faktur', 'dibatalkan', 'tidak_terbaca']],
            'invoice_number' => $text, 'invoice_date' => $text,
            'pengusaha_kena_pajak' => $party, 'pembeli' => $party,
            'dpp' => $amount, 'ppn' => $amount,
        ]);
    }

    private function parse(array $data, string $clientName, ?string $clientNpwp): array
    {
        if (($data['status'] ?? null) !== 'ok') {
            return $this->failed(match ($data['status'] ?? null) {
                'beberapa_faktur' => 'Ada beberapa faktur berbeda. Pisahkan menjadi satu faktur per berkas.',
                'bukan_faktur' => 'Dokumen ini tidak dikenali sebagai faktur pajak.',
                'dibatalkan' => 'Faktur terdeteksi berstatus dibatalkan. Periksa dokumen aslinya.',
                default => 'Faktur tidak terbaca dengan jelas. Unggah salinan yang lebih jelas atau gunakan Input manual.',
            });
        }

        $rules = [
            'invoice_number' => ['required', 'string', 'max:255'],
            'invoice_date' => ['required', 'date_format:Y-m-d'],
            'dpp' => ['required', 'integer', 'min:0', 'max:9999999999999'],
            'ppn' => ['required', 'integer', 'min:0', 'max:9999999999999'],
        ];
        foreach (['pengusaha_kena_pajak', 'pembeli'] as $key) {
            $rules[$key.'.nama'] = ['required', 'string', 'max:255'];
            $rules[$key.'.npwp'] = ['present', 'nullable', 'string', 'max:32'];
        }
        if (Validator::make($data, $rules)->fails()) {
            return $this->failed('Nomor, tanggal, pihak transaksi, DPP, atau PPN tidak terbaca lengkap. Periksa faktur asli.');
        }

        $seller = $data['pengusaha_kena_pajak'];
        $buyer = $data['pembeli'];
        $isSeller = $this->matches($seller, $clientName, $clientNpwp);
        $isBuyer = $this->matches($buyer, $clientName, $clientNpwp);
        if ($isBuyer === $isSeller) {
            return $this->failed('Posisi klien belum jelas. Periksa nama dan NPWP penjual serta pembeli, atau gunakan Input manual.');
        }
        $other = $isBuyer ? $seller : $buyer;
        $dpp = (int) $data['dpp'];
        $ppn = (int) $data['ppn'];

        return ['success' => true, 'data' => [
            'invoice_number' => trim($data['invoice_number']),
            'invoice_date' => $data['invoice_date'],
            'company_name' => trim($other['nama']),
            'npwp' => trim((string) $other['npwp']),
            'type' => $isBuyer ? 'Faktur Masuk' : 'Faktur Keluaran',
            'dpp' => $dpp,
            'ppn' => $ppn,
            // Keep the existing form's rate selection, including its zero-base case.
            'ppn_percentage' => $dpp > 0 && round(100 * $ppn / $dpp, 2) >= 11.5 ? '12' : '11',
        ]];
    }

    private function matches(array $party, string $clientName, ?string $clientNpwp): bool
    {
        $client = $this->taxId($clientNpwp);
        $document = $this->taxId($party['npwp']);
        if ($client !== '' && $document !== '') {
            return $client === $document;
        }

        $name = $this->name($clientName);

        return $name !== '' && $name === $this->name($party['nama']);
    }

    private function taxId(?string $value): string
    {
        $digits = preg_replace('/\D/', '', (string) $value);
        if (! in_array(strlen($digits), [15, 16], true) || trim($digits, '0') === '') {
            return '';
        }

        return strlen($digits) === 16 && $digits[0] === '0' ? substr($digits, 1) : $digits;
    }

    private function name(string $value): string
    {
        $value = preg_replace('/[^\pL\pN]+/u', ' ', mb_strtolower($value));

        return trim(preg_replace('/\b(pt|cv|ud|fa|pd|tbk|persero)\b\s*/u', '', $value));
    }

    private function failed(string $message): array
    {
        return ['success' => false, 'error' => $message];
    }
}
