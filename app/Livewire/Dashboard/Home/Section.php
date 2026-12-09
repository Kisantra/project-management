<?php

namespace App\Livewire\Dashboard\Home;

use App\Filament\Pages\Dashboard;
use App\Models\User;
use App\Services\Dashboard\HomeDashboard;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Livewire\Component;

/**
 * One lazily loaded block of the main dashboard. The page decides which blocks
 * to place; access is checked again here, so a block never renders data the
 * user may not see.
 */
#[Lazy]
class Section extends Component
{
    /** block => [HomeDashboard method, who may see it: all | tax | team] */
    public const SECTIONS = [
        'compliance' => ['taxCompliance', 'tax'],
        'agenda' => ['agenda', 'all'],
        'portfolio' => ['projectPortfolio', 'all'],
        'flow' => ['projectFlow', 'all'],
        'status' => ['projectStatus', 'all'],
        'workload' => ['teamWorkload', 'team'],
        'ontime' => ['onTimeTrend', 'tax'],
        'ppn' => ['ppnPosition', 'tax'],
        'clients' => ['topClients', 'tax'],
        'activity' => ['activity', 'all'],
        'activity-calendar' => ['activityCalendar', 'all'],
    ];

    #[Locked]
    public string $section = 'activity';

    #[Locked]
    public string $scope = HomeDashboard::KANTOR;

    public static function allowed(string $section, string $scope, ?User $user): bool
    {
        if (! $user || (in_array($section, ['portfolio', 'flow', 'status', 'workload'], true) && $user->departmentBlocks('projects'))) {
            return false;
        }

        return match (self::SECTIONS[$section][1] ?? null) {
            'all' => true,
            'tax' => Dashboard::canSeeTax($user),
            // Everyone may see their own workload; the whole team needs the old Project Dashboard access.
            'team' => $scope === HomeDashboard::SAYA || Dashboard::canSeeTeam($user),
            default => false,
        };
    }

    public function placeholder(array $params = []): View
    {
        return view('livewire.dashboard.home.placeholder', ['section' => $params['section'] ?? $this->section]);
    }

    #[Renderless]
    public function activityDay(string $date, int $page = 1): ?array
    {
        $user = auth()->user();
        abort_unless($user && $this->section === 'activity-calendar' && self::allowed($this->section, $this->scope, $user), 403);

        try {
            return HomeDashboard::for($user, $this->scope)->activityDay($date, $page);
        } catch (QueryException $exception) {
            report($exception);

            return null;
        }
    }

    public function render(): View
    {
        $user = auth()->user();

        if (! self::allowed($this->section, $this->scope, $user)) {
            return view('livewire.dashboard.home.hidden');
        }

        $home = HomeDashboard::for($user, $this->scope);
        $method = self::SECTIONS[$this->section][0];

        try {
            $data = $method === 'agenda' ? $home->agenda(Dashboard::canSeeTax($user)) : $home->{$method}();
        } catch (QueryException $exception) {
            report($exception);

            return view('livewire.dashboard.home.unavailable');
        }

        return view('livewire.dashboard.home.' . $this->section, [
            'data' => $data,
            'mine' => $home->isMine(),
        ]);
    }
}
