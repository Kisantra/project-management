<?php

namespace App\Http\Controllers;

use App\Models\Workspace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class WorkspaceAvatarController extends Controller
{
    public function __invoke(Request $request, string $photo): BinaryFileResponse
    {
        $user = $request->user();
        $workspaces = $user->canManageWorkspaces() ? Workspace::query() : Workspace::availableTo($user);
        abort_unless($workspaces->where('avatar_path', $photo)->exists(), 404);

        $disk = Storage::disk(Workspace::AVATAR_DISK);
        abort_unless($disk->exists($photo), 404);

        return response()->file($disk->path($photo), [
            'Cache-Control' => 'private, no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ])->setPrivate();
    }
}
