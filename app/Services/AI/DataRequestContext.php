<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Jobs\ReviewCaseReadiness;
use App\Models\CaseEvidence;
use App\Models\CaseIssue;
use App\Models\User;
use App\Models\WorkingPaper;
use App\Services\Projects\CaseReadiness;
use App\Services\Projects\DataRequestPaper;
use App\Services\Projects\ExplanationPaper;
use App\Support\TaxPeriod;
use Illuminate\Validation\ValidationException;

final class DataRequestContext
{
    public const STATUS = DataRequestPaper::RECEIPTS + [
        'waived' => 'Dikecualikan', 'review' => 'Menunggu pemeriksaan', 'rejected' => 'Ditolak',
        'expired' => 'Kedaluwarsa', 'approved_without_document' => 'Disetujui tanpa berkas',
    ];

    public readonly WorkingPaper $paper;

    private readonly User $user;

    public function __construct(int $paperId, ?User $user)
    {
        $this->paper = WorkingPaper::with('project.client')->findOrFail($paperId);
        $project = $this->paper->project;
        abort_unless($user && WorkingPaperContext::enabled() && $this->paper->index_code === 'D-1'
            && $this->paper->type === 'data_request' && $this->paper->editable()
            && $project?->client && $project->client->status !== 'Inactive' && $project->status !== 'completed'
            && WorkingPaper::canView($project, $user) && ExplanationPaper::canWrite($project, $user), 403);
        $this->user = $user;
    }

    public function snapshot(): array
    {
        $paper = $this->paper;
        $project = $paper->project;
        $group = $paper->requestGroup()->first();
        $available = ! $group || ($group->client_id == $project->client_id && $group->status === 'active' && (int) $group->year === (int) $paper->tax_year);
        $data = DataRequestPaper::contents($paper);
        $rows = $inventory = $points = $files = $reconciliation = $versions = [];
        foreach ($data['rows'] as $i => $row) {
            $code = 'D'.($i + 1);
            $receipt = $row['receipt'];
            // A portal upload can arrive before a staff member updates the receipt.
            if (($row['files'] && $receipt === 'pending')
                || ($receipt === 'partial' && in_array('pending_review', array_column($row['files'], 'status'), true))) {
                $receipt = 'review';
            }
            $rows[$code] = ['name' => $row['name'], 'receipt' => $receipt, 'count' => count($row['files'])];
            $inventory[$code] = array_filter([
                'Nama' => $row['name'], 'Status' => self::STATUS[$receipt] ?? 'Periksa manual',
                'Keterangan' => $row['description'] ?? null, 'Berkas tertaut' => count($row['files']),
            ], fn ($v) => filled($v));
        }
        $sheets = WorkingPaper::inWorkspaceOrder($project->workingPapers()->where('tax_year', $paper->tax_year)
            ->whereIn('index_code', ['A-1', 'B', 'E-1', 'K-1', 'R-1', 'T-1'])->get());
        $contents = [];
        foreach ($sheets as $code => $sheet) {
            $sheet->setRelation('project', $project);
            $versions[$code] = $sheet->only(['id', 'status', 'tax_year', 'revision_number', 'lock_version']);
            if ($code !== 'R') {
                $contents[$code] = $sheet->visibleRevision(null)?->snapshot ?? $sheet->liveContents();
            }
        }
        $readiness = [];
        $summary = $sheets->get('R');
        if ($summary?->editable()) {
            $report = (new CaseReadiness($summary->id, $this->user))->report();
            $versions['review'] = $report['hash'];
            $ai = ReviewCaseReadiness::recent($this->user->id, $summary->id, $report['hash']);
            foreach ($report['points'] as $key => $entry) {
                $tasks = array_column(array_filter($entry['findings'], fn ($f) => in_array($f['sheet'], ['A', 'B', 'T'], true)), 'title');
                $readiness[$entry['id']] = array_filter([
                    'R-1 · Pemeriksaan aplikasi' => implode("\n", $tasks),
                    'R-1 · Saran AI sebelumnya' => implode("\n", array_column($ai[$key] ?? [], 'action')),
                ]);
            }
        } elseif ($summary) {
            foreach ($summary->visibleRevision(null)->snapshot['points'] ?? [] as $point) {
                if (($point['complete'] ?? null) === false) {
                    $readiness[$point['id']] = ['R-1 · Revisi' => 'Asumsi atau permintaan data masih terbuka saat pengajuan.'];
                }
            }
        }
        $evidence = $contents['B']['items'] ?? [];
        $ids = CaseEvidence::where('project_id', $project->id)->whereIn('id', array_column($evidence, 'id'))->pluck('id')->flip();
        $notes = [];
        foreach ($evidence as $item) {
            if (! $ids->has($item['id']) || $item['origin'] === 'djp' || (empty($item['has_file']) && empty($item['archive']['path']))) {
                continue;
            }
            $files[$item['index_code']] = $item['name'];
            foreach ($item['issue_ids'] ?? [] as $id) {
                if (filled($item['proves'] ?? null)) {
                    $notes[$id][$item['index_code']] = $item['proves'];
                }
            }
        }
        $a = $contents['A']['points'] ?? [];
        $allowed = CaseIssue::where('project_id', $project->id)->whereIn('id', array_column($a, 'id'))->pluck('id')->flip();
        $responses = collect($contents['T']['responses'] ?? [])->keyBy('case_issue_id');
        foreach (collect($a)->sortBy('number') as $point) {
            $id = $point['id'];
            if (! $allowed->has($id)) {
                continue;
            }
            $key = 'P'.$point['number'];
            $points[$key] = array_filter([
                'A-1 · Judul' => $point['title'], 'A-1 · Pertanyaan' => $point['djp_question'] ?? null,
                'A-1 · Fakta' => $point['facts'] ?? null, 'A-1 · Kebutuhan data' => $point['client_needs'] ?? null,
                'A-1 · Asumsi' => $point['assumptions'] ?? null,
                'T-1 · Argumentasi' => $responses->get($id)['argument'] ?? null,
            ], fn ($v) => filled($v)) + ($notes[$id] ?? []) + ($readiness[$id] ?? []);
        }
        foreach (['E', 'K'] as $code) {
            foreach ($contents[$code]['rows'] ?? [] as $row) {
                if (in_array($row['state'] ?? null, ['partial', 'open'], true)) {
                    $label = $code === 'E' ? TaxPeriod::NAMES[$row['month']] : $row['label'];
                    $state = $row['state'] === 'partial' ? 'Salah satu nilai belum terisi' : 'Selisih belum terurai';
                    $reconciliation[$code.'-1'][] = $label.' · '.$state;
                }
            }
        }
        $reconciliation = array_map(fn ($list) => implode("\n", $list), $reconciliation);
        $year = (int) $paper->tax_year;
        $hash = hash('sha256', serialize([
            $project->only(['id', 'client_id', 'department_id']), $project->client->name,
            $paper->only(['id', 'lock_version', 'tax_year', 'status', 'revision_number', 'is_listed']),
            $group?->only(['id', 'status', 'year', 'client_id', 'due_date']), $versions,
            $points, $data['rows'], $reconciliation, $files, config('services.openai.model'), DocumentAnalysis::instructions('data_requests'),
        ]));
        $input = WorkingPaperContext::redact(compact('points', 'inventory', 'reconciliation'), $project->client->name);

        return compact('year', 'available', 'rows', 'files', 'hash', 'input');
    }

    public static function packet(array $snapshot, array $keys): array
    {
        $input = $snapshot['input'];
        if (! $snapshot['available'] || ! $keys || ! array_is_list($keys) || count($keys) > 25
            || count(array_filter($keys, 'is_string')) !== count($keys) || count(array_unique($keys)) !== count($keys)
            || array_diff($keys, array_keys($input['points']))) {
            throw ValidationException::withMessages(['selection' => 'Pilih 1 hingga 25 poin yang tersedia untuk tahun pajak D-1.']);
        }
        $input['points'] = array_intersect_key($input['points'], array_flip($keys));
        $input['year'] = $snapshot['year'];
        if (strlen(json_encode($input,JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)) > 64000) {
            throw ValidationException::withMessages(['selection' => 'Data terlalu panjang. Pilih lebih sedikit poin atau ringkas keterangan sumber.']);
        }

        return $input;
    }
}
