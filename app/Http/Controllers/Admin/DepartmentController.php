<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DepartmentController extends Controller
{
    public function index(): View
    {
        return view('admin.departments.index', [
            'departments' => Department::with('manager')->withCount(['users' => fn ($q) => $q->where('is_active', true)])->orderBy('name')->get(),
            'managers' => User::active()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Department::create($this->validated($request));

        return back()->with('status', 'Department added.');
    }

    public function update(Request $request, Department $department): RedirectResponse
    {
        $department->update($this->validated($request, $department));

        return back()->with('status', 'Saved '.$department->name.'.');
    }

    public function destroy(Department $department): RedirectResponse
    {
        if ($department->users()->exists()) {
            return back()->withErrors(['department' => 'Move the people in '.$department->name.' to another department first.']);
        }
        $department->delete();

        return back()->with('status', 'Department removed.');
    }

    private function validated(Request $request, ?Department $department = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('departments')->ignore($department)],
            'code' => ['nullable', 'string', 'max:20', Rule::unique('departments')->ignore($department)],
            'manager_id' => ['nullable', 'exists:users,id'],
        ]);
    }
}
