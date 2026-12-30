# Watchpost 28 · Staff dashboard search

[Event 56](https://watchpost.kisantra.com/errors/28) recorded a failed request to the staff dashboard on 7 December 2026 at 06:56 WITA. The page could fail before staff typed a search. In a local reproduction on `main` at `d9f1cad`, the dashboard returned **HTTP 500**. With this change, the same session loaded the dashboard and opened a project from search.

| Before · published search view with no root element | After · same local files and account |
|---|---|
| [![Dashboard returned HTTP 500](before.png)](before.png) | [![Staff dashboard showing the search field and project summary](dashboard.png)](dashboard.png) |

## How we located the failure

The trace records `Livewire\Exceptions\RootTagMissingFromViewException` while mounting a component from compiled Blade line 336 on release `680f465`. The trace omits the component name. Three details identify the likely mount.

1. Laravel's compiled filenames for the published Filament panel layout and top bar match the two frames surrounding the failure. The top bar maps to `resources/views/vendor/filament-panels/components/topbar/index.blade.php`.
2. Livewire's generated key `lw-762586855-0` identifies the first Livewire directive in that top bar. Both the recorded release and current main lock Filament 3.3.18 and Livewire 3.7.15.
3. Compiling the matching Filament template places `Filament\Livewire\GlobalSearch` at line 336. A search view containing just a Blade comment produces the same exception at that line. The database notification component mounts later.

The original server files are unavailable. A clean installation uses a valid template. The broken override is a **simulated deployment condition** that explains the trace. Watchpost already marked the group resolved and carried no screenshot or browser trail.

## Change and scope

[AdminPanelProvider](../../app/Providers/Filament/AdminPanelProvider.php) selects the installed Filament template for `filament-panels::components.global-search.index` on the admin panel. This gives Livewire the root element it needs on the first render, including when the query is empty.

The staff panel will ignore any published copy of that **one** template, even an intentional override. Check for local customizations there before release. Other templates, the client portal, the search modal, workspace permissions and the search provider keep their existing behavior. The fix does not delete server files or require a database migration.

## What staff can do

Orca captured these pages using a local database and fictional records. In **Tax Audit**, searching for `Arunika` found two clients and two projects. Opening **Pemeriksaan Arunika** led to the [project overview](project.png). After switching to **Tax Compliance**, where the client menu was hidden and those projects were outside the workspace, the same search returned no results.

| Tax Audit | Tax Compliance |
|---|---|
| [![Search results include two clients and two projects](search.png)](search.png) | [![Same search without access to those records](restricted.png)](restricted.png) |

## Verification

[TopbarSearchTest](../../tests/Feature/Access/TopbarSearchTest.php) supplies a disposable published view through Laravel's view namespace. It checks the real dashboard route, search results and clearing the field, workspace filtering, and the client panel's own view. Run it against a migrated, disposable MySQL test database with the frontend built.

```sh
vendor/bin/phpunit --filter TopbarSearchTest
vendor/bin/phpunit --filter 'TopbarSearchTest|WorkspaceBrandTest|HomeDashboardTest'
```

| Code under test | Result |
|---|---|
| Main alone and main with PRs 12, 28, 30, 31 and 32 | The dashboard returned 500 and search raised the missing-root exception. The portal control passed on both. |
| This branch | 3 new tests and 8 assertions passed. The focused run passed 26 tests and 262 assertions. |
| Full branch suite | 511 tests and 4,826 assertions passed. |
| This fix plus all five pending fixes in a disposable checkout | 557 tests and 4,932 assertions passed. |

The local build used PHP 8.4, MySQL 9.6 and Node 22. Vite, a clean Composer installation without development packages, package discovery and PHP syntax checks passed. The browser reproduction used cached configuration.

**Release check.** Sign in as staff, open the dashboard and search for a known project. Verify the result opens in its workspace, then repeat with a workspace where the project is unavailable. If another missing-root exception appears, compare the compiled view, line and Livewire key before changing a different component.
