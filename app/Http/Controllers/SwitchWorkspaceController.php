<?php

namespace App\Http\Controllers;

use App\Models\Workspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SwitchWorkspaceController extends Controller
{
    public function __invoke(Request $request, int $workspace): RedirectResponse
    {
        $user = $request->user();
        $selected = Workspace::availableTo($user)->findOrFail($workspace);
        $user->forceFill(['active_workspace_id' => $selected->id])->saveQuietly();

        return redirect()->route('filament.admin.pages.dashboard');
    }
}
