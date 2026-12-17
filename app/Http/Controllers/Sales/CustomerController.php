<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\SalesDocument;
use App\Models\TaxCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function index(Request $request): View
    {
        $customers = Customer::query()
            ->when(! $request->boolean('all'), fn ($q) => $q->where('is_active', true))
            ->when($request->input('q'), fn ($q, $term) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%")->orWhere('trn', 'like', "%{$term}%")))
            ->addSelect(['balance' => SalesDocument::selectRaw('coalesce(sum('.SalesDocument::BALANCE_SQL.'), 0)')
                ->whereColumn('customer_id', 'customers.id')->openInvoices()])
            ->orderBy('name')->paginate(30)->withQueryString();

        return view('sales.customers.index', ['customers' => $customers]);
    }

    public function show(Customer $customer): View
    {
        $docs = $customer->documents()->whereIn('type', ['invoice', 'credit_note'])->where('status', '!=', 'draft')->get();
        $payments = $customer->payments()->with('journalEntry.reversedBy')->get();

        // Statement: invoices add to what they owe, credit notes and payments take it away. Voided invoices net to nothing.
        $events = collect();
        foreach ($docs as $d) {
            $events->push(['date' => $d->issue_date, 'kind' => $d->typeLabel(), 'doc' => $d, 'debit' => $d->type === 'invoice' ? $d->total : 0, 'credit' => $d->type === 'credit_note' ? $d->total : 0]);
            if ($d->status === 'void') {
                $events->push(['date' => $d->voided_at->startOfDay(), 'kind' => 'Void', 'doc' => $d, 'debit' => 0, 'credit' => $d->total]);
            }
        }
        foreach ($payments as $p) {
            $events->push(['date' => $p->payment_date, 'kind' => 'Payment', 'payment' => $p, 'debit' => 0, 'credit' => $p->amount]);
            if ($p->status === 'reversed') {
                $events->push(['date' => $p->journalEntry?->reversedBy?->entry_date ?? $p->updated_at->startOfDay(), 'kind' => 'Payment reversed', 'payment' => $p, 'debit' => $p->amount, 'credit' => 0]);
            }
        }
        $running = 0;
        $statement = $events->sortBy(fn ($e) => $e['date']->format('Ymd'))->values()->map(function ($e) use (&$running) {
            $running += $e['debit'] - $e['credit'];

            return $e + ['balance' => $running];
        });

        return view('sales.customers.show', [
            'customer' => $customer,
            'statement' => $statement,
            'open' => $customer->documents()->openInvoices()->orderBy('due_date')->get(),
            'quotes' => $customer->documents()->ofType('quotation')->whereIn('status', ['draft', 'sent', 'accepted'])->latest('issue_date')->get(),
            'drafts' => $customer->documents()->ofType('invoice')->where('status', 'draft')->get(),
        ]);
    }

    public function create(): View
    {
        return $this->form(new Customer(['country' => Customer::UAE, 'payment_terms_days' => 30, 'is_active' => true]));
    }

    public function store(Request $request): RedirectResponse
    {
        $customer = Customer::create($this->validated($request));

        return redirect()->route('sales.customers.show', $customer)->with('status', "{$customer->name} added.");
    }

    public function edit(Customer $customer): View
    {
        return $this->form($customer);
    }

    public function update(Request $request, Customer $customer): RedirectResponse
    {
        $customer->update($this->validated($request, $customer));

        return redirect()->route('sales.customers.show', $customer)->with('status', 'Customer saved.');
    }

    private function form(Customer $customer): View
    {
        return view('sales.customers.form', [
            'customer' => $customer,
            'taxCodes' => TaxCode::where('direction', 'sales')->where('is_active', true)->orderBy('code')->get(),
        ]);
    }

    private function validated(Request $request, ?Customer $customer = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'legal_name' => ['nullable', 'string', 'max:150'],
            'trn' => ['nullable', 'digits:15'],
            'contact_name' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:255'],
            'country' => ['required', 'string', 'max:60'],
            'emirate' => ['nullable', Rule::in(config('erp.emirates')), Rule::requiredIf(fn () => $request->input('country') === Customer::UAE)],
            'payment_terms_days' => ['required', 'integer', 'min:0', 'max:365'],
            'default_tax_code_id' => ['nullable', Rule::exists('tax_codes', 'id')->where('direction', 'sales')],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], ['trn.digits' => 'A UAE TRN is 15 digits.', 'emirate.required' => 'Pick the emirate for a UAE customer. It sets the place of supply on the VAT return.']);
        $data['is_active'] = $request->boolean('is_active', true);
        if ($data['country'] !== Customer::UAE) {
            $data['emirate'] = null;
        }

        return $data;
    }
}
