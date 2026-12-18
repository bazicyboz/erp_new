<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\User;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $users = User::query()
            ->with(['department', 'roles'])
            ->when($request->string('q')->trim()->value(), function ($q, $term) {
                $q->where(fn ($w) => $w->where('name', 'like', "%$term%")
                    ->orWhere('email', 'like', "%$term%")
                    ->orWhere('employee_code', 'like', "%$term%"));
            })
            ->when($request->integer('department'), fn ($q, $id) => $q->where('department_id', $id))
            ->when($request->string('role')->value(), fn ($q, $role) => $q->role($role))
            ->when($request->string('status')->value(), fn ($q, $s) => $q->where('is_active', $s === 'active'))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        return view('admin.users.index', [
            'users' => $users,
            'departments' => Department::orderBy('name')->get(),
            'roles' => Role::orderBy('name')->pluck('name'),
        ]);
    }

    public function create(): View
    {
        return view('admin.users.form', $this->formData(new User(['is_active' => true])));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $password = $data['password'] ?: Str::password(14, symbols: false);

        $user = User::create([...$data, 'password' => $password]);
        $user->syncRoles($data['roles']);
        AuditLog::record('roles_changed', $user, [], ['roles' => $data['roles']], 'Roles set for '.$user->name);

        $message = 'Added '.$user->name.'.';
        if (! $data['password']) {
            $message .= ' Their temporary password is '.$password.' and it is shown only once.';
        }

        return redirect()->route('admin.users.index')->with('status', $message);
    }

    public function edit(User $user): View
    {
        return view('admin.users.form', $this->formData($user));
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $this->validated($request, $user);

        if ($user->is($request->user()) && ! $data['is_active']) {
            return back()->withErrors(['is_active' => 'You can\'t switch off your own account.'])->withInput();
        }
        $directors = User::role(config('erp.protected_role'))->where('is_active', true)->pluck('id');
        $losingDirector = $directors->contains($user->id)
            && (! in_array(config('erp.protected_role'), $data['roles'], true) || ! $data['is_active']);
        if ($losingDirector && $directors->count() === 1) {
            return back()->withErrors(['roles' => 'This is the only active Director. Give someone else the Director role first.'])->withInput();
        }

        if (! $data['password']) {
            unset($data['password']);
        }
        $oldRoles = $user->getRoleNames()->sort()->values()->all();
        $user->update($data);
        $user->syncRoles($data['roles']);
        $newRoles = collect($data['roles'])->sort()->values()->all();
        if ($oldRoles !== $newRoles) {
            AuditLog::record('roles_changed', $user, ['roles' => $oldRoles], ['roles' => $newRoles], 'Roles changed for '.$user->name);
        }

        return redirect()->route('admin.users.index')->with('status', 'Saved changes to '.$user->name.'.');
    }

    private function formData(User $user): array
    {
        return [
            'user' => $user,
            'departments' => Department::orderBy('name')->get(),
            'managers' => User::active()->whereKeyNot($user->id)->orderBy('name')->get(['id', 'name']),
            'roles' => Role::orderBy('name')->pluck('name'),
        ];
    }

    private function validated(Request $request, ?User $user = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users')->ignore($user)],
            'employee_code' => ['nullable', 'string', 'max:20', Rule::unique('users')->ignore($user)],
            'job_title' => ['nullable', 'string', 'max:100'],
            'hourly_cost' => ['nullable', 'string', 'max:20', function ($attr, $value, $fail) {
                if (filled($value) && ! Money::isValid($value)) {
                    $fail('Type an amount like 150 or 150.00.');
                }
            }],
            'phone' => ['nullable', 'string', 'max:30'],
            'department_id' => ['nullable', 'exists:departments,id'],
            'manager_id' => ['nullable', 'exists:users,id', Rule::notIn([$user?->id])],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', 'exists:roles,name'],
            'password' => ['nullable', Password::min(10)->mixedCase()->numbers()],
        ], [
            'roles.required' => 'Pick at least one role.',
        ]);
        $data['email'] = Str::lower($data['email']);
        $data['hourly_cost'] = filled($data['hourly_cost'] ?? null) ? Money::parse($data['hourly_cost']) : null;
        $data['is_active'] = $request->boolean('is_active');
        $data['password'] = $data['password'] ?? null;

        return $data;
    }
}
