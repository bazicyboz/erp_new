<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\SalesDocument;
use App\Services\Sales;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PaymentController extends Controller
{
    public function __construct(private Sales $sales) {}

    public function index(Request $request): View
    {
        $payments = CustomerPayment::with(['customer', 'account'])
            ->when($request->input('customer'), fn ($q, $id) => $q->where('customer_id', $id))
            ->when($request->input('q'), fn ($q, $term) => $q->where(fn ($q) => $q
                ->where('number', 'like', "%{$term}%")->orWhere('reference', 'like', "%{$term}%")
                ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$term}%"))))
            ->orderByDesc('payment_date')->orderByDesc('id')->paginate(25)->withQueryString();

        return view('sales.payments.index', ['payments' => $payments]);
    }

    public function show(CustomerPayment $payment): View
    {
        $payment->load(['customer', 'account', 'allocations.document', 'journalEntry', 'creator']);

        return view('sales.payments.show', ['payment' => $payment, 'today' => now(Company::current()->timezone)->toDateString()]);
    }

    public function create(Request $request): View
    {
        $customer = $request->integer('customer') ? Customer::find($request->integer('customer')) : null;
        $invoice = $request->integer('invoice') ? SalesDocument::ofType('invoice')->find($request->integer('invoice')) : null;
        $customer ??= $invoice?->customer;

        return view('sales.payments.create', [
            'customer' => $customer,
            'invoice' => $invoice,
            'customers' => Customer::active()->orderBy('name')->get(),
            'open' => $customer ? $customer->documents()->openInvoices()->orderBy('due_date')->orderBy('id')->get() : collect(),
            'banks' => Account::active()->whereIn('subtype', ['bank', 'cash'])->orderBy('code')->get(),
            'today' => now(Company::current()->timezone)->toDateString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'customer_id' => ['required', Rule::exists('customers', 'id')],
            'payment_date' => ['required', 'date'],
            'account_id' => ['required', Rule::exists('accounts', 'id')],
            'amount' => ['required', 'string', 'max:20'],
            'method' => ['required', Rule::in(array_keys(CustomerPayment::METHODS))],
            'reference' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:255'],
            'alloc' => ['nullable', 'array'],
            'alloc.*' => ['nullable', 'string', 'max:20'],
        ], [], ['account_id' => 'bank account']);

        if (! Money::isValid($data['amount'])) {
            throw ValidationException::withMessages(['amount' => 'Type the amount as a number, like 12500.00.']);
        }
        $alloc = [];
        foreach ($data['alloc'] ?? [] as $id => $value) {
            if (blank($value)) {
                continue;
            }
            if (! Money::isValid($value)) {
                throw ValidationException::withMessages(['allocations' => "\"{$value}\" isn't an amount."]);
            }
            $alloc[(int) $id] = Money::parse($value);
        }
        $payment = $this->sales->receivePayment(['amount' => Money::parse($data['amount'])] + $data, $alloc, $request->user());

        return redirect()->route('sales.payments.show', $payment)->with('status', "Payment {$payment->number} recorded and posted to the books.");
    }

    public function reverse(Request $request, CustomerPayment $payment): RedirectResponse
    {
        $data = $request->validate([
            'reverse_date' => ['required', 'date', 'after_or_equal:'.$payment->payment_date->toDateString()],
            'reason' => ['required', 'string', 'max:150'],
        ], ['reverse_date.after_or_equal' => 'The reversal can\'t be dated before the payment.']);
        $this->sales->reversePayment($payment, $data['reverse_date'], $data['reason'], $request->user());

        return redirect()->route('sales.payments.show', $payment)->with('status', "{$payment->number} reversed. The invoices it paid are open again.");
    }
}
