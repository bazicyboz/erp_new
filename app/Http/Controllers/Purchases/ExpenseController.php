<?php

namespace App\Http\Controllers\Purchases;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Company;
use App\Models\ExpenseClaim;
use App\Models\ExpenseClaimLine;
use App\Models\Project;
use App\Models\TaxCode;
use App\Services\Expenses;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExpenseController extends Controller
{
    public function __construct(private Expenses $expenses) {}

    public function mine(Request $request): View
    {
        $claims = ExpenseClaim::where('user_id', $request->user()->id)->with('project')
            ->orderByRaw("case status when 'rejected' then 0 when 'draft' then 1 when 'submitted' then 2 when 'approved' then 3 else 4 end")
            ->orderByDesc('id')->paginate(25);

        return view('purchases.expenses.mine', [
            'claims' => $claims,
            'owed' => (int) ExpenseClaim::where('user_id', $request->user()->id)->where('status', 'approved')->sum('total'),
            'waiting' => (int) ExpenseClaim::where('user_id', $request->user()->id)->where('status', 'submitted')->sum('total'),
        ]);
    }

    public function show(Request $request, ExpenseClaim $claim): View
    {
        $this->authorizeView($request, $claim);
        $claim->load(['user', 'project', 'reviewer', 'lines.account', 'lines.taxCode', 'journalEntry', 'paymentEntry', 'paymentAccount']);

        return view('purchases.expenses.show', [
            'claim' => $claim,
            'canReview' => $this->expenses->canReview($claim, $request->user()),
            'company' => Company::current(),
        ]);
    }

    public function create(Request $request): View
    {
        return $this->form(new ExpenseClaim(['user_id' => $request->user()->id]));
    }

    public function store(Request $request): RedirectResponse
    {
        $claim = $this->expenses->save(null, $request->user(), $this->header($request), $this->rows($request));

        return $this->afterSave($request, $claim);
    }

    public function edit(Request $request, ExpenseClaim $claim): View|RedirectResponse
    {
        $this->authorizeOwner($request, $claim);
        if (! $claim->isEditable()) {
            return redirect()->route('purchases.expenses.show', $claim)->withErrors(['claim' => 'This claim is with an approver. Take it back to change it.']);
        }

        return $this->form($claim->load('lines'));
    }

    public function update(Request $request, ExpenseClaim $claim): RedirectResponse
    {
        $this->authorizeOwner($request, $claim);
        $claim = $this->expenses->save($claim, $request->user(), $this->header($request), $this->rows($request));

        return $this->afterSave($request, $claim);
    }

    public function destroy(Request $request, ExpenseClaim $claim): RedirectResponse
    {
        $this->authorizeOwner($request, $claim);
        $this->expenses->delete($claim);

        return redirect()->route('purchases.expenses.mine')->with('status', 'Claim deleted.');
    }

    public function submit(Request $request, ExpenseClaim $claim): RedirectResponse
    {
        $this->authorizeOwner($request, $claim);
        $claim = $this->expenses->submit($claim);

        return redirect()->route('purchases.expenses.show', $claim)->with('status', "{$claim->number} sent for approval.");
    }

    public function recall(Request $request, ExpenseClaim $claim): RedirectResponse
    {
        $this->authorizeOwner($request, $claim);
        $this->expenses->recall($claim);

        return redirect()->route('purchases.expenses.edit', $claim)->with('status', 'Taken back. Change it and send it again.');
    }

    public function approvals(Request $request): View
    {
        $claims = ExpenseClaim::with(['user', 'project', 'lines'])->where('status', 'submitted')->orderBy('submitted_at')->get();

        return view('purchases.expenses.approvals', [
            'claims' => $claims,
            'user' => $request->user(),
            'recent' => ExpenseClaim::with(['user', 'reviewer'])->whereIn('status', ['approved', 'rejected', 'paid'])->whereNotNull('reviewed_at')->latest('reviewed_at')->take(10)->get(),
        ]);
    }

    public function approve(Request $request, ExpenseClaim $claim): RedirectResponse
    {
        $this->expenses->approve($claim, $request->user());

        return back()->with('status', "{$claim->number} approved and posted. It's now on the list to pay.");
    }

    public function reject(Request $request, ExpenseClaim $claim): RedirectResponse
    {
        $data = $request->validate(['review_note' => ['required', 'string', 'max:255']], [], ['review_note' => 'reason']);
        $this->expenses->reject($claim, $request->user(), $data['review_note']);

        return back()->with('status', "{$claim->number} sent back with your note.");
    }

    public function toPay(): View
    {
        return view('purchases.expenses.to-pay', [
            'claims' => ExpenseClaim::with(['user', 'reviewer'])->where('status', 'approved')->orderBy('user_id')->orderBy('reviewed_at')->get(),
            'paid' => ExpenseClaim::with(['user', 'paymentAccount'])->where('status', 'paid')->latest('paid_on')->latest('id')->take(10)->get(),
            'banks' => Account::active()->whereIn('subtype', ['bank', 'cash'])->orderBy('code')->get(),
            'today' => now(Company::current()->timezone)->toDateString(),
        ]);
    }

    public function pay(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'claims' => ['required', 'array', 'min:1'],
            'claims.*' => ['integer'],
            'payment_date' => ['required', 'date'],
            'account_id' => ['required', Rule::exists('accounts', 'id')],
            'reference' => ['nullable', 'string', 'max:60'],
        ], ['claims.required' => 'Tick at least one claim to pay.'], ['account_id' => 'bank account']);
        $paid = $this->expenses->pay($data['claims'], $data, $request->user());

        return redirect()->route('purchases.expenses.to-pay')->with('status', sprintf('%d %s paid, %s in all, and posted to the books.',
            $paid->count(), $paid->count() === 1 ? 'claim' : 'claims', Money::format((int) $paid->sum('total'))));
    }

    public function receipt(Request $request, ExpenseClaim $claim, ExpenseClaimLine $line): StreamedResponse
    {
        abort_unless($line->expense_claim_id === $claim->id && $line->receipt_path, 404);
        $this->authorizeView($request, $claim);
        $disk = Storage::disk(Expenses::DISK);
        abort_unless($disk->exists($line->receipt_path), 404);

        return $disk->response($line->receipt_path, $line->receipt_name ?? basename($line->receipt_path), [
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'",
            'X-Content-Type-Options' => 'nosniff',
        ], 'inline');
    }

    private function afterSave(Request $request, ExpenseClaim $claim): RedirectResponse
    {
        if ($request->input('action') === 'submit') {
            try {
                $claim = $this->expenses->submit($claim);
            } catch (ValidationException $e) {
                return redirect()->route('purchases.expenses.edit', $claim)->withErrors($e->errors())->with('status', 'Saved, but not sent yet.');
            }

            return redirect()->route('purchases.expenses.show', $claim)->with('status', "{$claim->number} sent for approval.");
        }

        return redirect()->route('purchases.expenses.show', $claim)->with('status', 'Saved. Send it for approval when it\'s complete.');
    }

    private function form(ExpenseClaim $claim): View
    {
        $accounts = self::expenseAccounts();
        $standard = TaxCode::where('code', 'P-SR')->value('id');
        $lines = $claim->exists
            ? $claim->lines->map(fn ($l) => [
                'expense_date' => $l->expense_date->toDateString(), 'merchant' => $l->merchant, 'description' => $l->description,
                'account_id' => $l->account_id, 'tax_code_id' => $l->tax_code_id, 'amount' => Money::input($l->amount),
                'receipt_path' => $l->receipt_path, 'receipt_name' => $l->receipt_name, 'id' => $l->id,
            ])->all()
            : [];
        $lines = old('lines', $lines);
        $default = $accounts->firstWhere('code', '6900')?->id ?? $accounts->first()?->id;
        while (count($lines) < 2) {
            $lines[] = ['expense_date' => null, 'merchant' => null, 'description' => null, 'account_id' => $default, 'tax_code_id' => $standard, 'amount' => null];
        }

        return view('purchases.expenses.form', [
            'claim' => $claim,
            'lines' => array_values($lines),
            'accounts' => $accounts,
            'taxCodes' => TaxCode::where('is_active', true)->where('direction', 'purchase')->where('kind', '!=', 'reverse_charge')->orderBy('code')->get(),
            'projects' => Project::where(fn ($q) => $q->open()->orWhere('id', $claim->project_id))->orderBy('code')->get(['id', 'code', 'name']),
            'today' => now(Company::current()->timezone)->toDateString(),
        ]);
    }

    public static function expenseAccounts()
    {
        return Account::active()->where('type', 'expense')->orderBy('code')->get();
    }

    private function header(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'project_id' => ['nullable', Rule::exists('projects', 'id')],
        ], [], ['title' => 'what the claim is for']);
    }

    private function rows(Request $request): array
    {
        $request->validate([
            'lines' => ['required', 'array'],
            'lines.*.expense_date' => ['nullable', 'date'],
            'lines.*.merchant' => ['nullable', 'string', 'max:100'],
            'lines.*.description' => ['nullable', 'string', 'max:255'],
            'lines.*.account_id' => ['nullable', Rule::in(self::expenseAccounts()->pluck('id')->all())],
            'lines.*.tax_code_id' => ['nullable', Rule::exists('tax_codes', 'id')->where('direction', 'purchase')->whereNot('kind', 'reverse_charge')],
            'lines.*.amount' => ['nullable', 'string', 'max:20'],
            'lines.*.receipt' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,heic,pdf', 'max:5120'],
            'lines.*.receipt_path' => ['nullable', 'string', 'max:255'],
            'lines.*.receipt_name' => ['nullable', 'string', 'max:150'],
        ], [
            'lines.*.receipt.mimes' => 'Receipts can be photos (JPG, PNG, WEBP, HEIC) or PDFs.',
            'lines.*.receipt.max' => 'A receipt can be up to 5 MB.',
        ]);

        $rows = [];
        $errors = [];
        foreach ($request->input('lines') as $i => $line) {
            $file = $request->file("lines.$i.receipt");
            if (blank($line['description'] ?? null) && blank($line['amount'] ?? null) && ! $file) {
                continue;
            }
            $n = $i + 1;
            if (blank($line['expense_date'] ?? null)) {
                $errors["lines.$i.expense_date"] = "Line $n needs the date on the receipt.";
            }
            if (blank($line['description'] ?? null)) {
                $errors["lines.$i.description"] = "Line $n needs a description.";
            }
            if (blank($line['amount'] ?? null) || ! Money::isValid($line['amount'])) {
                $errors["lines.$i.amount"] = "Line $n: type the receipt total, like 85.50.";
            }
            if (blank($line['account_id'] ?? null)) {
                $errors["lines.$i.account_id"] = "Line $n needs a type of expense.";
            }
            if (array_intersect_key($errors, array_flip(["lines.$i.expense_date", "lines.$i.description", "lines.$i.amount", "lines.$i.account_id"]))) {
                continue;
            }
            $rows[] = [
                'expense_date' => $line['expense_date'],
                'merchant' => $line['merchant'] ?? null,
                'description' => $line['description'],
                'account_id' => (int) $line['account_id'],
                'tax_code_id' => ($line['tax_code_id'] ?? null) ?: null,
                'amount' => Money::parse($line['amount']),
                'receipt' => $file,
                'receipt_path' => $line['receipt_path'] ?? null,
                'receipt_name' => $line['receipt_name'] ?? null,
            ];
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $rows;
    }

    private function authorizeOwner(Request $request, ExpenseClaim $claim): void
    {
        abort_unless($claim->user_id === $request->user()->id, 403);
    }

    private function authorizeView(Request $request, ExpenseClaim $claim): void
    {
        abort_unless($this->expenses->canSeeReceipts($claim, $request->user()), 403);
    }
}
