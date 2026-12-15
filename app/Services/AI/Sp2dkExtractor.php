<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Models\CaseIssue;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use RuntimeException;

final class Sp2dkExtractor
{
    public const POINT_LIMIT = 25;

    /** Null means the document is not a single identifiable SP2DK. */
    public function extract(string $bytes, int $pages): ?array
    {
        $result = DocumentAnalysis::request('sp2dk', [
            DocumentAnalysis::pdf('surat.pdf', $bytes),
            ['type' => 'input_text', 'text' => "Analisis seluruh {$pages} halaman SP2DK dan lampirannya."],
        ], $this->schema());
        if (($result['valid'] ?? null) === false) {
            return null;
        }
        if (($result['valid'] ?? null) !== true) {
            throw new RuntimeException('Hasil analisis tidak lengkap.');
        }
        unset($result['valid']);

        return self::validateDraft($result, $pages, false);
    }

    public static function validateDraft(array $form, int $pages, bool $confirm = true): array
    {
        $required = $confirm ? 'required' : 'nullable';
        $fields = 'page,detail_page,quote,title,question,tax,period,type,amount,facts,hypothesis,procedure,risk,documents,rows';
        $rules = [
            'form' => 'required|array:number,date,taxpayer,year,summary,warnings,points|required_array_keys:number,date,taxpayer,year,summary,warnings,points',
            'form.number' => [$required, 'string', 'max:140'],
            'form.date' => [$required, 'date_format:Y-m-d'],
            'form.taxpayer' => [$required, 'string', 'max:255'],
            'form.year' => [$required, 'integer', 'between:1900,2100'],
            'form.summary' => 'nullable|string|max:3000',
            'form.warnings' => 'array|max:40',
            'form.warnings.*' => 'string|max:750',
            'form.points' => 'required|array|min:1|max:'.self::POINT_LIMIT,
            'form.points.*' => ["array:$fields", "required_array_keys:$fields"],
            'form.points.*.page' => "required|integer|between:1,$pages",
            'form.points.*.detail_page' => "nullable|integer|between:1,$pages",
            'form.points.*.type' => ['nullable', Rule::in(array_keys(CaseIssue::AMOUNTS))],
            'form.points.*.amount' => ['nullable', 'string', 'regex:/^\d{1,16}(?:\.\d{1,2})?$/D'],
            'form.points.*.documents' => 'array|max:25',
            'form.points.*.documents.*' => 'required|string|max:240',
            'form.points.*.rows' => 'array|max:100',
            'form.points.*.rows.*' => 'array:label,value|required_array_keys:label,value',
            'form.points.*.rows.*.label' => 'required|string|max:500',
            'form.points.*.rows.*.value' => 'required|string|max:500',
        ];
        foreach (['title' => 255, 'question' => 5000, 'quote' => 1000, 'tax' => 160, 'period' => 160,
            'facts' => 3000, 'hypothesis' => 3000, 'procedure' => 3000, 'risk' => 3000] as $key => $limit) {
            $rules['form.points.*.'.$key] = [in_array($key, ['title', 'question', 'quote']) ? 'required' : 'nullable', 'string', "max:$limit"];
        }

        return Validator::make(compact('form'), $rules, [
            'form.points.*.amount.regex' => 'Gunakan angka tanpa pemisah ribuan, misalnya 150000000 atau 150000000.50.',
            'form.points.*.page.between' => "Halaman pertanyaan harus antara 1 dan $pages.",
            'form.points.*.detail_page.between' => "Halaman rincian harus antara 1 dan $pages.",
            'required' => 'Lengkapi :attribute.',
            'max' => 'Periksa panjang :attribute. Maksimum :max.',
        ], [
            'form.number' => 'nomor surat', 'form.date' => 'tanggal surat', 'form.taxpayer' => 'nama wajib pajak',
            'form.year' => 'tahun pajak', 'form.points.*.title' => 'judul poin', 'form.points.*.question' => 'pertanyaan DJP',
            'form.points.*.quote' => 'kutipan surat', 'form.points.*.page' => 'halaman pertanyaan',
            'form.points.*.documents.*' => 'nama dokumen', 'form.points.*.rows.*.label' => 'uraian', 'form.points.*.rows.*.value' => 'nilai',
        ])->validate()['form'];
    }

    private function schema(): array
    {
        $object = static fn (array $fields) => [
            'type' => 'object', 'additionalProperties' => false, 'properties' => $fields, 'required' => array_keys($fields),
        ];
        $list = static fn (array $items) => ['type' => 'array', 'items' => $items];
        $text = ['type' => 'string'];
        $optional = ['type' => ['string', 'null']];
        $number = ['type' => ['integer', 'null']];
        $point = $object([
            'page' => ['type' => 'integer'], 'detail_page' => $number,
            'quote' => $text, 'title' => $text, 'question' => $text, 'tax' => $optional, 'period' => $optional,
            'type' => $optional + ['enum' => ['turnover', 'tax_base', 'tax_principal', null]], 'amount' => $optional,
            'facts' => $text, 'hypothesis' => $text, 'procedure' => $text, 'risk' => $text,
            'documents' => $list($text), 'rows' => $list($object(['label' => $text, 'value' => $text])),
        ]);

        return $object([
            'valid' => ['type' => 'boolean'], 'number' => $optional, 'date' => $optional, 'taxpayer' => $optional,
            'year' => $number, 'summary' => $text, 'warnings' => $list($text), 'points' => $list($point),
        ]);
    }
}
