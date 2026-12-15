<?php

declare(strict_types=1);

namespace App\Services\Projects;

use App\Models\CaseEvidence;
use App\Models\CaseIssue;
use App\Models\User;
use App\Models\WorkingPaper;
use App\Models\WorkingPaperIssueResponse;
use App\Services\AI\DocumentAnalysis;
use App\Services\AI\WorkingPaperContext;
use App\Support\TaxPeriod;
use Brick\Math\BigDecimal;
use Illuminate\Validation\ValidationException;

final class CaseReadiness
{
    public readonly WorkingPaper $paper;

    private array $sheets = [];

    public function __construct(int $paperId, ?User $user)
    {
        $this->paper = WorkingPaper::with('project.client')->findOrFail($paperId);
        abort_unless($this->paper->index_code === 'R-1' && $this->paper->editable()
            && $this->paper->project?->client && WorkingPaperContext::enabled()
            && WorkingPaperContext::allowed($this->paper, $user), 403);

        // Use the sources pinned in this summary, including a non-canonical index when explicitly chosen.
        $ids = ExecutiveSummaryPaper::sourceIds($this->paper);
        $papers = $this->paper->project->workingPapers()->where('tax_year', $this->paper->tax_year)
            ->where(fn ($query) => $query->whereIn('id', array_filter($ids))->orWhereIn('index_code', ['B', 'E-1', 'K-1']))
            ->get()->keyBy('id');
        foreach (['A', 'T', 'X', 'B', 'E', 'K'] as $code) {
            $definition = WorkingPaper::SHEETS[$code];
            $sheet = array_key_exists($definition['type'], $ids)
                ? $papers->get($ids[$definition['type']]) : $papers->firstWhere('index_code', $definition['index']);
            if ($sheet && $sheet->type === $definition['type']) {
                $this->sheets[$code] = $sheet->setRelation('project', $this->paper->project);
            }
        }
    }

    private function contents(string $code): array
    {
        $sheet = $this->sheets[$code] ?? null;

        return $sheet ? ($sheet->visibleRevision(null)?->snapshot ?? $sheet->liveContents()) : [];
    }

    private static function finding(string $sheet, string $title, string $action, bool $priority = false): array
    {
        return compact('sheet', 'title', 'action', 'priority');
    }

    /** Missing and explicit zero have different meanings. Never infer a tax liability from the gap. */
    private static function conflict(array $point, array $response): bool
    {
        if ($response['needs_confirmation'] ?? false) {
            return true;
        }
        $amount = $point['disputed_amount'] ?? null;
        if (array_key_exists('disputed_amount', $response)) {
            $other = $response['disputed_amount'];
            if (($amount === null) !== ($other === null) || ($amount !== null && ! BigDecimal::of($amount)->isEqualTo($other))) {
                return true;
            }
        }
        if (isset($response['amount_type']) && $response['amount_type'] !== ($point['amount_type'] ?? null)) {
            return true;
        }
        $accepted = $response['accepted_amount'] ?? null;

        return match ($response['stance'] ?? null) {
            'accept' => $amount === null ? $accepted !== null : ($accepted === null || ! BigDecimal::of($amount)->isEqualTo($accepted)),
            'partial' => $amount === null || $accepted === null || ! BigDecimal::of($accepted)->isPositive() || ! BigDecimal::of($accepted)->isLessThan($amount),
            'reject' => $accepted !== null && ! BigDecimal::of($accepted)->isZero(),
            default => $accepted !== null,
        };
    }

    private function evidence(): array
    {
        $items = $this->contents('B')['items'] ?? [];
        $ids = CaseEvidence::where('project_id', $this->paper->project_id)
            ->whereIn('id', array_column($items, 'id'))->pluck('id')->flip();
        $byIssue = [];
        foreach ($items as $item) {
            if (! $ids->has($item['id']) || ! preg_match('/^B-\d+$/D', $item['index_code'])) {
                continue;
            }
            foreach ($item['issue_ids'] ?? [] as $id) {
                $byIssue[$id][$item['index_code']] = $item;
            }
        }

        return $byIssue;
    }

    private function point(array $point, ?array $response, array $files, array $risks): array
    {
        $findings = [];
        $texts = [$this->sheets['A']->index_code => [
            'Judul' => $point['title'], 'Pertanyaan DJP' => $point['djp_question'] ?? null,
            'Jenis nilai' => CaseIssue::AMOUNTS[$point['amount_type'] ?? ''] ?? null,
            'Fakta' => $point['facts'] ?? null, 'Asumsi' => $point['assumptions'] ?? null,
            'Kebutuhan data' => $point['client_needs'] ?? null,
        ]];
        if (blank($point['djp_question'] ?? null)) {
            $findings[] = self::finding('A', 'Pertanyaan DJP kosong', 'Salin pertanyaan dari surat agar lingkup jawaban jelas.', true);
        }
        if (blank($point['facts'] ?? null)) {
            $findings[] = self::finding('A', 'Fakta belum dicatat', 'Tuliskan fakta yang sudah dapat ditelusuri ke dokumen.');
        }
        if (filled($point['assumptions'] ?? null) || filled($point['client_needs'] ?? null)) {
            $findings[] = self::finding('A', 'Masih ada asumsi atau kebutuhan data', 'Cek apakah catatan ini sudah terjawab. Perbarui A-1 setelah ada konfirmasi.');
        }
        if (isset($point['disputed_amount']) && ($point['amount_type'] ?? 'unspecified') === 'unspecified') {
            $findings[] = self::finding('A', 'Jenis nilai belum jelas', 'Pastikan angka tersebut merupakan peredaran, dasar pengenaan, atau pokok pajak.');
        }
        $support = $missingFiles = $missingNotes = [];
        foreach ($files as $code => $file) {
            if ($file['origin'] === 'djp') {
                continue;
            }
            if (empty($file['has_file']) && empty($file['archive']['path'])) {
                $missingFiles[] = $code;

                continue;
            }
            if (blank($file['proves'] ?? null)) {
                $missingNotes[] = $code;

                continue;
            }
            $support[] = $code;
            $texts[$code] = ['Keterangan bukti' => $file['proves']];
        }
        if (! $support && ! $missingFiles && ! $missingNotes) {
            $findings[] = self::finding('B', $files ? 'Hanya ada dokumen dari DJP' : 'Belum ada bukti pendukung tertaut',
                'Tautkan bukti yang mendukung jawaban dan jelaskan fakta yang ditunjukkannya.', true);
        }
        if ($missingFiles) {
            $findings[] = self::finding('B', 'Berkas belum tertaut', 'Periksa lampiran '.implode(', ', $missingFiles).'.', ! $support);
        }
        if ($missingNotes) {
            $findings[] = self::finding('B', 'Bukti belum dijelaskan', 'Catat apa yang ditunjukkan '.implode(', ', $missingNotes).'.', ! $support);
        }
        if (! $response) {
            $findings[] = self::finding('T', 'Belum ada baris tanggapan', 'Tarik poin ini dari A-1 dan susun argumentasinya.', true);
        } else {
            $stance = $response['stance'] ?? 'under_review';
            $texts[$this->sheets['T']->index_code] = ['Sikap kantor' => WorkingPaperIssueResponse::STANCES[$stance] ?? null, 'Argumentasi' => $response['argument'] ?? null];
            if (self::conflict($point, $response)) {
                $findings[] = self::finding('T', 'Angka atau jenis nilai tidak konsisten',
                    'Nilai DJP di lembar penjelasan '.CaseIssue::rupiah($point['disputed_amount'] ?? null)
                    .', di tanggapan '.CaseIssue::rupiah($response['disputed_amount'] ?? null)
                    .'. Periksa jenis nilai dan konfirmasikan kembali sikap kantor.', true);
            } elseif ($stance === 'under_review') {
                $findings[] = self::finding('T', 'Sikap masih dalam kajian', 'Minta penanggung jawab mengonfirmasi posisi kantor.');
            }
            if (blank($response['argument'] ?? null)) {
                $findings[] = self::finding('T', 'Argumentasi belum ditulis', 'Susun tanggapan berdasarkan fakta yang didukung bukti.', true);
            }
        }
        if (isset($this->sheets['X'])) {
            if (! $risks) {
                $findings[] = self::finding('X', 'Belum ada risiko tertaut', 'Periksa apakah poin ini memerlukan penilaian risiko.');
            } elseif (collect($risks)->contains(fn ($risk) => ! isset($risk['potential_principal'], $risk['potential_penalty']))) {
                $findings[] = self::finding('X', 'Penilaian eksposur belum lengkap', 'Periksa kolom pokok dan sanksi yang kosong. Gunakan nol hanya bila sudah dipastikan.');
            }
        }

        return [
            'id' => $point['id'], 'title' => $point['title'], 'number' => $point['number'],
            'findings' => $findings, 'support' => $support,
            'amounts' => [$point['disputed_amount'] ?? null, $response['disputed_amount'] ?? null, $response['accepted_amount'] ?? null],
            'priority' => in_array(true, array_column($findings, 'priority'), true),
            'texts' => array_map(fn ($fields) => array_filter($fields, fn ($v) => filled($v)), $texts),
        ];
    }

    public function report(): array
    {
        $general = $points = $scope = [];
        foreach (['A', 'B', 'T', 'X', 'E', 'K'] as $code) {
            $scope[$code] = isset($this->sheets[$code])
                ? $this->sheets[$code]->only(['id', 'index_code', 'revision_number', 'status', 'lock_version']) : null;
        }
        $cases = $this->contents('A')['points'] ?? [];
        $ids = CaseIssue::where('project_id', $this->paper->project_id)->whereIn('id', array_column($cases, 'id'))->pluck('id')->flip();
        $files = $this->evidence();
        $responses = collect($this->contents('T')['responses'] ?? [])->keyBy('case_issue_id');
        $risks = collect($this->contents('X')['items'] ?? [])->groupBy('case_issue_id');
        if (! $cases) {
            $general[] = self::finding('A', 'Belum ada poin untuk diperiksa', 'Periksa pilihan sumber R-1 dan lengkapi poin A-1 untuk tahun pajak ini.', true);
        }
        foreach (collect($cases)->sortBy('number') as $point) {
            $id = $point['id'];
            if (! $ids->has($id)) {
                $general[] = self::finding('A', 'Poin sumber tidak tersedia', 'Periksa kembali proyek dan revisi lembar sumber.', true);

                continue;
            }
            $key = 'P'.(count($points) + 1);
            $points[$key] = $this->point($point, $responses->get($id), $files[$id] ?? [], $risks->get($id, collect())->all());
        }
        if ($responses->keys()->diff($ids->keys())->isNotEmpty()) {
            $general[] = self::finding('T', 'Ada tanggapan di luar daftar poin', 'Bandingkan sumber dan revisi T-1 dengan daftar poin A-1.', true);
        }
        foreach (['E', 'K'] as $code) {
            $open = [];
            foreach ($this->contents($code)['rows'] ?? [] as $r) {
                if (in_array($r['state'] ?? '', ['partial', 'open'], true)) {
                    $open[] = $code === 'E' ? TaxPeriod::NAMES[$r['month']] : $r['label'];
                }
            }
            if ($open) {
                $general[] = self::finding($code, count($open).($code === 'E' ? ' masa' : ' pos').' belum tuntas',
                    'Periksa nilai yang kosong atau selisih yang belum terurai pada '.implode(', ', array_slice($open, 0, 4)).(count($open) > 4 ? ' dan lainnya' : '').'.');
            }
        }
        $hash = hash('sha256', serialize([$this->paper->only(['id', 'project_id', 'tax_year', 'status', 'lock_version']),
            $this->paper->project->client_id, $this->paper->project->client->name, $scope, $general, $points,
            config('services.openai.model'), DocumentAnalysis::instructions('readiness')]));

        return compact('points', 'general', 'scope', 'hash');
    }

    public function packet(array $report, array $keys): array
    {
        if (! $keys || count($keys) > 25 || ! array_is_list($keys) || count(array_filter($keys, 'is_string')) !== count($keys)
            || count(array_unique($keys)) !== count($keys) || array_diff($keys, array_keys($report['points']))) {
            throw ValidationException::withMessages(['selection' => 'Pilih satu hingga 25 poin dari pemeriksaan ini.']);
        }
        $payload = [];
        foreach ($keys as $key) {
            $payload[$key] = $report['points'][$key]['texts'];
        }
        $input = WorkingPaperContext::redact($payload, $this->paper->project->client->name);
        if (strlen(json_encode($input,JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)) > 48000) {
            throw ValidationException::withMessages(['selection' => 'Teks terlalu panjang. Pilih lebih sedikit poin atau ringkas keterangan sumber.']);
        }

        return $input;
    }
}
