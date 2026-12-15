<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Models\CaseEvidence;
use App\Models\CaseIssue;
use App\Models\User;
use App\Models\WorkingPaper;
use App\Models\WorkingPaperIssueResponse;
use App\Services\Projects\ResponsePaper;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final class ResponseDraftContext
{
    public readonly WorkingPaper $paper;

    public readonly Collection $rows;

    private Collection $sheets;

    public function __construct(int $paperId, ?User $user)
    {
        $this->paper = WorkingPaper::with('project.client')->findOrFail($paperId);
        abort_unless($this->paper->index_code === 'T-1' && $this->paper->editable()
            && $this->paper->project?->client && WorkingPaperContext::enabled()
            && WorkingPaperContext::allowed($this->paper, $user), 403);

        $this->rows = collect(ResponsePaper::rows($this->paper))->keyBy('case_issue_id');
        $related = $this->paper->project->workingPapers()
            ->where('tax_year', $this->paper->tax_year)->whereIn('index_code', ['A-1', 'B', 'E-1', 'K-1'])->get();
        $this->sheets = WorkingPaper::inWorkspaceOrder($related);
    }

    private function contents(string $code): array
    {
        $sheet = $this->sheets->get($code);
        if (! $sheet) {
            return [];
        }
        $sheet->setRelation('project', $this->paper->project);

        return $sheet->visibleRevision(null)?->snapshot ?? $sheet->liveContents();
    }

    public function sources(int $issueId): array
    {
        $row = $this->rows->get($issueId);
        abort_unless($row, 403);
        $point = collect($this->contents('A')['points'] ?? [])->firstWhere('id', $issueId);
        if (! $point || blank($point['djp_question'] ?? null)) {
            throw ValidationException::withMessages(['source' => 'Lengkapi pertanyaan DJP di A-1 untuk poin dan tahun pajak yang sama.']);
        }
        if ($row['needs_confirmation'] || $point['title'] !== $row['title'] || ($point['disputed_amount'] ?? null) !== $row['disputed_amount']
            || ($point['amount_type'] ?? null) !== $row['amount_type'] || $point['number'] !== $row['number']) {
            throw ValidationException::withMessages(['source' => 'Poin atau nominal A-1 berubah. Periksa nilai DJP dan konfirmasikan kembali sikap di T-1.']);
        }
        $base = [
            'A-1' => [
                'Poin' => $point['number'].' · '.$point['title'], 'Pertanyaan DJP' => $point['djp_question'],
                'Jenis nilai' => CaseIssue::AMOUNTS[$row['amount_type']] ?? 'Belum teridentifikasi',
                'Fakta tercatat' => $point['facts'] ?? null, 'Asumsi' => $point['assumptions'] ?? null,
                'Simpulan sementara' => $point['preliminary_conclusion'] ?? null, 'Data yang dibutuhkan' => $point['client_needs'] ?? null,
            ],
            'T-1' => [
                'Sikap kantor' => WorkingPaperIssueResponse::STANCES[$row['stance']],
                'Argumentasi sebelumnya' => $row['argument'],
            ],
        ];
        $files = $this->contents('B')['items'] ?? [];
        $ids = CaseEvidence::where('project_id', $this->paper->project_id)->whereIn('id', array_column($files, 'id'))->pluck('id')->flip();
        $choices = [];
        foreach ($files as $file) {
            $code = $file['index_code'];
            if ($ids->has($file['id']) && in_array($issueId, $file['issue_ids'] ?? [], true)
                && preg_match('/^B-\d+$/D', $code) && filled($file['proves'] ?? null)) {
                $choices[$code] = ['Keterangan bukti' => $file['proves']];
            }
        }
        $choices += IssueSources::reconciliations(['E' => $this->contents('E'), 'K' => $this->contents('K')]);

        $versions = $this->sheets->values()->push($this->paper)->map(fn ($sheet) => $sheet->only([
            'id', 'project_id', 'tax_year', 'status', 'lock_version', 'revision_number', 'is_listed',
        ]))->all();
        $fingerprint = hash('sha256', serialize([$versions, $row, $base, $choices, $this->paper->project->client_id,
            $this->paper->project->client->name, config('services.openai.model'), DocumentAnalysis::instructions('response_draft')]));
        $canCount = $row['disputed_amount'] !== null && isset(CaseIssue::AMOUNTS[$row['amount_type']]) && $row['amount_type'] !== 'unspecified';
        $base = WorkingPaperContext::redact($base, $this->paper->project->client->name);
        $choices = WorkingPaperContext::redact($choices, $this->paper->project->client->name);

        return compact('row', 'base', 'choices', 'canCount', 'fingerprint');
    }

    public static function packet(array $sources, array $selected, array $amounts, int $year): array
    {
        return IssueSources::packet($sources, $selected, $amounts, $year);
    }
}
