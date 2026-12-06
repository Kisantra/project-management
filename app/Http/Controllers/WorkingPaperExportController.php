<?php

namespace App\Http\Controllers;

use App\Exports\WorkingPapers\ProjectWorkbook;
use App\Models\Project;
use App\Models\WorkingPaper;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class WorkingPaperExportController extends Controller
{
    public function __invoke(Request $request, Project $project): BinaryFileResponse
    {
        abort_unless(WorkingPaper::canView($project, $request->user()), 403);
        $workbook = ProjectWorkbook::forProject($project);
        abort_if(! $workbook->sheets(), 404, 'Belum ada lembar kerja yang ditampilkan.');
        $name = Str::slug(Str::limit($project->name, 80, '')) ?: 'proyek-'.$project->id;

        return Excel::download($workbook, 'Kertas-kerja_'.$name.'_'.today()->format('Y-m-d').'.xlsx',
            \Maatwebsite\Excel\Excel::XLSX, ['Cache-Control' => 'private, no-store']);
    }
}
