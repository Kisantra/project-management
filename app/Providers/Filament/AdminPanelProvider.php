<?php

namespace App\Providers\Filament;


use App\Filament\Pages\DailyTask\DailyTaskList;
use App\Filament\Pages\DailyTask\DailyTaskDashboard;
use App\Filament\Pages\TaxChat;
use App\Filament\Pages\ClientCommunication\Index;
use App\Support\Ui\Palette;
use Filament\FontProviders\GoogleFontProvider;
// use App\Filament\Resources\TaxReportResource\Pages\TaxReportDashboard;
use App\Http\Middleware\RedirectToProperPanelMiddleware;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Widgets;
use CharrafiMed\GlobalSearchModal\Customization\Position;
use Composer\InstalledVersions;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Factory;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Illuminate\View\View;
use Kisantra\Watchpost\Http\InjectBrowserScript;
use CharrafiMed\GlobalSearchModal\GlobalSearchModalPlugin;
use Devonab\FilamentEasyFooter\EasyFooterPlugin;
use Cmsmaxinc\FilamentErrorPages\FilamentErrorPagesPlugin;
use Illuminate\Support\HtmlString;
use Filament\Navigation\NavigationGroup;
use Filament\Support\Enums\MaxWidth;
use Kenepa\Banner\BannerPlugin;
use Njxqlus\FilamentProgressbar\FilamentProgressbarPlugin;
use Leandrocfe\FilamentApexCharts\FilamentApexChartsPlugin;
use EightCedars\FilamentInactivityGuard\FilamentInactivityGuardPlugin;
use Edwink\FilamentUserActivity\FilamentUserActivityPlugin;
use Moataz01\FilamentNotificationSound\FilamentNotificationSoundPlugin;

class AdminPanelProvider extends PanelProvider
{
    public function boot(Factory $views): void
    {
        // The top bar mounts this Livewire component on every staff page.
        // A published copy without an HTML root breaks the entire page.
        $views->creator('filament-panels::components.global-search.index', static function (View $view): void {
            if (filament()->getCurrentPanel()?->getId() === 'admin') {
                $view->setPath(InstalledVersions::getInstallPath('filament/filament').'/resources/views/components/global-search/index.blade.php');
            }
        });
    }

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('')
            ->login(\App\Filament\Auth\Login::class)
            ->colors(Palette::kisantra())
            ->globalSearch(\App\Support\Access\WorkspaceGlobalSearch::class)
            ->navigationGroups([
                'Project Management',
                'Tax Management',
                'Tugas Harian',
                'Client Management',
                'Standard Operating Procedures',
                'Master Data',
                'Administration',
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->discoverClusters(in: app_path('Filament/Clusters'), for: 'App\\Filament\\Clusters')
            ->pages([
                // TaxReportDashboard::class,
                DailyTaskDashboard::class,
                DailyTaskList::class,
                TaxChat::class,
                Index::class,
                // Pages\Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            ->widgets([
                Widgets\AccountWidget::class,
                Widgets\FilamentInfoWidget::class,
            ])
            ->sidebarFullyCollapsibleOnDesktop()
            ->sidebarWidth('17rem')
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
                InjectBrowserScript::class,
                \App\Http\Middleware\AuthorizePanelPath::class,
                
            ])
            ->maxContentWidth(MaxWidth::Full)
            ->databaseNotifications(
                fn() =>
                preg_match('/(android|iphone|ipad|mobile)/i', request()->header('User-Agent'))
            )
            ->plugins([
                FilamentNotificationSoundPlugin::make()
                    ->soundPath('/sounds/notification.mp3')
                    ->volume(0.8) // Volume (0.0 to 1.0)
                    ->showAnimation(true) // Show animation on notification badge
                    ->enabled(true), // Enable/disable the plugin
                FilamentInactivityGuardPlugin::make(),
                FilamentUserActivityPlugin::make(),
                \TomatoPHP\FilamentPWA\FilamentPWAPlugin::make(),
                FilamentApexChartsPlugin::make(),
                EasyFooterPlugin::make()
                    ->withFooterPosition('sidebar.footer')  
                    ->withSentence(new HtmlString('<img src="' . asset('images/Logo/Logo Vertical.png') . '" style="margin-right:.5rem;" alt="Laravel Logo" width="20" height="20"> Kisantra Management')),
                GlobalSearchModalPlugin::make(),
                BannerPlugin::make()
                    ->persistsBannersInDatabase(),
                FilamentProgressbarPlugin::make()->color('#1790b5'),
                FilamentErrorPagesPlugin::make(),
            ])
            ->renderHook(
                'panels::body.end',
                fn() => view('filament.components.patch-notes-modal-hook'),
            )
            ->renderHook(
                'panels::body.end',
                fn() => view('filament.components.push-device-modal'),
            )
            ->renderHook(
                'panels::user-menu.profile.after',
                fn() => view('filament.components.patch-notes-menu-item'),
            )
            ->brandLogo(fn () => view('filament.brand.logo', [
                'workspaceLabel' => filament()->auth()->user()?->sidebarWorkspaceLabel(),
            ]))
            ->brandLogoHeight('2.25rem')
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->font('Manrope', provider: GoogleFontProvider::class)
            ->authMiddleware([
                RedirectToProperPanelMiddleware::class,
                Authenticate::class,
            ]);
    }
}
