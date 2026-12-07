<?php

use App\Filament\Pages\ProjectDetails;
use App\Http\Controllers\WorkingPaperFileController;
use App\Http\Controllers\WorkingPaperExportController;
use App\Http\Controllers\WorkingPaperPdfController;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Support\Facades\Route;
/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

Route::get('/welcome', function () {
    return view('welcome');
});

Route::get('/projects/{project}/kertas-kerja/ekspor-excel', WorkingPaperExportController::class)
    ->whereNumber('project')
    ->middleware(Authenticate::class)
    ->name('projects.working-papers.export');

Route::get('/projects/{project}/kertas-kerja/ekspor-pdf', WorkingPaperPdfController::class)
    ->whereNumber('project')
    ->middleware(Authenticate::class)
    ->name('projects.working-papers.pdf');

Route::get('/projects/{project}/lembar-a/poin/{point}/lampiran/{evidence}/{revision?}', [WorkingPaperFileController::class, 'explanationEvidence'])
    ->whereNumber(['project', 'point', 'evidence', 'revision'])
    ->middleware(Authenticate::class)
    ->name('projects.explanation.file');

Route::get('/projects/{project}/lembar-b/lampiran/{evidence}/{revision?}', [WorkingPaperFileController::class, 'evidence'])
    ->whereNumber(['project', 'evidence', 'revision'])
    ->middleware(Authenticate::class)
    ->name('projects.evidence.file');

Route::get('/projects/{project}/lembar-d/berkas/{source}/{document}/{revision?}', [WorkingPaperFileController::class, 'requestDocument'])
    ->whereIn('source', ['client', 'checklist'])
    ->whereNumber(['project', 'document', 'revision'])
    ->middleware(Authenticate::class)
    ->name('projects.requests.file');

Route::get('/projects/{project}/dokumen-legal/{document}', [WorkingPaperFileController::class, 'clientDocument'])
    ->whereNumber(['project', 'document'])
    ->middleware(Authenticate::class)
    ->name('projects.legal.file');

Route::get('/download/pph-example', function () {
    $examplePath = storage_path('app/examples/IncomeTaxExample.xlsx');
    
    if (file_exists($examplePath)) {
        return response()->download($examplePath, 'Contoh_Import_PPh.xlsx');
    }
    
    abort(404, 'File contoh tidak ditemukan');
})->name('download.pph.example')->middleware('auth');

// Route::get('/admin/projects/{record}', ProjectDetails::class)->name('filament.pages.project_details');

// Route::get('/storage/download-all', [App\Http\Controllers\StorageDownloadController::class, 'downloadAll'])
//     ->name('storage.download-all')
//     ->middleware(['auth', 'verified']);

// The Project Dashboard and Dashboard Pajak pages were merged into the main
// dashboard (2026-11). Keep old bookmarks working.
Route::redirect('/project-dashboard', '/');
Route::redirect('/dashboard-tax-report', '/');

// The client portal's single tabbed page became one page per section (2026-11).
Route::redirect('/klien/dashboard-client', '/klien/ringkasan');
