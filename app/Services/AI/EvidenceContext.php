<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Models\CaseEvidence;
use App\Models\CaseIssue;
use App\Models\User;
use App\Models\WorkingPaper;
use App\Services\Projects\ExplanationPaper;
use App\Services\Projects\ResponsePaper;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final readonly class EvidenceContext
{
    public const MAX_BYTES = 10 * 1024 * 1024;

    public WorkingPaper $paper;

    public ?WorkingPaper $source;

    public Collection $points;

    public Collection $files;

    public function __construct(int $paperId, ?User $user)
    {
        $paper = WorkingPaper::with('project.client')->findOrFail($paperId);
        $project = $paper->project;
        abort_unless(WorkingPaperContext::enabled() && $user && $project && $project->client
            && $paper->index_code === 'B' && $paper->type === 'evidence_index' && $paper->editable()
            && WorkingPaper::canView($project, $user) && ExplanationPaper::canWrite($project, $user)
            && $project->status !== 'completed' && $project->client->status !== 'Inactive', 403);
        $this->paper = $paper;
        $this->source = ResponsePaper::source($paper);

        $fields = ['id', 'number', 'title', 'djp_question', 'amount_type', 'disputed_amount'];
        $points = CaseIssue::where('project_id', $project->id)->orderBy('number');
        if (! $this->source) {
            $this->points = collect();
        } elseif ($revision = $this->source->visibleRevision(null)) {
            $ids = $points->pluck('id');
            $this->points = collect($revision->snapshot['points'])->whereIn('id', $ids)
                ->map(fn ($row) => Arr::only($row, $fields))->keyBy('id');
        } else {
            $this->points = $points->whereIn('id', $this->source->explanations()->select('case_issue_id'))
                ->get($fields)->map->toArray()->keyBy('id');
        }

        $this->files = CaseEvidence::where('project_id', $project->id)
            ->with(['issues:id', 'clientDocument:id,file_path,client_id', 'submittedDocument.requiredDocument.projectStep'])
            ->get()->sortBy('index_code', SORT_NATURAL)->keyBy('id');
    }

    /** A local upload belongs to this project. Linked documents must still belong to the same client or project. */
    public function format(CaseEvidence $file): ?string
    {
        [$disk, $path] = $file->location();
        if (! $path || ! preg_match('/^B-[0-9]+$/D', $file->index_code) || str_contains($path, '..')) {
            return null;
        }
        if ($disk === 'local') {
            if (! str_starts_with($path, "working-papers/{$this->paper->project_id}/")) {
                return null;
            }
        } elseif ($file->client_document_id) {
            if (! $file->clientDocument || $file->clientDocument->client_id != $this->paper->project->client_id || $file->submitted_document_id) {
                return null;
            }
        } elseif ($file->submittedDocument?->requiredDocument?->projectStep?->project_id != $this->paper->project_id) {
            return null;
        }
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if ($extension === 'txt' && str_ends_with(strtolower($file->name), '.csv')) {
            return 'csv';
        }

        return in_array($extension, ['pdf', 'xlsx', 'csv'], true) ? $extension : null;
    }

    /** Rebuild on preview, in the worker, and under the project lock at save time. */
    public function packet(int $issueId, array $ids, bool $parse = true): array
    {
        $point = $this->points->get($issueId);
        abort_unless($point && count($ids) >= 1 && count($ids) <= 5, 422);
        $selection = $this->files->only($ids);
        abort_unless($selection->count() === count($ids), 403);

        $case = [
            'tahun_pajak' => $this->paper->tax_year, 'poin' => $point['number'], 'judul' => $point['title'],
            'pertanyaan' => $point['djp_question'], 'jenis_nilai' => CaseIssue::AMOUNTS[$point['amount_type']],
            'nominal_djp' => $point['disputed_amount'],
        ];
        $version = [
            $this->paper->project->only(['id', 'client_id', 'department_id']),
            $this->paper->only(['id', 'lock_version', 'status']), $this->source->only(['id', 'lock_version', 'status', 'revision_number']),
            $point, config('services.openai.model'), DocumentAnalysis::instructions('evidence'),
        ];
        $files = [];
        foreach ($selection as $file) {
            $code = $file->index_code;
            $type = $this->format($file);
            if (! $type) {
                throw ValidationException::withMessages(['files' => "$code tidak dapat digunakan. Periksa akses dan jenis berkas."]);
            }
            [$disk, $path] = $file->location();
            $files[$code] = ['id' => $file->id, 'name' => $file->name, 'origin' => $file->origin, 'disk' => $disk, 'path' => $path,
                'format' => $type, 'version' => [$file->getAttributes(), $file->issues->modelKeys()]];
        }

        return EvidencePacket::build($case, $version, $files, $parse);
    }
}
