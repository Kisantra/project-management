<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Models\CaseEvidence;
use App\Models\CaseIssue;
use App\Models\ClientDocument;
use App\Models\SubmittedDocument;
use App\Models\User;
use App\Models\WorkingPaper;
use App\Services\Projects\DataRequestPaper;
use App\Services\Projects\ResponsePaper;
use Illuminate\Validation\ValidationException;

final readonly class IncomingContext
{
    public WorkingPaper $paper;

    public ?WorkingPaper $source;

    public ?WorkingPaper $index;

    public array $row;

    public array $points;

    public array $files;

    public array $request;

    public string $version;

    public string $field;

    public bool $own;

    public function __construct(int $paperId, ?User $user, public string $rowKey)
    {
        $paper = $this->paper = (new DataRequestContext($paperId, $user))->paper;
        $project = $paper->project;
        $group = $paper->requestGroup;
        $row = collect(DataRequestPaper::contents($paper)['rows'])->first(fn (array $entry) => DataRequestPaper::rowKey($entry) === $rowKey);
        if (! $row || ! $row['files'] || $row['receipt'] === 'waived'
            || ($group && ($group->status !== 'active' || $group->client_id != $project->client_id || $group->year != $paper->tax_year))) {
            throw ValidationException::withMessages(['files' => 'Periksa tautan dokumen, status grup dan tahun pajak D-1. Muat ulang halaman jika sumber berubah.']);
        }
        $this->row = $row;
        $checklist = isset($row['step_id']);
        $this->own = ! $checklist && $row['source'] === null && $group;
        $this->field = $checklist ? 'submitted_document_id' : 'client_document_id';
        $this->index = $project->workingPapers()->where('tax_year', $paper->tax_year)->where('index_code', 'B')
            ->where('type', 'evidence_index')->where('is_listed', true)->first();
        $this->source = ResponsePaper::source($paper);
        $a = $this->source?->visibleRevision(null)?->snapshot ?? $this->source?->liveContents();
        $points = [];
        $available = CaseIssue::where('project_id', $project->id)->whereIn('id', array_column($a['points'] ?? [], 'id'))->pluck('id')->flip();
        foreach ($a['points'] ?? [] as $item) {
            if ($available->has($item['id'])) {
                $points['P'.$item['number']] = ['id' => $item['id'], 'title' => $item['title'], 'question' => $item['djp_question'] ?? ''];
            }
        }
        $this->points = $points;
        // Only use the attachment IDs already resolved through D-1, including explicitly linked sources.
        $ids = array_column($row['files'], 'id');
        $docs = ($checklist ? SubmittedDocument::where('required_document_id', $row['id'])
            : ClientDocument::where('client_id', $project->client_id)->where('requirement_id', $row['id']))
            ->whereIn('id', $ids)->get()->keyBy('id');
        $existing = CaseEvidence::where('project_id', $project->id)->whereIn($this->field, $ids)->with('issues:id')->get()->keyBy($this->field);
        $files = [];
        foreach ($row['files'] as $i => $entry) {
            $doc = $docs->get($entry['id']);
            if (! $doc || ! $doc->file_path) {
                throw ValidationException::withMessages(['files' => 'Daftar berkas berubah. Muat ulang sumber.']);
            }
            $evidence = $existing->get($doc->id);
            $type = strtolower(pathinfo($doc->file_path, PATHINFO_EXTENSION));
            if ($type === 'txt' && str_ends_with(strtolower($entry['name']), '.csv')) {
                $type = 'csv';
            }
            $files['U'.($i + 1)] = [
                'id' => $doc->id, 'name' => $entry['name'], 'format' => $type, 'path' => $doc->file_path, 'disk' => 'public',
                'origin' => $evidence?->origin ?? 'client', 'index' => $evidence?->index_code,
                'eligible' => in_array($type, ['pdf', 'xlsx', 'csv', 'jpg', 'jpeg', 'png'], true) && ! str_contains($doc->file_path, '..'),
                'uploaded' => $doc->created_at?->toDateString(), 'status' => $entry['status'] ?? null,
                'version' => [$doc->getRawOriginal('updated_at'), $evidence?->getAttributes(), $evidence?->issues->modelKeys()],
            ];
        }
        $this->files = $files;
        $this->request = WorkingPaperContext::redact([
            'tahun_pajak' => $paper->tax_year, 'dokumen' => $row['name'], 'keterangan' => $row['description'] ?? '',
        ], $project->client->name);
        $fields = ['id', 'tax_year', 'status', 'revision_number', 'lock_version', 'is_listed'];
        $this->version = hash('sha256', serialize([
            $project->only(['id', 'client_id', 'department_id']), $project->client->name, $paper->only($fields),
            $group?->only(['id', 'status', 'client_id', 'year']), $this->source?->only($fields), $this->index?->only($fields),
            $row, $files, $points, config('services.openai.model'), DocumentAnalysis::instructions('incoming'),
        ]));
    }

    public function canIndex(): bool
    {
        return (bool) $this->index?->editable();
    }

    public function canLink(string $code): bool
    {
        $file = $this->files[$code] ?? null;

        return $file && $this->canIndex() && $file['origin'] !== 'djp'
            && ! in_array($file['status'], ['rejected', 'expired'], true)
            && ! in_array($this->row['receipt'], ['rejected', 'expired'], true);
    }

    public function receipts(array $review): array
    {
        $options = ['keep' => 'Pertahankan status saat ini'];
        if (! $this->own || ! in_array($review['status'], ['complete', 'partial'], true)) {
            return $options;
        }
        $options['partial'] = 'Sebagian diterima';
        if ($review['status'] === 'complete' && ! $review['manual'] && count($review['files']) === count($this->files)
            && ! array_intersect(['rejected', 'expired'], array_column($this->files, 'status'))) {
            $options['fulfilled'] = 'Diterima lengkap';
        }

        return $options;
    }

    public function packet(array $selected, array $pointKeys, bool $parse = true): array
    {
        $files = $this->only($this->files, $selected, 5);
        $points = $this->only($this->points, $pointKeys, 25);
        if (! $files || in_array(false, array_column($files, 'eligible'), true)) {
            throw ValidationException::withMessages(['files' => 'Pilih 1–5 berkas PDF, XLSX, CSV, JPG atau PNG yang tersedia.']);
        }
        $questions = array_map(fn (array $p) => ['judul' => $p['title'], 'pertanyaan' => $p['question']], $points);
        $case = $this->request + [
            'poin' => WorkingPaperContext::redact($questions, $this->paper->project->client->name),
            'semua_lampiran_dipilih' => count($files) === count($this->files),
        ];
        if (strlen(json_encode($case, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)) > 64000) {
            throw ValidationException::withMessages(['files' => 'Pilih lebih sedikit poin. Teks sumber terlalu panjang.']);
        }

        return EvidencePacket::build($case, [$this->version, $case], $files, $parse);
    }

    private function only(array $available, array $keys, int $limit): array
    {
        if (! array_is_list($keys) || count($keys) > $limit || count(array_filter($keys, 'is_string')) !== count($keys)
            || count(array_unique($keys)) !== count($keys) || array_diff($keys,array_keys($available))) {
            throw ValidationException::withMessages(['files' => 'Periksa pilihan berkas dan poin. Pilih maksimal 5 berkas dan 25 poin yang tersedia.']);
        }

        return array_intersect_key($available,array_flip($keys));
    }
}
