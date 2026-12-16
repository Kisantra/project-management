<?php

use App\Filament\Pages\ProjectDetails;
use App\Http\Controllers\DepartmentChecklistController;
use App\Http\Controllers\ProjectDepartmentController;
use App\Http\Controllers\WorkingPaperFileController;
use App\Http\Controllers\WorkingPaperExportController;
use App\Http\Controllers\WorkingPaperPdfController;
use App\Http\Controllers\PushDeviceController;
use App\Http\Controllers\TaxChatController;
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

Route::prefix('bersama/departemen-proyek')->middleware('signed')
    ->controller(ProjectDepartmentController::class)->group(function () {
        Route::get('/', 'show')->name('project-departments.show');
        Route::patch('/', 'apply')->middleware('throttle:30,1')->name('project-departments.apply');
    });

Route::prefix('bersama/checklist-departemen/{token}')->where(['token' => '[a-f0-9]{48}'])
    ->name('shared-checklist.')->controller(DepartmentChecklistController::class)->group(function () {
        Route::get('/', 'show')->name('show');
        Route::patch('/proyek/{project}', 'update')->whereNumber('project')->middleware('throttle:120,1')->name('update');
        Route::get('/ekspor', 'export')->middleware('throttle:20,1')->name('export');
    });

Route::prefix('tax-chat')->middleware(Authenticate::class)->controller(TaxChatController::class)->group(function () {
    Route::get('/documents/{project}/{file}/{signature}', 'document')->whereNumber('project')
        ->where(['file' => '[a-f0-9]{64}', 'signature' => '[a-f0-9]{64}'])->middleware('throttle:60,1,chat-documents');
    Route::get('/sessions', 'index');
    Route::get('/sessions/{id}', 'show')->whereUuid('id');
    Route::match(['patch', 'delete'], '/sessions/{id}', 'update')->whereUuid('id');
    Route::post('/preview', 'preview')->middleware('throttle:60,1,chat-preview');
    Route::post('/stream', 'send')->middleware('throttle:10,1,chat-stream');
});

Route::middleware(Authenticate::class)->group(function () {
    Route::get('/workspace/foto/{photo}', \App\Http\Controllers\WorkspaceAvatarController::class)
        ->where('photo', '[a-zA-Z0-9]{40}\.(?:jpg|jpeg|png|webp)')->name('workspace.avatar');
    Route::post('/workspace/aktif/{workspace}', \App\Http\Controllers\SwitchWorkspaceController::class)
        ->whereNumber('workspace')->name('workspace.switch');
    Route::get('/notifikasi/perangkat', [PushDeviceController::class, 'state'])->name('push.device');
    Route::put('/notifikasi/perangkat', [PushDeviceController::class, 'store'])->middleware('throttle:30,1');
    Route::delete('/notifikasi/perangkat', [PushDeviceController::class, 'destroy']);
    Route::get('/notifikasi/kertas-kerja/{paper}', [PushDeviceController::class, 'open'])
        ->whereNumber('paper')->name('push.paper');
});

Route::get('/projects/{project}/sp2dk/{draft}/halaman/{page}', \App\Http\Controllers\Sp2dkPageController::class)
    ->whereNumber(['project', 'page'])->whereUuid('draft')
    ->middleware([Authenticate::class, 'throttle:90,1'])->name('projects.sp2dk.page');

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

Route::get('/projects/{project}/lembar-b/lampiran/{evidence}/halaman/{page}', \App\Http\Controllers\EvidencePageController::class)
    ->whereNumber(['project', 'evidence', 'page'])
    ->middleware([Authenticate::class, 'throttle:90,1'])->name('projects.evidence.page');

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
