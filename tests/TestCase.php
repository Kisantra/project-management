<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    protected function workspaceFixture(?\App\Models\Department $department = null): \App\Models\Workspace
    {
        $department ??= \App\Models\Department::firstOrCreate(['name' => 'Workspace pengujian']);

        return \App\Models\Workspace::firstOrCreate(['department_id' => $department->id], ['name' => $department->name]);
    }

    protected function enterFixtureWorkspace(\App\Models\User $user, ?\App\Models\Department $department = null): \App\Models\Workspace
    {
        $workspace = $this->workspaceFixture($department);
        $workspace->members()->syncWithoutDetaching([$user->id]);
        $user->forceFill(['active_workspace_id' => $workspace->id])->saveQuietly();

        return $workspace;
    }
}
