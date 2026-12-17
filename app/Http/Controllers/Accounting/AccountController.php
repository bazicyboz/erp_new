<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Company;
use App\Services\Reports;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AccountController extends Controller
{
    public function index(Request $request, Reports $reports): View
    {
        $totals = $reports->totals(null, now(Company::current()->timezone)->toDateString());
        $accounts = Account::orderBy('code')
            ->when(! $request->boolean('all'), fn ($q) => $q->where('is_active', true))
            ->get()
            ->map(fn ($a) => tap($a, fn ($a) => $a->balance = Reports::natural($a, $totals[$a->id]['dr'] ?? 0, $totals[$a->id]['cr'] ?? 0)))
            ->groupBy('type');

        return view('accounting.accounts.index', ['groups' => $accounts, 'inactive' => Account::where('is_active', false)->count()]);
    }

    public function show(Request $request, Account $account, Reports $reports): View
    {
        [$from, $to] = $this->period($request);

        return view('accounting.accounts.show', [
            'account' => $account,
            'from' => $from,
            'to' => $to,
            'ledger' => $reports->ledger($account, $from, $to),
        ]);
    }

    public function create(): View
    {
        return view('accounting.accounts.form', ['account' => new Account(['type' => 'expense', 'is_active' => true])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $account = Account::create($this->validated($request));

        return redirect()->route('accounting.accounts.index')->with('status', "Account {$account->label()} added.");
    }

    public function edit(Account $account): View
    {
        return view('accounting.accounts.form', ['account' => $account]);
    }

    public function update(Request $request, Account $account): RedirectResponse
    {
        $data = $this->validated($request, $account);
        if ($account->is_system) {
            // The app relies on these: keep their type, subtype and on/off state.
            unset($data['type'], $data['subtype']);
            $data['is_active'] = true;
        }
        if ($account->lines()->exists() && isset($data['type']) && $data['type'] !== $account->type) {
            return back()->withErrors(['type' => 'This account already has entries, so its type can\'t change. Add a new account instead.'])->withInput();
        }
        $account->update($data);

        return redirect()->route('accounting.accounts.index')->with('status', "Account {$account->label()} saved.");
    }

    private function validated(Request $request, ?Account $account = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', 'regex:/^[0-9A-Za-z.-]+$/', Rule::unique('accounts')->ignore($account)],
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in(array_keys(Account::TYPES))],
            'subtype' => ['nullable', Rule::in(array_keys(Account::SUBTYPES))],
            'description' => ['nullable', 'string', 'max:255'],
        ]);
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }

    private function period(Request $request): array
    {
        $company = Company::current();
        $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);
        $to = $request->input('to', now($company->timezone)->toDateString());
        $from = $request->input('from', $company->fiscalYearStart($to)->toDateString());

        return [$from, $to];
    }
}
