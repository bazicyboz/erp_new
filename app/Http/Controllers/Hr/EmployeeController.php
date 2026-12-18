<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\NumberSeries;
use App\Models\User;
use App\Services\Leave;
use App\Services\Payroll;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class EmployeeController extends Controller
{
    public function __construct(private Leave $leave, private Payroll $payroll) {}

    public function index(Request $request): View
    {
        $status = $request->query('status', 'active');
        $employees = Employee::with('user.department')
            ->when($status !== 'all', fn ($q) => $q->where('status', $status === 'left' ? 'left' : 'active'))
            ->join('users', 'users.id', '=', 'employees.user_id')->orderBy('users.name')->select('employees.*')->get();
        $today = $this->leave->today();
        $expiring = Employee::with('user')->active()->get()
            ->flatMap(fn (Employee $e) => collect($e->expiringDocuments($today))->map(fn ($d) => $d + ['employee' => $e]))
            ->sortBy('date')->values();

        return view('hr.staff.index', [
            'employees' => $employees,
            'status' => $status,
            'expiring' => $expiring,
            'activeCount' => Employee::active()->count(),
            'today' => $today,
            'withoutRecord' => User::active()->whereDoesntHave('employee')->orderBy('name')->get(['id', 'name']),
            'monthlyCost' => (int) Employee::active()->get()->sum(fn ($e) => $e->monthlyPay()),
            'seesPay' => self::seesPay($request->user()),
        ]);
    }

    public function show(Request $request, Employee $employee): View
    {
        $employee->load(['user.department', 'user.manager']);
        $today = $this->leave->today();

        return view('hr.staff.show', [
            'e' => $employee,
            'today' => $today,
            'balance' => $this->leave->balance($employee),
            'pending' => $this->leave->pendingDays($employee),
            'gratuity' => $this->payroll->gratuity($employee, $employee->leaving_date ?? $today),
            'months' => $this->leave->serviceMonths($employee, $employee->leaving_date ?? $today),
            'leave' => $employee->leaveRequests()->with('decider')->latest('start_date')->take(15)->get(),
            'payslips' => $employee->payrollLines()->with('run')->whereHas('run', fn ($q) => $q->where('status', '!=', 'draft'))
                ->get()->sortByDesc(fn ($l) => $l->run->year * 100 + $l->run->month)->take(12),
            'seesPay' => self::seesPay($request->user()),
            'types' => LeaveRequest::TYPES,
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        $people = User::active()->whereDoesntHave('employee')->orderBy('name')->get(['id', 'name', 'email']);
        if ($people->isEmpty()) {
            return redirect()->route('hr.staff.index')->withErrors(['user_id' => 'Everyone with a user account already has a staff record. Add the person on the Users screen first.']);
        }

        return view('hr.staff.form', ['e' => new Employee(['user_id' => $request->integer('user') ?: null]), 'people' => $people]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, null);
        $employee = DB::transaction(function () use ($data) {
            $user = User::findOrFail($data['user_id']);
            if (! $user->employee_code) {
                $user->forceFill(['employee_code' => NumberSeries::take('employee')])->save();
            }

            return Employee::create($data);
        });

        return redirect()->route('hr.staff.show', $employee)->with('status', 'Staff record added.');
    }

    public function edit(Employee $employee): View
    {
        return view('hr.staff.form', ['e' => $employee->load('user'), 'people' => collect([$employee->user])]);
    }

    public function update(Request $request, Employee $employee): RedirectResponse
    {
        $employee->update($this->validated($request, $employee));

        return redirect()->route('hr.staff.show', $employee)->with('status', 'Staff record saved.');
    }

    public static function seesPay(User $user): bool
    {
        return $user->canAny(['payroll.run', 'payroll.approve', 'hr.manage']);
    }

    private function validated(Request $request, ?Employee $employee): array
    {
        $data = $request->validate([
            'user_id' => $employee ? ['prohibited'] : ['required', Rule::exists('users', 'id'), Rule::unique('employees', 'user_id')],
            'nationality' => ['nullable', 'string', 'max:60'],
            'joining_date' => ['required', 'date'],
            'probation_end_date' => ['nullable', 'date', 'after_or_equal:joining_date'],
            'contract_end_date' => ['nullable', 'date', 'after_or_equal:joining_date'],
            'visa_expiry' => ['nullable', 'date'],
            'emirates_id_expiry' => ['nullable', 'date'],
            'passport_expiry' => ['nullable', 'date'],
            'payment_method' => ['required', Rule::in(array_keys(Employee::PAYMENT_METHODS))],
            'person_code' => ['nullable', 'digits:14'],
            'bank_routing_code' => ['nullable', 'digits:9'],
            'iban' => ['nullable', 'string', 'max:34'],
            'basic_salary' => ['required', 'string', 'max:20'],
            'housing_allowance' => ['nullable', 'string', 'max:20'],
            'transport_allowance' => ['nullable', 'string', 'max:20'],
            'other_allowance' => ['nullable', 'string', 'max:20'],
            'annual_leave_days' => ['required', 'integer', 'between:30,60'],
            'leave_balance_as_of' => ['nullable', 'date', 'after_or_equal:joining_date'],
            'leave_opening_balance' => ['nullable', 'numeric', 'between:-60,365'],
            'status' => ['required', Rule::in(['active', 'left'])],
            'leaving_date' => ['nullable', 'required_if:status,left', 'date', 'after_or_equal:joining_date'],
            'leaving_reason' => ['nullable', 'required_if:status,left', Rule::in(array_keys(Employee::LEAVING_REASONS))],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'person_code.digits' => 'The MOHRE personal number is 14 digits, from the labour card or work permit.',
            'bank_routing_code.digits' => 'The routing code is 9 digits.',
            'annual_leave_days.between' => 'The law gives at least 30 days a year. Type 30 or more.',
            'leaving_date.required_if' => 'Add the last working day.',
            'leaving_reason.required_if' => 'Say why they left.',
        ], [
            'joining_date' => 'joining date', 'basic_salary' => 'basic salary', 'leave_balance_as_of' => 'balance date',
        ]);

        $errors = [];
        foreach (['basic_salary', 'housing_allowance', 'transport_allowance', 'other_allowance'] as $field) {
            $value = $data[$field] ?? '';
            if (! Money::isValid($value) || Money::parse($value) < 0) {
                $errors[$field] = 'Type a monthly amount, like 12000.';
            } else {
                $data[$field] = Money::parse($value);
            }
        }
        if (! $errors && $data['basic_salary'] <= 0) {
            $errors['basic_salary'] = 'Add the basic salary. Gratuity and leave pay are worked out from it.';
        }
        if (filled($data['iban'] ?? null)) {
            $data['iban'] = strtoupper(str_replace(' ', '', $data['iban']));
            if (! Employee::validIban($data['iban'])) {
                $errors['iban'] = 'That isn\'t a valid UAE IBAN. It starts with AE and has 23 characters.';
            }
        }
        if ($data['payment_method'] === 'wps') {
            foreach (['person_code' => 'Add the MOHRE personal number to pay through WPS.', 'bank_routing_code' => 'Add the bank routing code to pay through WPS.', 'iban' => 'Add the IBAN to pay through WPS.'] as $field => $message) {
                if (blank($data[$field] ?? null) && ! isset($errors[$field])) {
                    $errors[$field] = $message;
                }
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        if ($data['status'] === 'active') {
            $data['leaving_date'] = $data['leaving_reason'] = null;
        }
        $data['leave_balance_as_of'] ??= null;
        $data['leave_opening_balance'] = $data['leave_balance_as_of'] ? (float) ($data['leave_opening_balance'] ?? 0) : 0;

        return $data;
    }
}
