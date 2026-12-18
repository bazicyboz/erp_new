<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Services\Leave;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class LeaveController extends Controller
{
    public function __construct(private Leave $leave) {}

    public function mine(Request $request): View
    {
        $employee = $request->user()->employee;
        $today = $this->leave->today();

        return view('hr.leave.mine', [
            'employee' => $employee,
            'balance' => $employee ? $this->leave->balance($employee) : 0,
            'pending' => $employee ? $this->leave->pendingDays($employee) : 0,
            'takenThisYear' => $employee ? $this->leave->taken($employee, $today->copy()->startOfYear()) : 0,
            'requests' => $employee ? $employee->leaveRequests()->with('decider')->latest('start_date')->get() : collect(),
            'holidays' => Holiday::where('date', '>=', $today->toDateString())->orderBy('date')->take(5)->get(),
            'types' => LeaveRequest::TYPES,
            'today' => $today,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $employee = $request->user()->employee;
        abort_unless($employee, 403, 'You have no staff record yet. Ask HR to add one.');
        $leave = $this->leave->request($employee, $this->validated($request), $request->user());

        return redirect()->route('hr.leave.mine')->with('status', $leave->typeLabel().' for '.LeaveRequest::formatDays($leave->days).' sent for approval.');
    }

    /** HR records leave for someone, approved straight away: sick leave from a doctor's note, for example. */
    public function record(Request $request, Employee $employee): RedirectResponse
    {
        $leave = $this->leave->request($employee, $this->validated($request), $request->user(), true);

        return redirect()->route('hr.staff.show', $employee)->with('status', $leave->typeLabel().' recorded for '.LeaveRequest::formatDays($leave->days).'.');
    }

    public function cancel(Request $request, LeaveRequest $leave): RedirectResponse
    {
        $this->leave->cancel($leave, $request->user());

        return back()->with('status', 'Leave cancelled.');
    }

    public function approvals(Request $request): View
    {
        $user = $request->user();
        $today = $this->leave->today();
        $pending = LeaveRequest::with(['employee.user.department'])->where('status', 'pending')->orderBy('start_date')->get();

        return view('hr.leave.approvals', [
            'pending' => $pending->map(fn ($l) => [
                'leave' => $l,
                'canDecide' => $this->leave->canDecide($l, $user),
                'balance' => $l->type === 'annual' ? $this->leave->balance($l->employee, $l->end_date) : null,
            ]),
            'away' => $this->leave->away($today, $today->copy()->addDays(30)),
            'today' => $today,
        ]);
    }

    public function approve(Request $request, LeaveRequest $leave): RedirectResponse
    {
        $this->leave->approve($leave, $request->user());

        return back()->with('status', 'Leave approved for '.$leave->employee->displayName().'.');
    }

    public function reject(Request $request, LeaveRequest $leave): RedirectResponse
    {
        $data = $request->validate(['decision_note' => ['required', 'string', 'max:255']], [], ['decision_note' => 'reason']);
        $this->leave->reject($leave, $request->user(), $data['decision_note']);

        return back()->with('status', 'Request sent back to '.$leave->employee->displayName().' with your note.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'type' => ['required', Rule::in(array_keys(LeaveRequest::TYPES))],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date'],
            'reason' => ['nullable', 'string', 'max:255'],
        ], [], ['start_date' => 'first day', 'end_date' => 'last day', 'type' => 'type of leave']);
    }
}
