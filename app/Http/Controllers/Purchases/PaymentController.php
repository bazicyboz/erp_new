<?php

namespace App\Http\Controllers\Purchases;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Company;
use App\Models\CustomerPayment;
use App\Models\PurchaseDocument;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Services\Purchases;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PaymentController extends Controller
{
    public function __construct(private Purchases $purchases) {}

    public function index(Request $request): View
    {
        $payments = SupplierPayment::with(['supplier', 'account'])
            ->when($request->input('supplier'), fn ($q, $id) => $q->where('supplier_id', $id))
            ->when($request->input('q'), fn ($q, $term) => $q->where(fn ($q) => $q
                ->where('number', 'like', "%{$term}%")->orWhere('reference', 'like', "%{$term}%")
                ->orWhereHas('supplier', fn ($c) => $c->where('name', 'like', "%{$term}%"))))
            ->orderByDesc('payment_date')->orderByDesc('id')->paginate(25)->withQueryString();

        return view('purchases.payments.index', ['payments' => $payments]);
    }

    public function show(SupplierPayment $payment): View
    {
        $payment->load(['supplier', 'account', 'allocations.document', 'journalEntry', 'creator']);

        return view('purchases.payments.show', ['payment' => $payment, 'today' => now(Company::current()->timezone)->toDateString()]);
    }

    public function create(Request $request): View
    {
        $supplier = $request->integer('supplier') ? Supplier::find($request->integer('supplier')) : null;
        $bill = $request->integer('bill') ? PurchaseDocument::ofType('bill')->find($request->integer('bill')) : null;
        $supplier ??= $bill?->supplier;

        return view('purchases.payments.create', [
            'supplier' => $supplier,
            'bill' => $bill,
            'suppliers' => Supplier::active()->orderBy('name')->get(),
            'open' => $supplier ? $supplier->documents()->openBills()->orderBy('due_date')->orderBy('id')->get() : collect(),
            'banks' => Account::active()->whereIn('subtype', ['bank', 'cash'])->orderBy('code')->get(),
            'today' => now(Company::current()->timezone)->toDateString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'supplier_id' => ['required', Rule::exists('suppliers', 'id')],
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
        $payment = $this->purchases->paySupplier(['amount' => Money::parse($data['amount'])] + $data, $alloc, $request->user());

        return redirect()->route('purchases.payments.show', $payment)->with('status', "Payment {$payment->number} recorded and posted to the books.");
    }

    public function reverse(Request $request, SupplierPayment $payment): RedirectResponse
    {
        $data = $request->validate([
            'reverse_date' => ['required', 'date', 'after_or_equal:'.$payment->payment_date->toDateString()],
            'reason' => ['required', 'string', 'max:150'],
        ], ['reverse_date.after_or_equal' => 'The reversal can\'t be dated before the payment.']);
        $this->purchases->reversePayment($payment, $data['reverse_date'], $data['reason'], $request->user());

        return redirect()->route('purchases.payments.show', $payment)->with('status', "{$payment->number} reversed. The bills it paid are open again.");
    }
}
