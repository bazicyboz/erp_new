<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Company;
use App\Models\JournalEntry;
use App\Models\TaxCode;
use App\Services\Ledger;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class JournalEntryController extends Controller
{
    public function __construct(private Ledger $ledger) {}

    public function index(Request $request): View
    {
        $entries = JournalEntry::with(['lines', 'creator'])
            ->when($request->input('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->input('q'), fn ($q, $term) => $q->where(fn ($q) => $q
                ->where('number', 'like', "%{$term}%")
                ->orWhere('reference', 'like', "%{$term}%")
                ->orWhere('memo', 'like', "%{$term}%")))
            ->orderByDesc('entry_date')->orderByDesc('id')
            ->paginate(25)->withQueryString();

        return view('accounting.journals.index', ['entries' => $entries]);
    }

    public function show(JournalEntry $journal): View
    {
        $journal->load(['lines.account', 'lines.taxCode', 'creator', 'poster', 'reversalOf', 'reversedBy']);

        return view('accounting.journals.show', ['entry' => $journal, 'company' => Company::current()]);
    }

    public function create(): View
    {
        return $this->form(new JournalEntry(['entry_date' => now(Company::current()->timezone)->toDateString()]));
    }

    public function store(Request $request): RedirectResponse
    {
        $entry = $this->ledger->saveDraft(null, $this->header($request), $this->rows($request), $request->user());

        return $this->afterSave($request, $entry);
    }

    public function edit(JournalEntry $journal): View|RedirectResponse
    {
        if (! $journal->isDraft()) {
            return redirect()->route('accounting.journals.show', $journal)->withErrors(['entry' => 'Posted entries can\'t be changed. Reverse it instead.']);
        }

        return $this->form($journal->load('lines'));
    }

    public function update(Request $request, JournalEntry $journal): RedirectResponse
    {
        $entry = $this->ledger->saveDraft($journal, $this->header($request), $this->rows($request), $request->user());

        return $this->afterSave($request, $entry);
    }

    public function destroy(JournalEntry $journal): RedirectResponse
    {
        $label = $journal->displayNumber();
        $this->ledger->deleteDraft($journal);

        return redirect()->route('accounting.journals.index')->with('status', "{$label} deleted.");
    }

    public function post(Request $request, JournalEntry $journal): RedirectResponse
    {
        $entry = $this->ledger->post($journal, $request->user());

        return redirect()->route('accounting.journals.show', $entry)->with('status', "Posted as {$entry->number}.");
    }

    public function reverse(Request $request, JournalEntry $journal): RedirectResponse
    {
        $data = $request->validate([
            'reverse_date' => ['required', 'date'],
            'reason' => ['nullable', 'string', 'max:150'],
        ]);
        if ($journal->isFromSales()) {
            throw ValidationException::withMessages(['entry' => 'This entry was made by Sales. Void the invoice or reverse the payment there, so both stay in step.']);
        }
        $reversal = $this->ledger->reverse($journal, $data['reverse_date'], $request->user(), $data['reason'] ?? null);

        return redirect()->route('accounting.journals.show', $reversal)->with('status', "{$journal->number} reversed by {$reversal->number}.");
    }

    private function afterSave(Request $request, JournalEntry $entry): RedirectResponse
    {
        if ($request->input('action') === 'post') {
            try {
                $entry = $this->ledger->post($entry, $request->user());
            } catch (ValidationException $e) {
                return redirect()->route('accounting.journals.edit', $entry)->withErrors($e->errors())
                    ->with('status', 'Saved as a draft, but not posted.');
            }

            return redirect()->route('accounting.journals.show', $entry)->with('status', "Posted as {$entry->number}.");
        }

        return redirect()->route('accounting.journals.show', $entry)->with('status', 'Draft saved. Nothing reaches the books until it is posted.');
    }

    private function form(JournalEntry $entry): View
    {
        $lines = $entry->exists
            ? $entry->lines->whereNull('tax_for_line_id')->values()->map(fn ($l) => [
                'account_id' => $l->account_id, 'description' => $l->description,
                'debit' => Money::input($l->debit), 'credit' => Money::input($l->credit),
                'tax_code_id' => $l->tax_code_id, 'emirate' => $l->emirate,
            ])->all()
            : [];

        $lines = old('lines', $lines);
        while (count($lines) < 4) {
            $lines[] = ['account_id' => null, 'description' => null, 'debit' => null, 'credit' => null, 'tax_code_id' => null, 'emirate' => null];
        }

        return view('accounting.journals.form', [
            'entry' => $entry,
            'lines' => array_values($lines),
            'accounts' => Account::active()->orderBy('code')->get(),
            'taxCodes' => TaxCode::where('is_active', true)->orderBy('direction', 'desc')->orderBy('code')->get(),
            'company' => Company::current(),
        ]);
    }

    private function header(Request $request): array
    {
        return $request->validate([
            'entry_date' => ['required', 'date'],
            'reference' => ['nullable', 'string', 'max:60'],
            'memo' => ['nullable', 'string', 'max:255'],
        ]);
    }

    /** Read the typed lines, skip empty rows and turn amounts into fils. */
    private function rows(Request $request): array
    {
        $request->validate([
            'lines' => ['required', 'array'],
            'lines.*.account_id' => ['nullable', Rule::exists('accounts', 'id')->where('is_active', true)],
            'lines.*.description' => ['nullable', 'string', 'max:255'],
            'lines.*.debit' => ['nullable', 'string', 'max:20'],
            'lines.*.credit' => ['nullable', 'string', 'max:20'],
            'lines.*.tax_code_id' => ['nullable', Rule::exists('tax_codes', 'id')],
            'lines.*.emirate' => ['nullable', Rule::in(config('erp.emirates'))],
        ]);

        $rows = [];
        $errors = [];
        foreach ($request->input('lines') as $i => $line) {
            $blank = blank($line['account_id'] ?? null) && blank($line['debit'] ?? null) && blank($line['credit'] ?? null);
            if ($blank) {
                continue;
            }
            $n = $i + 1;
            if (blank($line['account_id'] ?? null)) {
                $errors["lines.$i.account_id"] = "Line $n needs an account.";

                continue;
            }
            foreach (['debit', 'credit'] as $side) {
                if (! Money::isValid($line[$side] ?? null) || Money::parse($line[$side] ?? null) < 0) {
                    $errors["lines.$i.$side"] = "Line $n: \"{$line[$side]}\" isn't an amount. Use numbers like 1250.50.";
                }
            }
            if (isset($errors["lines.$i.debit"]) || isset($errors["lines.$i.credit"])) {
                continue;
            }
            $rows[] = [
                'account_id' => (int) $line['account_id'],
                'description' => $line['description'] ?? null,
                'debit' => Money::parse($line['debit'] ?? null),
                'credit' => Money::parse($line['credit'] ?? null),
                'tax_code_id' => ($line['tax_code_id'] ?? null) ?: null,
                'emirate' => ($line['emirate'] ?? null) ?: null,
            ];
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        if (count($rows) < 2) {
            throw ValidationException::withMessages(['lines' => 'An entry needs at least two lines: something debited and something credited.']);
        }

        return $rows;
    }
}
