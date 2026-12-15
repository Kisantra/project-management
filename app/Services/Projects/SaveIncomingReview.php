<?php

declare(strict_types=1);

namespace App\Services\Projects;

use App\Models\CaseEvidence;
use App\Models\CaseIssue;
use App\Models\Project;
use App\Models\User;
use App\Services\AI\IncomingContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class SaveIncomingReview
{
    /** Persist the approved team note, optional receipt change and selected B links atomically. */
    public static function save(IncomingContext $before, User $user, array $selection, string $hash, array $review, array $form): array
    {
        return DB::transaction(function () use ($before, $user, $selection, $hash, $review, $form) {
            $project = Project::lockForUpdate()->findOrFail($before->paper->project_id);
            $papers = $project->workingPapers()->orderBy('id')->lockForUpdate()->get();
            $d = $papers->find($before->paper->id) ?? abort(404);
            $d->setRelation('project', $project);
            $d->requestGroup()->lockForUpdate()->first();
            DataRequestPaper::lockRequestSources($d);
            CaseIssue::where('project_id', $project->id)->lockForUpdate()->get(['id']);
            $evidence = CaseEvidence::where('project_id', $project->id)->orderBy('id')->lockForUpdate()->get();
            $context = new IncomingContext($d->id, $user, $before->rowKey);
            $packet = $context->packet($selection['files'], $selection['points'], false);
            if (! hash_equals($hash, $packet['fingerprint'])) {
                throw ValidationException::withMessages(['files' => 'Dokumen atau sumber berubah. Periksa ulang sebelum menyimpan.']);
            }
            $data = Validator::make($form, [
                'receipt' => ['required', Rule::in(array_keys($context->receipts($review)))],
                'date' => 'exclude_if:receipt,keep|required|date_format:Y-m-d|before_or_equal:today',
                'note' => 'required|string|max:2400', 'evidence' => 'present|array|max:5',
                'evidence.*' => ['string', 'distinct', Rule::in(array_keys($review['files']))],
            ], [
                'receipt.*' => 'Pilih status yang tersedia untuk hasil ini.',
                'date.*' => 'Periksa tanggal diterima. Gunakan tanggal hari ini atau sebelumnya.',
                'note.*' => 'Isi catatan tim hingga 2.400 karakter.',
                'evidence.*.*' => 'Pilih kembali berkas yang sudah diperiksa.',
            ])->validate();
            $indices = [];
            $next = 1 + (int) $evidence->max(fn (CaseEvidence $file) => (int) substr($file->index_code, 2));
            foreach ($data['evidence'] as $code) {
                if (! $context->canLink($code)) {
                    throw ValidationException::withMessages(['evidence' => 'Berkas tidak tersedia untuk dicatat di B.']);
                }
                $values = Validator::make([
                    'note' => $form['notes'][$code] ?? null, 'links' => $form['links'][$code] ?? null,
                ], [
                    'note' => 'required|string|max:3000', 'links' => 'present|array|max:25',
                    'links.*' => ['distinct', 'string', Rule::in($selection['points'])],
                ], ['note.*' => "Lengkapi catatan $code hingga 3.000 karakter.", 'links.*.*' => 'Gunakan poin yang ikut diperiksa.'])->validate();
                $source = $context->files[$code];
                $existing = $evidence->firstWhere($context->field, $source['id']);
                $file = $existing ?? new CaseEvidence([
                    'project_id' => $project->id, 'name' => mb_substr(basename($source['name']), 0, 255),
                    'index_code' => 'B-'.$next++, 'origin' => 'client', $context->field => $source['id'],
                ]);
                $note = trim($values['note']);
                $prior = trim((string) $file->proves);
                $combined = str_contains($prior, $note) ? $prior : trim($prior."\n\n".$note);
                if (mb_strlen($combined) > 3000) {
                    throw ValidationException::withMessages(['notes' => "Catatan $code dan catatan lama di B melebihi 3.000 karakter. Ringkas tambahan."]);
                }
                $file->proves = $combined;
                $file->save();
                $issueIds = array_map(fn ($point) => $context->points[$point]['id'], $values['links']);
                $file->issues()->syncWithoutDetaching($issueIds);
                $indices[$code] = $file->index_code;
            }
            if ($indices) {
                $context->index->prepared_by ??= $user->id;
                $context->index->lock_version++;
                $context->index->save();
                if ($context->source?->editable()) {
                    $context->source->increment('lock_version');
                }
            }
            $paper = $context->paper;
            if ($data['receipt'] !== 'keep') {
                $group = $paper->requestGroup;
                $item = $group->requirements()->where('client_id', $project->client_id)->findOrFail($context->row['id']);
                $item->update(['receipt_status' => $data['receipt'], 'received_at' => $data['date']]);
                DataRequestPaper::refreshPortalAfterCommit($group);
            }
            $sources = [];
            foreach ($review['files'] as $code => $finding) {
                $sources[] = ['id' => $context->files[$code]['id'], 'name' => $context->files[$code]['name'],
                    'refs' => array_values(array_unique(array_column($finding['citations'], 'label')))];
            }
            $content = $paper->content ?? [];
            $content['upload_reviews'][$context->rowKey] = [
                'note' => trim($data['note']), 'reviewed_by' => $user->id, 'reviewed_at' => now()->toDateTimeString(),
                'sources' => $sources, 'receipt' => $data['receipt'], 'fingerprint' => $hash,
            ];
            $paper->content = $content;
            $paper->prepared_by ??= $user->id;
            $paper->lock_version++;
            $paper->save();
            $project->logActivity('working_paper_updated', 'D-1 · Meninjau '.count($sources).' lampiran permintaan '.$context->rowKey.($indices ? ' dan mencatat bukti '.implode(', ',$indices) : '').'.');

            return $indices;
        });
    }
}
