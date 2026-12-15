<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Models\CaseEvidence;
use App\Models\CaseIssue;
use App\Models\User;
use App\Models\WorkingPaper;
use App\Models\WorkingPaperIssueResponse;
use App\Services\Projects\DataRequestPaper;
use App\Services\Projects\ExplanationPaper;
use App\Services\Projects\RiskPaper;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final readonly class RiskReviewContext
{
    public WorkingPaper $paper;

    public Collection $points;

    private Collection $sheets;

    public function __construct(int $paperId, ?User $user)
    {
        $this->paper = $paper = WorkingPaper::with('project.client')->findOrFail($paperId);
        $project = $paper->project;
        abort_unless(WorkingPaperContext::enabled() && $user && $project?->client
            && $paper->index_code === 'X-1' && $paper->type === 'risk' && $paper->editable()
            && WorkingPaper::canView($project, $user) && ExplanationPaper::canWrite($project, $user)
            && $project->status !== 'completed' && $project->client->status !== 'Inactive', 403);

        $this->points = RiskPaper::points($paper);
        $this->sheets = WorkingPaper::inWorkspaceOrder($project->workingPapers()->where('tax_year', $paper->tax_year)
            ->whereIn('index_code', ['A-1', 'B', 'D-1', 'E-1', 'K-1', 'S-1', 'T-1', 'X-1'])->orderBy('id')->get());
    }

    private function contents(string $code): array
    {
        if (! ($sheet = $this->sheets->get($code))) {
            return [];
        }
        $sheet->setRelation('project', $this->paper->project);

        return $sheet->visibleRevision(null)?->snapshot ?? $sheet->liveContents();
    }

    public function sources(int $issueId): array
    {
        $point = collect($this->contents('A')['points'] ?? [])->firstWhere('id', $issueId);
        if (! $point || ! $this->points->has($issueId)) {
            throw ValidationException::withMessages(['source' => 'Pilih poin A-1 dari proyek dan tahun yang sama.']);
        }
        $response = collect($this->contents('T')['responses'] ?? [])->firstWhere('case_issue_id', $issueId);
        $conflict = $response && (($response['needs_confirmation'] ?? false)
            || ($response['disputed_amount'] ?? null) !== ($point['disputed_amount'] ?? null)
            || ($response['amount_type'] ?? null) !== ($point['amount_type'] ?? null)
            || $response['title'] !== $point['title'] || $response['number'] !== $point['number']);
        $row = [
            'title' => $point['title'], 'number' => $point['number'], 'disputed_amount' => $point['disputed_amount'] ?? null,
            'accepted_amount' => $conflict ? null : ($response['accepted_amount'] ?? null),
        ];
        $base = ['A-1' => [
            'Poin' => $row['number'].' · '.$row['title'],
            'Pertanyaan DJP' => $point['djp_question'] ?? 'Belum dicatat',
            'Jenis nilai' => CaseIssue::AMOUNTS[$point['amount_type'] ?? ''] ?? 'Belum teridentifikasi',
            'Fakta' => $point['facts'] ?? null, 'Asumsi' => $point['assumptions'] ?? null,
            'Simpulan sementara' => $point['preliminary_conclusion'] ?? null, 'Kebutuhan data' => $point['client_needs'] ?? null,
        ]];
        if ($response) {
            $base['T-1'] = $conflict ? ['Sikap kantor' => 'Data berbeda dari A-1. Konfirmasikan kembali tanggapan.'] : [
                'Sikap kantor' => WorkingPaperIssueResponse::STANCES[$response['stance']],
                'Argumentasi' => $response['argument'] ?? null,
            ];
        }

        $files = $this->contents('B')['items'] ?? [];
        $ids = CaseEvidence::where('project_id', $this->paper->project_id)->whereIn('id', array_column($files, 'id'))->pluck('id')->flip();
        $choices = $uncountable = $attachments = [];
        $revisionId = $this->sheets->get('B')?->visibleRevision(null)?->id;
        foreach ($files as $file) {
            $code = $file['index_code'];
            if (! $ids->has($file['id']) || ! in_array($issueId, $file['issue_ids'] ?? [], true)
                || ! preg_match('/^B-\d+$/D', $code) || blank($file['proves'] ?? null)) {
                continue;
            }
            $attached = ! empty($file['has_file']) || ! empty($file['archive']['path']);
            $choices[$code] = ['Asal' => CaseEvidence::ORIGINS[$file['origin']] ?? 'Tidak diketahui',
                'Lampiran' => $attached ? 'Tertaut' : 'Belum tertaut', 'Keterangan bukti' => $file['proves']];
            if ($attached) {
                $attachments[$code] = ['project' => $this->paper->project_id, 'evidence' => $file['id'],
                    'revision' => $revisionId];
            }
            if (! $attached || $file['origin'] === 'djp') {
                $uncountable[] = $code;
            }
        }
        foreach ($this->contents('D')['rows'] ?? [] as $i => $request) {
            if (! in_array($request['receipt'], ['fulfilled', 'waived', 'approved_without_document'], true)) {
                $choices['D-1/'.($i + 1)] = ['Permintaan' => $request['name'],
                    'Status' => DataRequestPaper::RECEIPTS[$request['receipt']] ?? 'Perlu ditinjau'];
            }
        }
        $choices += IssueSources::reconciliations(['E' => $this->contents('E'), 'K' => $this->contents('K')]);

        // These amounts are for local simulations only. S-1 has no automatic link to an issue.
        $existing = $this->paper->riskItems()->where('case_issue_id', $issueId)->orderBy('id')->get()->keyBy('id')->toArray();
        $penalties = [];
        foreach ($this->contents('S')['scenarios'] ?? [] as $scenario) {
            $penalties[$scenario['id']] = ['name' => $scenario['name'].' · '.$scenario['tax_period'],
                'principal' => $scenario['principal'], 'penalty' => $scenario['interest']];
        }
        $versions = $this->sheets->map(fn (WorkingPaper $sheet) => $sheet->only(['id', 'tax_year', 'status', 'lock_version', 'revision_number']))->all();
        $client = $this->paper->project->client;
        $fingerprint = hash('sha256', serialize([$versions, $client->id, $client->name, $issueId, $row, $base, $choices,
            $attachments, $existing, $penalties, config('services.openai.model'), DocumentAnalysis::instructions('risk_review')]));
        $canCount = $row['disputed_amount'] !== null && in_array($point['amount_type'] ?? null, ['tax_base', 'tax_principal', 'turnover'], true);
        $base = WorkingPaperContext::redact($base, $client->name);
        $choices = WorkingPaperContext::redact($choices, $client->name);

        return compact('row', 'base', 'choices', 'canCount', 'uncountable', 'attachments', 'existing', 'penalties', 'fingerprint');
    }

    public function packet(array $source, array $selection): array
    {
        if (array_intersect($source['uncountable'], array_keys($selection['amounts']))) {
            throw ValidationException::withMessages(['selection' => 'Gunakan nominal hanya untuk lampiran pendukung selain surat DJP.']);
        }

        return IssueSources::packet($source, $selection['codes'], $selection['amounts'], (int) $this->paper->tax_year);
    }
}
