<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Models\CaseEvidence;
use App\Models\CaseIssue;
use App\Models\User;
use App\Models\WorkingPaper;
use App\Models\WorkingPaperIssueResponse;
use App\Services\Projects\CoretaxPaper;
use App\Services\Projects\ExplanationPaper;
use App\Services\Projects\ResponsePaper;

final class WorkingPaperContext
{
    public const ACTIONS = [
        'A-1' => 'Analisis kasus',
        'T-1' => 'Periksa tanggapan',
        'R-1' => 'Buat ringkasan',
    ];

    public static function enabled(): bool
    {
        return (bool) config('services.openai.working_papers') && filled(config('services.openai.key'));
    }

    public static function allowed(WorkingPaper $paper, ?User $user): bool
    {
        $project = $paper->project;
        $definition = WorkingPaper::SHEETS[substr($paper->index_code, 0, 1)] ?? null;

        return isset(self::ACTIONS[$paper->index_code]) && $definition['type'] === $paper->type
            && $project && $user && WorkingPaper::canView($project, $user)
            && $project->status !== 'completed' && $project->client?->status !== 'Inactive'
            && ExplanationPaper::canWrite($project, $user);
    }

    /** Build the exact provider input from visible records, never from submitted browser text. */
    public static function build(WorkingPaper $paper, ?int $issueId): array
    {
        $contents = $paper->visibleRevision(null)?->snapshot ?? $paper->liveContents();
        $sheet = $paper->index_code;
        $options = [];
        $sources = [];
        $figures = [];
        $problem = null;
        $versions = [$paper->id, $paper->lock_version, $paper->revision_number, $paper->status];

        if ($sheet === 'R-1') {
            $points = $contents['points'] ?? [];
            $issueIds = CaseIssue::where('project_id', $paper->project_id)->whereIn('id', array_column($points, 'id'))->pluck('id');
            foreach ($points as $point) {
                if (! $issueIds->containsStrict($point['id'])) {
                    $problem = 'Periksa kembali proyek sumber untuk poin pada R-1.';

                    continue;
                }
                $sources['Poin '.$point['number']] = [
                    'judul' => $point['title'],
                    'jenis_nilai' => CaseIssue::AMOUNTS[$point['amount_type'] ?? ''] ?? null,
                    'kelengkapan' => ($point['complete'] ?? false) ? 'Tidak ada asumsi atau permintaan terbuka' : 'Perlu konfirmasi',
                    'sikap_tim_konsultan' => WorkingPaperIssueResponse::STANCES[$point['stance'] ?? ''] ?? null,
                ];
            }
            if (! $sources) {
                $problem = 'Lengkapi poin pada lembar penjelasan yang menjadi sumber R-1.';
            }
            $figures = self::figures($contents);
            $sources['R-1'] = [
                'risiko_dinilai' => $contents['assessed_risks'] ?? 0,
                'jumlah_risiko' => $contents['risk_count'] ?? 0,
            ];
            $versions[] = $contents['sources'] ?? [];
        } else {
            $explanation = $contents;
            if ($sheet === 'T-1') {
                $rows = collect($contents['responses'] ?? [])->keyBy('case_issue_id');
                $options = $rows->map(fn (array $row) => 'Poin '.$row['number'].' · '.$row['title'])->all();
                $issueId ??= $rows->keys()->first();
                $row = $rows->get($issueId);
                if (! $row || blank($row['argument'] ?? null)) {
                    $problem = 'Isi dan simpan argumentasi poin ini di T-1 terlebih dahulu.';
                } elseif ($row['needs_confirmation'] ?? false) {
                    $problem = 'Nilai DJP berubah. Konfirmasikan kembali sikap kantor di T-1.';
                } else {
                    $sources['T-1'] = [
                        'argumentasi' => $row['argument'],
                        'sikap_tim_konsultan' => WorkingPaperIssueResponse::STANCES[$row['stance']],
                        'diakui' => $row['accepted_amount'] ?? null,
                    ];
                }
                $source = ResponsePaper::source($paper);
                $explanation = $source ? ($source->visibleRevision(null)?->snapshot ?? $source->liveContents()) : [];
                $versions[] = $source?->only(['id', 'lock_version', 'revision_number', 'status']);
            }
            $points = collect($explanation['points'] ?? []);
            $issueId ??= $points->first()['id'] ?? null;
            $point = $points->firstWhere('id', $issueId);
            if (! $point || ($sheet === 'T-1' && ! $rows->has($issueId))
                || ! CaseIssue::where('project_id', $paper->project_id)->whereKey($issueId)->exists()) {
                $problem = match (true) {
                    $sheet === 'A-1' && $points->isEmpty() => 'Belum ada pertanyaan DJP. Tutup jendela ini, pilih “Tambah poin pertama” di A-1, lalu simpan pertanyaan dari surat.',
                    $sheet === 'A-1' => 'Poin ini sudah tidak tersedia. Pilih poin lain di A-1.',
                    $rows->isEmpty() => 'Belum ada tanggapan. Tarik poin dari A-1 ke T-1, lalu isi dan simpan argumentasi.',
                    default => 'Poin belum tersedia di A-1 untuk tahun pajak ini. Periksa tahun pajak dan poin yang dipilih.',
                };
            } else {
                $sources['A-1'] = self::point($point) + [
                    'pertanyaan' => $point['djp_question'] ?? null,
                    'fakta' => $point['facts'] ?? null,
                    'asumsi' => $point['assumptions'] ?? null,
                    'data_dibutuhkan' => $point['client_needs'] ?? null,
                    'simpulan_sementara' => $point['preliminary_conclusion'] ?? null,
                ];
                $evidence = collect($point['evidence'] ?? [])->sortBy('index_code', SORT_NATURAL);
                $allowedIds = CaseEvidence::where('project_id', $paper->project_id)->whereIn('id', $evidence->pluck('id'))->pluck('id');
                foreach ($evidence as $file) {
                    if ($allowedIds->containsStrict($file['id']) && preg_match('/^B-\d+$/D', $file['index_code']) && filled($file['proves'] ?? null)) {
                        $sources[$file['index_code']] = ['keterangan_bukti' => $file['proves']];
                    }
                }
            }
        }

        $input = ['lembar' => $sheet, 'tahun_pajak' => $paper->tax_year, 'sumber' => self::redact($sources, $paper->project->client?->name)];
        $payload = json_encode($input, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        if (strlen($payload) > 48000) {
            $problem = 'Teks sumber terlalu panjang. Ringkas catatan sebelum mencoba lagi.';
        }
        // Reopen the preview if the model or review instructions changed since submission.
        $hash = hash('sha256', serialize([
            $versions, $issueId, $payload, $figures, config('services.openai.model'), WorkingPaperAssistant::instructions($sheet),
        ]));

        return compact('input', 'issueId', 'options', 'problem', 'hash', 'figures');
    }

    public static function redact(array $sources, ?string $clientName): array
    {
        array_walk_recursive($sources, static function (mixed &$text, string $key) use ($clientName): void {
            if (! is_string($text) || in_array($key, ['dipersoalkan', 'diakui'], true)) {
                return;
            }
            if (filled($clientName)) {
                $text = str_ireplace($clientName, '[klien]', $text);
            }
            $text = preg_replace([
                '/\b[\w.+-]+@[\w.-]+\.\w+\b/u',
                '/(?<!\d)(?:\d[. -]?){14,15}\d(?!\d)/',
                '/(?<!\d)(?:\+62|08)(?:[ -]?\d){8,12}(?!\d)/',
            ], '[disamarkan]', $text);
        });

        return $sources;
    }

    /** R-1 sums only known values. Keep the amounts local and show how much is covered. */
    private static function figures(array $contents): array
    {
        $points = collect($contents['points'] ?? []);
        $figures = [];
        foreach (['disputed' => 'Dipersoalkan', 'accepted' => 'Diakui', 'exposure' => 'Eksposur'] as $field => $label) {
            $coverage = $field === 'exposure'
                ? ($contents['assessed_risks'] ?? 0).' dari '.($contents['risk_count'] ?? 0).' risiko'
                : $points->whereNotNull($field.'_amount')->count().' dari '.$points->count().' poin';
            $figures[] = [
                'label' => $label, 'coverage' => $coverage,
                'amount' => isset($contents[$field]) ? 'Rp'.CoretaxPaper::number($contents[$field]) : 'Belum dihitung',
            ];
        }

        return $figures;
    }

    private static function point(array $point): array
    {
        return [
            'poin' => $point['number'], 'judul' => $point['title'],
            'jenis_nilai' => CaseIssue::AMOUNTS[$point['amount_type'] ?? ''] ?? null,
            'dipersoalkan' => $point['disputed_amount'] ?? null,
        ];
    }
}
