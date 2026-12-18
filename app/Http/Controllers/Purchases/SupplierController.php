<?php

namespace App\Http\Controllers\Purchases;

use App\Http\Controllers\Controller;
use App\Models\PurchaseDocument;
use App\Models\Supplier;
use App\Models\TaxCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SupplierController extends Controller
{
    public function index(Request $request): View
    {
        $suppliers = Supplier::query()
            ->when(! $request->boolean('all'), fn ($q) => $q->where('is_active', true))
            ->when($request->input('q'), fn ($q, $term) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%")->orWhere('trn', 'like', "%{$term}%")))
            ->addSelect(['balance' => PurchaseDocument::selectRaw('coalesce(sum('.PurchaseDocument::BALANCE_SQL.'), 0)')
                ->whereColumn('supplier_id', 'suppliers.id')->openBills()])
            ->with('defaultAccount')
            ->orderBy('name')->paginate(30)->withQueryString();

        return view('purchases.suppliers.index', ['suppliers' => $suppliers]);
    }

    public function show(Supplier $supplier): View
    {
        $supplier->load(['defaultAccount', 'defaultTaxCode']);

        return view('purchases.suppliers.show', [
            'supplier' => $supplier,
            'open' => $supplier->documents()->openBills()->orderBy('due_date')->get(),
            'bills' => $supplier->documents()->ofType('bill')->latest('issue_date')->latest('id')->take(15)->get(),
            'orders' => $supplier->documents()->ofType('order')->whereIn('status', ['draft', 'pending', 'approved'])->latest('issue_date')->get(),
            'payments' => $supplier->payments()->latest('payment_date')->take(10)->get(),
        ]);
    }

    public function create(): View
    {
        return $this->form(new Supplier(['country' => Supplier::UAE, 'payment_terms_days' => 30, 'is_active' => true]));
    }

    public function store(Request $request): RedirectResponse
    {
        $supplier = Supplier::create($this->validated($request));

        return redirect()->route('purchases.suppliers.show', $supplier)->with('status', "{$supplier->name} added.");
    }

    public function edit(Supplier $supplier): View
    {
        return $this->form($supplier);
    }

    public function update(Request $request, Supplier $supplier): RedirectResponse
    {
        $supplier->update($this->validated($request));

        return redirect()->route('purchases.suppliers.show', $supplier)->with('status', 'Supplier saved.');
    }

    private function form(Supplier $supplier): View
    {
        return view('purchases.suppliers.form', [
            'supplier' => $supplier,
            'accounts' => DocumentController::lineAccounts(),
            'taxCodes' => TaxCode::where('direction', 'purchase')->where('is_active', true)->orderBy('code')->get(),
        ]);
    }

    private function validated(Request $request): array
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
            'payment_terms_days' => ['required', 'integer', 'min:0', 'max:365'],
            'default_account_id' => ['nullable', Rule::exists('accounts', 'id')->whereIn('type', ['expense', 'asset'])],
            'default_tax_code_id' => ['nullable', Rule::exists('tax_codes', 'id')->where('direction', 'purchase')],
            'bank_details' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], ['trn.digits' => 'A UAE TRN is 15 digits.'], ['default_account_id' => 'usual account', 'default_tax_code_id' => 'usual VAT code']);
        $data['is_active'] = $request->boolean('is_active', true);

        return $data;
    }
}
