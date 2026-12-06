<?php

namespace App\Services\Projects;

use App\Models\Client;
use App\Models\ClientDocument;
use Illuminate\Support\Collection;

final class ClientDocumentFollowUp
{
    public static function forClient(Client $client): Collection
    {
        $files = $client->clientDocuments()->whereNotNull('file_path')->where('file_path', '!=', '')
            ->where(fn ($query) => $query->whereNotNull('requirement_id')->orWhereNotNull('sop_legal_document_id'))
            ->latest()->orderByDesc('id')
            ->get(['id', 'requirement_id', 'sop_legal_document_id', 'status', 'expired_at']);
        $requestFiles = $files->whereNotNull('requirement_id')->unique('requirement_id')->keyBy('requirement_id');
        $sopFiles = $files->whereNotNull('sop_legal_document_id')->unique('sop_legal_document_id')->keyBy('sop_legal_document_id');
        $rows = collect();

        $requests = $client->documentRequirements()->with('group:id,name,due_date')
            ->where(fn ($query) => $query->whereNull('group_id')->orWhereHas('group',
                fn ($group) => $group->where('client_id', $client->id)->active()))
            ->get();

        foreach ($requests as $request) {
            $receipt = $request->collectionStatus();
            $file = $requestFiles->get($request->id);
            if (in_array($receipt, ['waived', 'unavailable'], true)
                || ($receipt === 'fulfilled' && ($request->receipt_status !== null || $file === null))) {
                continue;
            }
            $status = $receipt === 'partial' ? 'partial' : self::fileAction($file);
            if ($status !== null) {
                $rows->put('req:'.$request->id, [
                    'name' => $request->name, 'source' => $request->group?->name ?? 'Permintaan klien',
                    'required' => $request->is_required, 'due' => $request->due_date ?? $request->group?->due_date,
                    'description' => $request->description, 'note' => $request->admin_notes,
                    'status' => $status,
                ]);
            }
        }

        foreach ($client->getApplicableSopDocuments()->where('is_required', true) as $sop) {
            $status = self::fileAction($sopFiles->get($sop->id));
            if ($status !== null) {
                $rows->put('sop:'.$sop->id, [
                    'name' => $sop->name, 'source' => 'SOP legal', 'required' => true, 'due' => null, 'status' => $status,
                    'description' => $sop->description, 'note' => null,
                ]);
            }
        }

        return $rows->sortBy(fn ($row) => [$row['due']?->toDateString() ?? '9999-12-31', mb_strtolower($row['name'])]);
    }

    private static function fileAction(?ClientDocument $file): ?string
    {
        return match (true) {
            $file === null => 'missing',
            $file->status === 'rejected' => 'rejected',
            $file->status === 'expired' || $file->expired_at?->lt(today()) => 'expired',
            default => null,
        };
    }
}
