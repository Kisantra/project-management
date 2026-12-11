<?php

namespace Tests\Feature\Access;

use App\Filament\Pages\DailyTask\DailyTaskDashboard;
use App\Filament\Pages\DailyTask\DailyTaskList;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;

class DailyTaskNavigationTest extends AccessTestCase
{
    public static function navigationCases(): array
    {
        return [
            'admin with both permissions' => ['admin', true, [], true, true],
            'super-admin' => ['super-admin', false, [], true, true],
            'dashboard hidden by workspace' => ['admin', true, ['daily-task-dashboard'], false, true],
            'admin without permissions' => ['admin', false, [], false, false],
            'staff with both permissions' => ['staff', true, [], false, true],
            'staff without permissions' => ['staff', false, [], false, false],
            'staff list hidden by workspace' => ['staff', true, ['daily-task-list'], false, false],
        ];
    }

    #[DataProvider('navigationCases')]
    public function test_daily_task_sidebar_links(string $role, bool $grantPermissions, array $hiddenMenus, bool $showDashboard, bool $showList): void
    {
        if ($grantPermissions) {
            $this->makeRoleWith($role, [
                'daily-task.dashboard.*' => 'daily-task-dashboard',
                'daily-task.list.*' => 'daily-task-list',
            ]);
        }
        $user = $this->makeUser($role);
        $this->enterFixtureWorkspace($user)->update(['hidden_menus' => $hiddenMenus]);
        $this->actingAs($user);

        $html = $this->get('/')->assertOk()->getContent();
        $links = (new Crawler($html))->filter('.fi-sidebar a[href]')->extract(['href']);
        foreach ([DailyTaskDashboard::getUrl() => $showDashboard, DailyTaskList::getUrl() => $showList] as $url => $visible) {
            $this->assertSame($visible, in_array($url, $links, true), $url);
            if ($visible) {
                $this->get($url)->assertOk();
            }
        }
    }
}
