<?php

namespace App\Http\Controllers;

use App\Services\DepartmentChecklist\SharedChecklist;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DepartmentChecklistController extends Controller
{
    private const HEADERS = [
        'Cache-Control' => 'private, no-store',
        'Referrer-Policy' => 'no-referrer',
        'X-Robots-Tag' => 'noindex, nofollow, noarchive',
    ];

    public function show(SharedChecklist $checklist, string $token): Response
    {
        $rows = collect($checklist->rows($token));

        return response()->view('shared-checklist', [
            'token' => $token, 'groups' => $rows->groupBy('sop'), 'counts' => $rows->countBy('choice'),
            'total' => $rows->count(), 'options' => SharedChecklist::OPTIONS,
        ], 200, self::HEADERS);
    }

    public function update(Request $request, SharedChecklist $checklist, string $token, string $project): JsonResponse
    {
        $data = $request->validate([
            'choice' => ['required', 'string', Rule::in(SharedChecklist::OPTIONS)],
            'version' => ['required', 'integer', 'min:0'],
        ]);
        $result = $checklist->choose($token, $project, $data['choice'], (int) $data['version']);

        return response()->json($result, $result['conflict'] ? 409 : 200, self::HEADERS);
    }

    public function export(SharedChecklist $checklist, string $token): BinaryFileResponse
    {
        return response()->download($checklist->export($token), 'Checklist Klien Aktif per SOP.xlsx', self::HEADERS)
            ->deleteFileAfterSend(true);
    }
}
