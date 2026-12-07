<?php

namespace App\Http\Controllers;

use App\Exports\WorkingPapers\ProjectPaperExport;
use App\Exports\WorkingPapers\WorkingPaperPdf;
use App\Models\Project;
use App\Models\WorkingPaper;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class WorkingPaperPdfController extends Controller
{
    public function __invoke(Request $request, Project $project): Response
    {
        abort_unless(WorkingPaper::canView($project, $request->user()), 403);
        $codes = $request->validate([
            'sheets' => ['required', 'array', 'min:1', 'max:'.count(WorkingPaper::SHEETS)],
            'sheets.*' => ['bail', 'required', 'string', 'distinct:strict', Rule::in(array_keys(WorkingPaper::SHEETS))],
        ])['sheets'];

        $sheets = ProjectPaperExport::sheets($project, $codes);
        abort_if(count($sheets) !== count($codes), 404, 'Pilihan lembar telah berubah. Buka kembali tab Kertas Kerja.');
        $name = Str::slug(Str::limit($project->name, 80, '')) ?: 'proyek-'.$project->id;

        return WorkingPaperPdf::document($sheets)->download('Kertas-kerja_'.$name.'_'.today()->format('Y-m-d').'.pdf')
            ->header('Cache-Control', 'private, no-store');
    }
}
