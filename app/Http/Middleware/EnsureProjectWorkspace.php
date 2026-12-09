<?php

namespace App\Http\Middleware;

use App\Models\Project;
use App\Support\Access\PathPermission;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureProjectWorkspace
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless(PathPermission::allows($user, $request->path()), 403);

        // Livewire replays this check against the original page route for child components too.
        $record = $request->route('record');
        if ($record !== null) {
            $key = $record instanceof Project ? $record->getKey() : $record;
            abort_unless(Project::inStaffWorkspace($user)->whereKey($key)->exists(), 404);
        }

        return $next($request);
    }
}
