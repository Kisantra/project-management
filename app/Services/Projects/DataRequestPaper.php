<?php

namespace App\Services\Projects;

use App\Models\CaseEvidence;
use App\Models\ClientDocument;
use App\Models\ClientDocumentRequirement;
use App\Models\ClientRequirementGroup;
use App\Models\DataRequestPackage;
use App\Models\RequiredDocument;
use App\Models\SubmittedDocument;
use App\Models\WorkingPaper;
use App\Models\WorkingPaperRevision;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class DataRequestPaper
{
    public const TITLE = 'Checklist Permintaan Data';

    public const RECEIPTS = [
        'pending' => 'Diminta', 'fulfilled' => 'Diterima', 'partial' => 'Sebagian', 'unavailable' => 'Tidak tersedia',
    ];

    public const LETTERS = [
        'request' => 'Surat permintaan data', 'reminder_1' => 'Pengingat pertama',
        'reminder_2' => 'Pengingat kedua', 'finalization' => 'Berita acara finalisasi',
    ];

    public static function group(WorkingPaper $paper, int $userId): ClientRequirementGroup
    {
        return $paper->requestGroup()->where('client_id', $paper->project->client_id)->firstOrCreate([], [
            'name' => 'Permintaan data · '.mb_substr($paper->project->name, 0, 220),
            'client_id' => $paper->project->client_id, 'year' => $paper->tax_year,
            'created_by' => $userId, 'status' => 'active',
        ]);
    }

    public static function loadPackage(ClientRequirementGroup $group, DataRequestPackage $package, int $userId): int
    {
        $added = 0;
        foreach ($package->items as $item) {
            $row = $group->requirements()->firstOrCreate(['package_item_id' => $item->id], [
                'client_id' => $group->client_id, 'created_by' => $userId,
                'name' => $item->name, 'description' => $item->description, 'is_required' => $item->is_required,
                'status' => 'pending', 'receipt_status' => 'pending', 'due_date' => $group->due_date,
            ]);
            $added += (int) $row->wasRecentlyCreated;
        }

        return $added;
    }

    public static function undoPackage(ClientRequirementGroup $group, DataRequestPackage $package): int
    {
        return $group->requirements()->where('client_id', $group->client_id)
            ->whereIn('package_item_id', $package->items()->select('id'))
            ->where('status', 'pending')->where('receipt_status', 'pending')
            ->whereNull('received_at')->whereNull('admin_notes')->doesntHave('documents')->delete();
    }

    public static function clientGroups(int $clientId): Builder
    {
        return ClientRequirementGroup::where('client_id', $clientId)->whereNull('working_paper_id');
    }

    public static function clientRequests(int $clientId): Builder
    {
        return ClientDocumentRequirement::where('client_id', $clientId)
            ->where(fn ($q) => $q->whereNull('group_id')->orWhereIn('group_id', self::clientGroups($clientId)->select('id')));
    }

    public static function checklistDocuments(int $projectId): Builder
    {
        return RequiredDocument::whereHas('projectStep', fn ($q) => $q->where('project_id', $projectId));
    }

    public static function linkSources(WorkingPaper $paper, array $groupIds, array $requestIds, array $projectDocIds): bool
    {
        $clientId = $paper->project->client_id;
        if (self::clientGroups($clientId)->whereKey($groupIds)->lockForUpdate()->get(['id'])->count() !== count($groupIds)) {
            throw ValidationException::withMessages(['form.group_ids' => 'Ada grup yang sudah tidak tersedia untuk klien ini. Pilih ulang grup.']);
        }
        if (self::clientRequests($clientId)->whereKey($requestIds)->lockForUpdate()->get(['id'])->count() !== count($requestIds)) {
            throw ValidationException::withMessages(['form.request_ids' => 'Ada permintaan yang sudah tidak tersedia untuk klien ini. Pilih ulang permintaan.']);
        }

        if (self::checklistDocuments($paper->project_id)->whereKey($projectDocIds)->lockForUpdate()->get(['id'])->count() !== count($projectDocIds)) {
            throw ValidationException::withMessages(['form.checklist_ids' => 'Pilih dokumen dari checklist proyek ini.']);
        }

        $docs = $paper->linkedProjectDocuments()->sync($projectDocIds);
        $groups = $paper->linkedRequestGroups()->sync($groupIds);
        $requests = $paper->linkedRequirements()->sync($requestIds);

        return (bool) ($docs['attached'] || $docs['detached'] || $groups['attached'] || $groups['detached'] || $requests['attached'] || $requests['detached']);
    }

    private static function requestRows(WorkingPaper $paper): Builder
    {
        $clientId = $paper->project->client_id;
        $own = $paper->requestGroup()->where('client_id', $clientId)->select('id');
        $groups = $paper->linkedRequestGroups()->where('client_id', $clientId)
            ->whereNull('client_requirement_groups.working_paper_id')->select('client_requirement_groups.id');
        $singles = $paper->linkedRequirements()->select('client_document_requirements.id');
        $linked = self::clientRequests($clientId)
            ->where(fn ($q) => $q->whereIn('group_id', $groups)->orWhereIn('id', $singles))->select('id');

        return ClientDocumentRequirement::where('client_id', $clientId)
            ->where(fn ($q) => $q->whereIn('group_id', $own)->orWhereIn('id', $linked));
    }

    private static function linkedChecklist(WorkingPaper $paper): Builder
    {
        return self::checklistDocuments($paper->project_id)->whereIn('id',
            $paper->linkedProjectDocuments()->select('required_documents.id'));
    }

    /** Serialize publication with changes to receipt status and uploads on linked rows. */
    public static function lockRequestSources(WorkingPaper $paper): void
    {
        $ids = self::requestRows($paper)->orderBy('id')->lockForUpdate()->pluck('id');
        $docs = self::linkedChecklist($paper)->orderBy('id')->lockForUpdate()->pluck('id');
        ClientDocument::where('client_id', $paper->project->client_id)->whereIn('requirement_id', $ids)->lockForUpdate()->get(['id']);
        SubmittedDocument::whereIn('required_document_id', $docs)->lockForUpdate()->get(['id']);
    }

    public static function attachment(WorkingPaper $paper, string $source, int $id, ?WorkingPaperRevision $revision): array
    {
        if ($revision) {
            $files = collect($revision->snapshot['rows'])
                ->filter(fn ($row) => isset($row['step_id']) === ($source === 'checklist'))
                ->pluck('files')->collapse();
            $file = $files->firstWhere('id', $id);
            $path = $file['archive']['path'] ?? null;
            $name = $file['name'] ?? '';
            $disk = 'local';
        } else {
            $record = $source === 'checklist'
                ? SubmittedDocument::whereIn('required_document_id', self::linkedChecklist($paper)->select('id'))->findOrFail($id)
                : ClientDocument::where('client_id', $paper->project->client_id)
                    ->whereIn('requirement_id', self::requestRows($paper)->select('id'))->findOrFail($id);
            $path = $record->file_path;
            $name = $record->file_name;
            $disk = 'public';
        }
        abort_unless($path && Storage::disk($disk)->fileExists($path), 404);

        return [$disk, $path, basename(str_replace('\\', '/', $name))];
    }

    private static function fileEntry(WorkingPaper $paper, ClientDocument|SubmittedDocument $file, ?string $index, bool $archive): array
    {
        $entry = ['id' => $file->id, 'name' => $file->file_name, 'index' => $index];
        if ($file instanceof ClientDocument) {
            $entry['status'] = $file->status;
        }
        if ($archive && Storage::disk('public')->fileExists($file->file_path)) {
            $entry['archive'] = ExplanationPaper::archiveFile($paper, 'public', $file->file_path, $entry['name']);
        }

        return $entry;
    }

    private static function checklistRows(WorkingPaper $paper, bool $archive): array
    {
        $records = self::linkedChecklist($paper)
            ->with(['projectStep:id,name', 'submittedDocuments' => fn ($q) => $q->whereNotNull('file_path')->orderBy('created_at')->orderBy('id')])
            ->orderBy('required_documents.id')->get();
        $fileIds = $records->pluck('submittedDocuments')->flatten(1)->pluck('id');
        $indices = $fileIds->isEmpty() ? collect() : CaseEvidence::where('project_id', $paper->project_id)
            ->whereIn('submitted_document_id', $fileIds)->pluck('index_code', 'submitted_document_id');

        return $records->map(fn ($doc) => [
            'id' => $doc->id, 'name' => $doc->name, 'is_required' => (bool) $doc->is_required,
            'description' => $doc->description, 'admin_notes' => null, 'source' => $doc->projectStep->name,
            'step_id' => $doc->project_step_id, 'receipt' => match ($doc->status) {
                'approved' => 'fulfilled', 'approved_without_document' => 'approved_without_document',
                'uploaded', 'pending_review' => 'review', 'rejected' => 'rejected', default => 'pending',
            },
            'received_at' => $doc->submittedDocuments->last()?->created_at?->toDateString(),
            'files' => $doc->submittedDocuments->map(fn ($file) => self::fileEntry($paper, $file, $indices->get($file->id), $archive))->all(),
        ])->all();
    }

    public static function rowKey(array $row): string
    {
        return (isset($row['step_id']) ? 'checklist-' : 'client-').$row['id'];
    }

    public static function contents(WorkingPaper $paper, bool $archive = false): array
    {
        $group = $paper->requestGroup()->where('client_id', $paper->project->client_id)->first();
        $clientId = $paper->project->client_id;
        $linkedGroups = $paper->linkedRequestGroups()->where('client_id', $clientId)->whereNull('client_requirement_groups.working_paper_id')->pluck('name', 'client_requirement_groups.id');
        $rows = self::requestRows($paper)
            ->with(['group:id,name', 'documents' => fn ($q) => $q->where('client_id', $clientId)->whereNotNull('file_path')->orderBy('created_at')->orderBy('id')])
            ->orderBy('id')->get();
        $files = $rows->pluck('documents')->flatten(1);
        $evidence = $files->isEmpty() ? collect() : CaseEvidence::where('project_id', $paper->project_id)
            ->whereIn('client_document_id', $files->pluck('id'))->pluck('index_code', 'client_document_id');
        $items = $rows->map(function (ClientDocumentRequirement $row) use ($evidence, $group, $paper, $archive) {
            $source = $group && $row->group_id == $group->id ? null : ($row->group?->name ?? 'Dokumen klien');
            $receipt = $row->collectionStatus();
            if ($source !== null && $row->receipt_status === null && $receipt !== 'waived') {
                $receipt = match ($row->documents->last()?->status) {
                    'valid' => 'fulfilled', 'pending_review' => 'review', 'rejected' => 'rejected',
                    'expired' => 'expired', default => $receipt,
                };
            }

            return $row->only(['id', 'name', 'is_required', 'admin_notes', 'description']) + [
                'source' => $source, 'receipt' => $receipt,
                'review' => $source === null ? ($paper->content['request_reviews'][$row->id] ?? null) : null,
                'received_at' => $row->received_at?->toDateString(),
                'files' => $row->documents->map(fn ($doc) => self::fileEntry($paper, $doc, $evidence->get($doc->id), $archive))->all(),
            ];
        });
        $packages = DataRequestPackage::whereHas('items', fn ($q) => $q->whereIn('id', $rows->where('group_id', $group?->id)->pluck('package_item_id')->filter()))
            ->orderBy('name')->pluck('name', 'id')->all();
        $letters = $group?->letters()->orderBy('letter_date')->orderBy('id')->get()->map(fn ($letter) => $letter->only(['id', 'kind', 'letter_number', 'external_url']) + ['letter_date' => $letter->letter_date->toDateString()])->all() ?? [];
        $items = $items->concat(self::checklistRows($paper, $archive));
        $reviews = $paper->content['upload_reviews'] ?? [];
        if ($reviews) {
            $items = $items->map(fn (array $row) => $row + ['upload_review' => $reviews[self::rowKey($row)] ?? null]);
        }
        $complete = $items->where('receipt', 'fulfilled')->count();

        return [
            'header' => ['tax_year' => $paper->tax_year],
            'group' => ['name' => $group?->name, 'requested_at' => $group?->requested_at?->toDateString(),
                'due_date' => $group?->due_date?->toDateString(), 'kpp_due_date' => $group?->kpp_due_date?->toDateString()],
            'days_left' => $group?->due_date ? (int) today()->diffInDays($group->due_date, false) : null,
            'rows' => $items->all(), 'linked_groups' => $linkedGroups->values()->all(), 'packages' => $packages, 'letters' => $letters,
            'complete' => $complete, 'percent' => $items->isEmpty() ? 0 : (int) round($complete * 100 / $items->count()),
            'required_open' => $items->where('is_required', true)->whereNotIn('receipt', ['fulfilled', 'waived', 'approved_without_document'])->count(),
        ];
    }

    public static function refreshPortalAfterCommit(ClientRequirementGroup $group): void
    {
        DB::afterCommit(function () use ($group) {
            foreach ($group->client->userClients()->pluck('user_id') as $userId) {
                Cache::forget("client_requirements_{$userId}_{$group->client_id}");
                Cache::forget("overview_requirements_{$userId}_{$group->client_id}");
                Cache::forget("client_groups_{$userId}_{$group->client_id}");
                Cache::forget("client_doc_stats_{$userId}_{$group->client_id}");
            }
        });
    }
}
