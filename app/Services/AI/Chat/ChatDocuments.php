<?php

declare(strict_types=1);

namespace App\Services\AI\Chat;

use App\Models\CaseEvidence;
use App\Models\ClientDocument;
use App\Models\Project;
use App\Models\SubmittedDocument;
use App\Models\TaxConversation;
use App\Models\WorkingPaper;
use App\Services\AI\EvidencePacket;
use App\Services\Projects\DataRequestPaper;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

/** Resolve files again on selection, approval and opening a citation. The browser never supplies a path. */
final class ChatDocuments
{
    private array $files = [];

    private readonly Project $project;

    public function __construct(private readonly ChatWorkspace $workspace, int $projectId)
    {
        $project = $workspace->projects->get($projectId);
        abort_unless($project, 404);
        $this->project = $project;

        $papers = $project->workingPapers()->where('is_listed', true)->whereIn('index_code', ['B', 'D-1'])->get();
        foreach ($papers as $paper) {
            $paper->setRelation('project', $project);
            if ($paper->index_code === 'B') {
                $this->evidence($paper);
            } else {
                $this->requests($paper);
            }
        }
        $uploads = SubmittedDocument::whereHas('requiredDocument.projectStep', fn ($q) => $q->where('project_id', $projectId))
            ->with('requiredDocument:id,name')->orderByDesc('id')->get();
        foreach ($uploads as $upload) {
            $this->add('public', $upload->file_path, $upload->file_name, 'Daftar tugas · '.$upload->requiredDocument->name);
        }
        foreach ($project->newQuery()->findOrFail($projectId, ['deliverable_files'])->deliverable_files ?? [] as $file) {
            $this->add('public', $file['path'] ?? null, $file['name'] ?? '', 'Hasil proyek', 'office');
        }
    }

    public static function forContext(ChatWorkspace $workspace, ChatContext $context): ?self
    {
        $map = $context->projectMap();
        if (count($map) !== 1 || ! collect($context->links())->contains(fn ($link) => str_starts_with($link['url'], '/projects/'))) {
            return null;
        }

        return new self($workspace, (int) array_key_first($map));
    }

    private function evidence(WorkingPaper $paper): void
    {
        if ($revision = $paper->visibleRevision(null)) {
            foreach ($revision->snapshot['items'] ?? [] as $item) {
                $this->archive($item, $item['index_code'], $item['origin']);
            }
            return;
        }
        $items = CaseEvidence::where('project_id', $this->project->id)
            ->with(['clientDocument', 'submittedDocument.requiredDocument.projectStep'])->get();
        foreach ($items as $item) {
            if (! preg_match('/^B-[0-9]+$/D', $item->index_code)
                || ($item->client_document_id && $item->submitted_document_id)
                || ($item->client_document_id && $item->clientDocument?->client_id != $this->project->client_id)
                || ($item->submitted_document_id && $item->submittedDocument?->requiredDocument?->projectStep?->project_id != $this->project->id)) {
                continue;
            }
            [$disk, $path] = $item->location();
            $this->add($disk, $path, $item->name, 'Bukti '.$item->index_code, $item->origin);
        }
    }

    private function requests(WorkingPaper $paper): void
    {
        $revision = $paper->visibleRevision(null);
        if (! $revision && ($group = $paper->requestGroup) && ($group->status !== 'active'
            || $group->client_id != $this->project->client_id || $group->year != $paper->tax_year)) {
            return;
        }
        $data = $revision?->snapshot ?? DataRequestPaper::contents($paper);
        $requests = [];
        foreach ($data['rows'] ?? [] as $row) {
            if (($row['receipt'] ?? null) === 'waived') {
                continue;
            }
            foreach ($row['files'] ?? [] as $file) {
                if ($revision) {
                    $this->archive($file, 'D-1 · '.$row['name']);
                } elseif (! isset($row['step_id'])) {
                    // Checklist uploads are already selected through the project's steps.
                    $requests[$file['id']] = $row;
                }
            }
        }
        $docs = ClientDocument::where('client_id', $this->project->client_id)->whereKey(array_keys($requests))->get();
        foreach ($docs as $doc) {
            $row = $requests[$doc->id];
            if ($row['id'] == $doc->requirement_id) {
                $this->add('public', $doc->file_path, $doc->file_name, 'D-1 · '.$row['name']);
            }
        }
    }

    private function archive(array $item, string $source, string $origin = 'client'): void
    {
        if (isset($item['archive']['path'], $item['archive']['extension'])) {
            $this->add('local', $item['archive']['path'], $item['name'], $source.' · Arsip', $origin, $item['archive']['extension']);
        }
    }

    private function add(string $disk, ?string $path, ?string $name, string $source, string $origin = 'client', ?string $extension = null): void
    {
        if (! $path || str_contains($path, '..') || str_contains($path, '\\') || str_starts_with($path, '/')
            || ($disk === 'local' && ! str_starts_with($path, "working-papers/{$this->project->id}/"))) {
            return;
        }
        $format = strtolower($extension ?? pathinfo($path, PATHINFO_EXTENSION));
        $name = basename(str_replace('\\', '/', $name ?: $path));
        if ($format === 'txt' && str_ends_with(strtolower($name), '.csv')) {
            $format = 'csv';
        }
        if (! in_array($format, ['pdf', 'xlsx', 'csv', 'jpg', 'jpeg', 'png'], true) || ! isset(CaseEvidence::ORIGINS[$origin])) {
            return;
        }
        if (! str_ends_with(strtolower($name), '.'.$format)) {
            $name .= '.'.$format;
        }
        $id = $this->sign([$disk, $path]);
        if (! isset($this->files[$id]) && Storage::disk($disk)->fileExists($path)) {
            $this->files[$id] = compact('id', 'source', 'name', 'format', 'origin', 'disk', 'path');
        }
    }

    private function sign(array $data): string
    {
        return hash_hmac('sha256', serialize([$this->workspace->id, $this->workspace->user->id, $this->project->id,
            $this->project->client_id, $data]), config('app.key'));
    }

    public function catalog(string $question): array
    {
        $terms = collect(preg_split('/[^\pL\pN]+/u', mb_strtolower($question)))->unique()->filter(fn ($term) => mb_strlen($term) >= 3);
        $files = collect($this->files)->map(function ($file) use ($terms) {
            $text = mb_strtolower($file['name'].' '.$file['source']);
            $weight = $terms->filter(fn ($term) => str_contains($text, $term))->count();

            return Arr::only($file, ['id', 'source', 'name', 'format']) + ['relevance' => $weight];
        })->sortByDesc('relevance')->values()->all();

        return ['project' => $this->workspace->projectLabel($this->project), 'files' => $files];
    }

    public function prepare(array $ids, string $contextHash, string $question, ?TaxConversation $chat): array
    {
        abort_unless(array_is_list($ids) && count($ids) >= 1 && count($ids) <= 5 && count(array_unique($ids)) === count($ids), 422);
        $files = [];
        foreach ($ids as $index => $id) {
            abort_unless(isset($this->files[$id]), 409);
            $files['F'.($index + 1)] = $this->files[$id];
        }
        $packet = EvidencePacket::build(['lampiran_terpilih' => array_keys($files)], [], $files, true);
        $packet['fingerprint'] = $this->sign([$contextHash, $question, $chat?->id, $chat?->version, $packet['fingerprint']]);
        foreach ($packet['manifest'] as $code => $file) {
            $signature = $this->sign([$file['id'], $packet['digests'][$code]]);
            $packet['manifest'][$code]['url'] = "/tax-chat/documents/{$this->project->id}/{$file['id']}/$signature";
        }

        return $packet;
    }

    /** Only page and physical row IDs generated by the parser may become links. */
    public static function citations(string &$answer, ?array $packet): array
    {
        $links = [];
        $uncited = $packet['manifest'] ?? [];
        $answer = preg_replace_callback('~\[(F\d+(?:/[A-Z0-9]+)*)\]~i', static function ($match) use ($packet, &$links, &$uncited) {
            $ref = $match[1];
            $source = $packet['sources'][$ref] ?? null;
            if (! $source) {
                return '[rujukan berkas tidak tersedia]';
            }
            $file = $packet['manifest'][$source['code']];
            unset($uncited[$source['code']]);
            $page = $file['format'] === 'pdf' ? '#page='.$source['page'] : '';
            $links[$ref] = ['label' => $file['name'].' · '.$source['label'], 'url' => $file['url'].$page];

            return $match[0];
        }, $answer);
        // Remember which files were shared even if the answer cited no particular page or row.
        foreach ($uncited as $code => $file) {
            $links[$code] = ['label' => $file['name'].' · Lampiran', 'url' => $file['url']];
        }

        return $links;
    }

    public function open(string $id, string $signature): Response
    {
        $file = $this->files[$id] ?? null;
        abort_unless($file, 404);
        try {
            $bytes = EvidencePacket::read($file['disk'], $file['path'], 'sumber');
        } catch (ValidationException) {
            abort(404);
        }
        abort_unless(hash_equals($this->sign([$id, hash('sha256', $bytes)]), $signature), 404);
        $mime = match ($file['format']) {
            'pdf' => 'application/pdf', 'png' => 'image/png', 'jpeg', 'jpg' => 'image/jpeg',
            default => 'application/octet-stream',
        };
        $mode = $mime === 'application/octet-stream' ? 'attachment' : 'inline';

        return response($bytes, 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => HeaderUtils::makeDisposition($mode, $file['name'], 'dokumen.'.$file['format']),
            'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }
}
