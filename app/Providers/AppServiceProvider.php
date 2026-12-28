<?php

namespace App\Providers;


use App\Models\DailyTask;
use App\Models\DailyTaskSubTask;
use App\Models\ProjectStatus;
use App\Models\ProjectStep;
use App\Models\TaxReport;
use App\Observers\DailyTaskObserver;
use App\Observers\DailyTaskSubTaskObserver;
use App\Observers\ProjectStatusObserver;
use App\Observers\ProjectStepObserver;
use App\Observers\TaxReportObserver;
use App\Support\Ui\PanelUpdates;
use Illuminate\Support\ServiceProvider;
use Illuminate\Database\Eloquent\Model;
use Filament\Notifications\Notification;
use Filament\Support\Assets\Js;
use Filament\Support\Facades\FilamentAsset;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Support\Facades\Blade;
use Filament\Notifications\Livewire\DatabaseNotifications;
use App\Models\Invoice;
use App\Observers\InvoiceObserver;
use Illuminate\Support\Facades\Vite;
use Livewire\Livewire;
use Illuminate\Support\Facades\Gate;
use App\Support\Access\PathPermission;
use App\Support\Ui\ContentVersionedJs;
use Composer\InstalledVersions;
use Illuminate\Support\Facades\View;
use Illuminate\View\View as BladeView;

class AppServiceProvider extends ServiceProvider
{
    public $singletons = [
        \Filament\Http\Responses\Auth\Contracts\LoginResponse::class => \App\Http\Responses\LoginResponse::class,
        \Filament\Http\Responses\Auth\Contracts\LogoutResponse::class => \App\Http\Responses\LogoutResponse::class,
    ];
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(\TomatoPHP\FilamentPWA\Http\Controllers\PWAController::class, \App\Http\Controllers\PwaManifestController::class);
        $this->app->scoped(\App\Support\ClientPortal\ClientContext::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Notifications\Events\NotificationSending::class,
            \App\Support\Access\WorkspaceNotification::beforeSending(...));

        $this->loadTranslationsFrom(base_path('lang'), 'kisantra');

        // Ensure the file cache directory tree exists on every boot.
        // Prevents "file_put_contents: No such file or directory" on Linux
        // servers where storage/framework/cache/data/ sub-folders are missing.
        if (config('cache.default') === 'file') {
            $cacheDataPath = config('cache.stores.file.path', storage_path('framework/cache/data'));
            if (!is_dir($cacheDataPath)) {
                mkdir($cacheDataPath, 0775, true);
            }
        }

        Model::unguard();

        // Super-admin passes every gate and policy check (was registered by
        // the old access plugin).
        Gate::before(fn ($user) => PathPermission::isSuperAdmin($user) ? true : null);

        Invoice::observe(InvoiceObserver::class);
        TaxReport::observe(TaxReportObserver::class);
        DailyTask::observe(DailyTaskObserver::class);
        ProjectStep::observe(ProjectStepObserver::class);
        ProjectStatus::observe(ProjectStatusObserver::class);
        // DailyTaskSubTask::observe(DailyTaskSubTaskObserver::class);

        DatabaseNotifications::trigger('filament.notifications.database-notifications-trigger');

        // A stale published copy on the server can break every Livewire toast.
        // Use the installed template for this view only, including saved notifications.
        View::creator('filament-notifications::notification', static function (BladeView $view): void {
            $view->setPath(InstalledVersions::getInstallPath('filament/notifications').'/resources/views/notification.blade.php');
        });

        Livewire::addPersistentMiddleware([\App\Http\Middleware\EnsureProjectWorkspace::class, \App\Http\Middleware\AuthorizePanelPath::class]);

        Livewire::listen('request', PanelUpdates::validate(...));
        Livewire::listen('update', PanelUpdates::guardInfolist(...));

        // Project creation forms can stay open in another tab while the user switches workspace.
        Livewire::listen('dehydrate', function ($component, $context) {
            if ($component instanceof \App\Filament\Resources\ProjectResource\Pages\CreateProject
                || $component instanceof \App\Filament\Resources\ClientIntakeResource\Pages\ProsesClientIntake
                || $component instanceof \App\Livewire\Client\Management\ProjekTab) {
                $context->addMemo('projectWorkspace', auth()->user()?->activeWorkspace()?->id);
            }
        });
        Livewire::listen('hydrate', function ($component, $memo) {
            if (array_key_exists('projectWorkspace', $memo)) {
                abort_unless($memo['projectWorkspace'] === auth()->user()?->activeWorkspace()?->id, 409,
                    'Workspace aktif sudah berubah. Muat ulang halaman untuk melanjutkan.');
            }
        });

        \Filament\Navigation\NavigationItem::configureUsing(function ($item) {
            $item->hidden(fn () => filament()->getCurrentPanel()?->getId() === 'admin' && auth()->user()?->departmentBlocks(
                \App\Models\Workspace::menuForPath((string) parse_url($item->getUrl() ?? '', PHP_URL_PATH))
            ));
        });
        Livewire::component('tax-report.ppn.bulk-invoice-ai-import', \App\Livewire\TaxReport\Ppn\BulkInvoiceAIImport::class);

        // FilamentAsset::register([
        //     Js::make('chart-js-plugins', Vite::asset('resources/js/filament-chart-js-plugins.js'))->module(),
        // ]);
        FilamentAsset::register([
            Js::make('filament-notification-sounds', __DIR__ . '/../../resources/js/filament-notification-sounds.js'),
            // Alpine data for the <x-kis.*> components (DESIGN.md).
            ContentVersionedJs::make('kis-ui', resource_path('js/kis-ui.js')),
            ContentVersionedJs::make('kisantra-chat', resource_path('js/kisantra-chat.js')),
            ContentVersionedJs::make('device-notifications', resource_path('js/device-notifications.js')),
            ContentVersionedJs::make('pwa-install', resource_path('js/pwa-install.js')),
        ]);

        FilamentView::registerRenderHook(
            PanelsRenderHook::SIDEBAR_FOOTER,
            fn () => auth()->check() ? view('filament.components.pwa-install-trigger') : '',
        );
        FilamentView::registerRenderHook(
            PanelsRenderHook::BODY_END,
            fn () => auth()->check() ? view('filament.components.pwa-install-guide') : '',
        );

        // BODY_END is also rendered on the login pages. This modal downloads,
        // removes and approves documents by raw ID, so it must never be handed
        // to a guest (see the boot() guard in GlobalDocumentModal as well).
        // Staff only: the client portal (/klien) never mounts it either.
        FilamentView::registerRenderHook(
            PanelsRenderHook::BODY_END,
            fn(): string => auth()->check() && filament()->getCurrentPanel()?->getId() === 'admin'
                ? Blade::render('@livewire(\'projects.modals.global-document-modal\')')
                : '',
        );

        // The client portal puts its company picker here instead (ClientPanelProvider).
        FilamentView::registerRenderHook(
            PanelsRenderHook::SIDEBAR_NAV_START,
            fn(): string => filament()->getCurrentPanel()?->getId() === 'admin'
                ? Blade::render('@livewire(\'profile.user-profile\')')
                : '',
        );

        FilamentView::registerRenderHook(
            PanelsRenderHook::GLOBAL_SEARCH_BEFORE,
            fn(): string => Blade::render('@livewire(\'notification.notification-button\')'),
        );
    }
}
