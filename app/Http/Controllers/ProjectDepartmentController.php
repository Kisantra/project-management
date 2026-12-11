<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Services\Projects\ProjectDepartmentAssignment;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ProjectDepartmentController extends Controller
{
    public function show(ProjectDepartmentAssignment $assignment): Response
    {
        return response()->view('project-departments', [
            'groups' => $assignment->groups(),
            'departments' => Department::orderBy('name')->orderBy('id')->pluck('name', 'id'),
        ], 200, ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer']);
    }

    public function apply(Request $request, ProjectDepartmentAssignment $assignment): Response
    {
        $data = $request->validate([
            'changes' => ['required', 'array', 'min:1'],
            'changes.*' => ['required', 'array:id,original_department_id,department_id'],
            'changes.*.id' => ['required', 'integer', 'min:1', 'distinct'],
            'changes.*.original_department_id' => ['present', 'nullable', 'integer', 'min:1'],
            'changes.*.department_id' => ['present', 'nullable', 'integer', 'min:1'],
        ]);
        $assignment->apply($data['changes']);

        return response()->noContent();
    }
}
