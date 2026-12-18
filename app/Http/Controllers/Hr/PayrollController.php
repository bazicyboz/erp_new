<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Company;
use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Services\Payroll;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PayrollController extends Controller
{
    public function __construct(private Payroll $payroll) {}

    public function index(): View
    {
        $today = now(Company::current()->timezone);
        $next = PayrollRun::orderByDesc('year')->orderByDesc('month')->first();
        $suggest = $next ? Carbon::create($next->year, $next->month, 1)->addMonth() : $today->copy()->startOfMonth();

        return view('hr.payroll.index', [
            'runs' => PayrollRun::with(['preparer', 'approver'])->withCount('lines')->orderByDesc('year')->orderByDesc('month')->paginate(24),
            'suggest' => $suggest,
            'payDate' => $suggest->copy()->endOfMonth()->subDays(2)->toDateString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'pay_date' => ['required', 'date'],
        ], [], ['month' => 'month', 'pay_date' => 'pay date']);
        [$year, $month] = array_map('intval', explode('-', $data['month']));
        $run = $this->payroll->create($year, $month, $data['pay_date'], $request->user());

        return redirect()->route('hr.payroll.show', $run)->with('status', 'Payroll for '.$run->periodLabel().' prepared from the staff records. Check each line, then ask Finance to approve it.');
    }

    public function show(Request $request, PayrollRun $run): View
    {
        $run->load(['lines.employee.user.department', 'preparer', 'approver', 'journalEntry', 'paymentEntry', 'paymentAccount']);
        $lines = $run->lines->sortBy(fn ($l) => $l->employee->displayName())->values();

        return view('hr.payroll.show', [
            'run' => $run,
            'lines' => $lines,
            'canApprove' => $this->payroll->canApprove($run, $request->user()),
            'sifProblems' => $run->status === 'draft' ? [] : $this->payroll->sifProblems($run),
            'wpsCount' => $lines->where('payment_method', 'wps')->where('net', '>', 0)->count(),
            'banks' => Account::active()->whereIn('subtype', ['bank', 'cash'])->orderBy('code')->get(),
            'today' => now(Company::current()->timezone)->toDateString(),
        ]);
    }

    public function refresh(PayrollRun $run): RedirectResponse
    {
        $this->payroll->refresh($run);

        return back()->with('status', 'Refreshed from the staff records and approved leave. Amounts you typed on lines are kept.');
    }

    public function editLine(PayrollRun $run, PayrollLine $line): View|RedirectResponse
    {
        abort_unless($line->payroll_run_id === $run->id, 404);
        if ($run->status !== 'draft') {
            return redirect()->route('hr.payroll.show', $run)->withErrors(['run' => 'This payroll is approved. Reopen it to make changes.']);
        }

        return view('hr.payroll.line', ['run' => $run, 'line' => $line->load('employee.user')]);
    }

    public function updateLine(Request $request, PayrollRun $run, PayrollLine $line): RedirectResponse
    {
        abort_unless($line->payroll_run_id === $run->id, 404);
        $data = $request->validate([
            'other_earnings' => ['nullable', 'string', 'max:20'],
            'other_earnings_note' => ['nullable', 'string', 'max:150'],
            'advance_recovery' => ['nullable', 'string', 'max:20'],
            'other_deductions' => ['nullable', 'string', 'max:20'],
            'deductions_note' => ['nullable', 'string', 'max:150'],
        ]);
        $errors = [];
        foreach (['other_earnings', 'advance_recovery', 'other_deductions'] as $field) {
            if (! Money::isValid($data[$field] ?? '') || Money::parse($data[$field] ?? '') < 0) {
                $errors[$field] = 'Type an amount, like 500, or leave it empty.';
            } else {
                $data[$field] = Money::parse($data[$field] ?? '');
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        $this->payroll->updateLine($line, $data);

        return redirect()->route('hr.payroll.show', $run)->with('status', $line->employee->displayName().'\'s line saved.');
    }

    public function destroy(PayrollRun $run): RedirectResponse
    {
        $this->payroll->delete($run);

        return redirect()->route('hr.payroll.index')->with('status', 'Payroll deleted.');
    }

    public function approve(Request $request, PayrollRun $run): RedirectResponse
    {
        $run = $this->payroll->approve($run, $request->user());

        return back()->with('status', "{$run->number} approved and posted to the books. Download the WPS file and send it to the bank, then record the payment.");
    }

    public function reopen(Request $request, PayrollRun $run): RedirectResponse
    {
        $this->payroll->reopen($run, $request->user());

        return back()->with('status', 'Payroll reopened and its entry reversed. Approve it again when the changes are done.');
    }

    public function pay(Request $request, PayrollRun $run): RedirectResponse
    {
        $data = $request->validate([
            'payment_date' => ['required', 'date'],
            'account_id' => ['required', Rule::exists('accounts', 'id')],
            'reference' => ['nullable', 'string', 'max:60'],
        ], [], ['account_id' => 'bank account']);
        $this->payroll->pay($run, $data, $request->user());

        return back()->with('status', 'Salaries recorded as paid and posted to the books.');
    }

    public function sif(PayrollRun $run): Response
    {
        $file = $this->payroll->sif($run);

        return response($file['content'], 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$file['name'].'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** My payslips: lines of approved or paid payrolls. */
    public function mine(Request $request): View
    {
        $employee = $request->user()->employee;

        return view('hr.payroll.mine', [
            'employee' => $employee,
            'lines' => $employee ? $employee->payrollLines()->with('run')->whereHas('run', fn ($q) => $q->where('status', '!=', 'draft'))->get()
                ->sortByDesc(fn ($l) => $l->run->year * 100 + $l->run->month)->values() : collect(),
        ]);
    }

    /** A printable payslip. The person sees their own once approved; HR and payroll see everyone's. */
    public function payslip(Request $request, PayrollRun $run, PayrollLine $line): View
    {
        abort_unless($line->payroll_run_id === $run->id, 404);
        $user = $request->user();
        $own = $line->employee->user_id === $user->id;
        abort_unless(($own && $run->status !== 'draft') || EmployeeController::seesPay($user), 403);

        return view('hr.payroll.payslip', [
            'run' => $run,
            'line' => $line->load('employee.user.department'),
            'company' => Company::current(),
        ]);
    }
}
