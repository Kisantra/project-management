<?php

// This entry point is installed in the share's own directory on the Kisantra web host.
// The release, original workbook and review state live outside the document root.
use App\Http\Controllers\DepartmentChecklistController;
use App\Services\DepartmentChecklist\SharedChecklist;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Routing\RouteCollection;

$token = basename(__DIR__);
if (! preg_match('/\A[a-f0-9]{48}\z/', $token)) {
    http_response_code(404);
    exit;
}

$site = dirname(__DIR__, 4);
$release = $site.'/storage/app/private/shared-checklist-runtime';
require $site.'/vendor/autoload.php';
require $release.'/ChecklistWorkbook.php';
require $release.'/SharedChecklist.php';
require $release.'/DepartmentChecklistController.php';

$app = require $site.'/bootstrap/app.php';
$request = Request::capture();
$app->instance('request', $request);
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

$config = $app->make('config');
$config->set('app.debug', false);
$config->set('session.cookie', 'kisantra_checklist_session');
$config->set('session.driver', 'file');
$config->set('session.secure', true);
$config->set('session.http_only', true);
$config->set('session.same_site', 'lax');

$base = '/bersama/checklist-departemen/';
$url = $base.$token.'/';
$views = $app->make('view');
$views->prependLocation($release.'/views');
$views->composer('shared-checklist', static function ($view) use ($url, $base) {
    $view->with([
        'stylesheet' => $base.'shared-checklist.css',
        'script' => $base.'shared-checklist.js',
        'exportUrl' => $url.'?ekspor=1',
        'updateUrlFor' => static fn (string $id): string => $url.'index.php?proyek='.rawurlencode($id),
        'updateMethod' => 'POST',
    ]);
});

// Only this physical index uses this router. The host application's routes stay untouched.
$router = $app->make('router');
$router->setRoutes(new RouteCollection);
$path = $request->getPathInfo();
$router->middleware('web')->group(function () use ($router, $path, $token) {
    $router->get($path, function (Request $request, SharedChecklist $store, DepartmentChecklistController $page) use ($token) {
        return $request->boolean('ekspor') ? $page->export($store, $token) : $page->show($store, $token);
    })->middleware('throttle:45,1');

    $router->post($path, function (Request $request, SharedChecklist $store, DepartmentChecklistController $page) use ($token) {
        $id = $request->query('proyek');
        abort_unless(is_string($id) && ctype_digit($id), 404);

        return $page->update($request, $store, $token, $id);
    })->middleware('throttle:120,1');
});
$response = $kernel->handle($request);
$response->send();
$kernel->terminate($request, $response);

