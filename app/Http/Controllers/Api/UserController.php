<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\Request;
use App\Models\Project;
use App\Support\Access\WorkspaceAuditActivity;

class UserController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            abort_unless($request->user()?->hasProjectWorkspace(), 403);
            $request->headers->set('Accept', 'application/json');
            return $next($request);
        });
    }

    public function show(Request $request)
    {
        try {
            // Validate date parameters if provided
            $request->validate([
                'start_date' => 'nullable|date',
                'end_date' => 'nullable|date|after_or_equal:start_date',
                'per_page' => 'nullable|integer|min:1|max:100'
            ]);

            $users = User::with($this->relations($request))->get();

            if ($users->isEmpty()) {
                return response()->json([
                    'success' => false,
                    'message' => 'No users found',
                    'data' => []
                ], 404)->header('Content-Type', 'application/json');
            }

            return response()->json([
                'success' => true,
                'message' => 'Users retrieved successfully',
                'data' => UserResource::collection($users)
            ])->header('Content-Type', 'application/json');
            
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error retrieving user data',
                'error' => $e->getMessage(),
            ], 500)->header('Content-Type', 'application/json');
        }
    }

    public function detail(Request $request, ?User $user = null)
    {
        try {
            // Validate parameters
            $request->validate([
                'start_date' => 'nullable|date',
                'end_date' => 'nullable|date|after_or_equal:start_date',
                'per_page' => 'nullable|integer|min:1|max:100',
                'email' => 'nullable|email'
            ]);

            // If email is provided, try to find user by email
            if ($request->has('email')) {
                $user = User::where('email', $request->email)->first();
                if (!$user) {
                    return response()->json([
                        'success' => false,
                        'message' => 'User not found with provided email',
                        'data' => null
                    ], 404)->header('Content-Type', 'application/json');
                }
            }

            // Ensure we have a valid user
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'User not found',
                    'data' => null
                ], 404)->header('Content-Type', 'application/json');
            }

            $user->load($this->relations($request));

            return response()->json([
                'success' => true,
                'message' => 'User details retrieved successfully',
                'data' => new UserResource($user)
            ])->header('Content-Type', 'application/json');
            
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error retrieving user details',
                'error' => $e->getMessage()
            ], 500)->header('Content-Type', 'application/json');
        }
    }

    private function relations(Request $request): array
    {
        $projects = Project::readableByStaff($request->user())->select('projects.id');
        $activities = WorkspaceAuditActivity::query($request->user())->select('activity_log.id');

        return [
            'roles', 'userClients', 'comments',
            'userProjects' => fn ($rows) => $rows->whereIn('project_id', $projects)->with('project.client'),
            'submittedDocuments' => fn ($rows) => $rows->whereHas('requiredDocument.projectStep',
                fn ($steps) => $steps->whereIn('project_id', $projects)),
            'activities' => fn ($rows) => $rows->whereIn('activity_log.id', $activities)
                ->when($request->filled('start_date'), fn ($q) => $q->whereDate('created_at', '>=', $request->start_date))
                ->when($request->filled('end_date'), fn ($q) => $q->whereDate('created_at', '<=', $request->end_date))
                ->latest(),
        ];
    }
}
