<?php

namespace App\Support\Access;

use Illuminate\Support\Facades\DB;

/** Recover the record referenced by notifications written before workspace IDs were stored. */
final class LegacyNotificationWorkspace
{
    public static function references(array $data): array
    {
        if (isset($data['workspace_project_id']) || isset($data['workspace_event_id'])) {
            return [];
        }
        foreach ($data['actions'] ?? [] as $action) {
            $url = $action['url'] ?? '';
            $path = parse_url($url, PHP_URL_PATH) ?? '';
            parse_str(parse_url($url, PHP_URL_QUERY) ?? '', $params);
            if (preg_match('~(?:^|/)projects/(\d+)(?:/|$)~', $path, $m)) {
                return ['workspace_project_id' => (int) $m[1]];
            }
            if (basename($path) === 'kalender' && isset($params['event'])) {
                return ['workspace_event_id' => (int) $params['event']];
            }
            if (($action['event'] ?? null) === 'openDocumentModal' || isset($params['task'])) {
                $document = ($action['event'] ?? null) === 'openDocumentModal';
                $id = $document ? ($action['eventData'][0] ?? 0) : $params['task'];
                $projectId = DB::table(($document ? 'required_documents' : 'tasks').' as item')
                    ->join('project_steps as step', 'step.id', '=', 'item.project_step_id')
                    ->where('item.id', (int) $id)->value('step.project_id');

                return ['workspace_project_id' => (int) $projectId];
            }
        }

        // Some old templates only recorded a name or a batch total. Human names cannot identify a project reliably.
        $title = $data['title'] ?? '';
        $projectTitles = ['Penugasan Proyek', 'Penghapusan dari Proyek', 'Penugasan PIC', 'PIC Dihapus',
            'Anda Ditugaskan sebagai PIC', 'Project Assignment', 'Project Removal', 'New Project Assigned', 'Project Updated'];
        if (in_array($title, $projectTitles, true)
            || preg_match('~<strong>(Project|Proyek):</strong>~i', $data['body'] ?? '')) {
            return ['workspace_project_id' => 0];
        }

        return [];
    }
}
