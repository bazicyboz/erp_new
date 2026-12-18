<?php

namespace App\Http\Controllers\Purchases;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Company;
use App\Models\Project;
use App\Models\PurchaseDocument;
use App\Models\Supplier;
use App\Models\TaxCode;
use App\Services\Purchases;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Shared list, form and detail screens for purchase orders and bills. */
abstract class DocumentController extends Controller
{
    /** 'order' or 'bill' */
    protected string $type;

    /** Route name prefix, e.g. 'purchases.bills' */
    protected string $routes;

    public function __construct(protected Purchases $purchases) {}

    public function index(Request $request): View
    {
        $docs = PurchaseDocument::with('supplier')->ofType($this->type)
            ->when($request->input('supplier'), fn ($q, $id) => $q->where('supplier_id', $id))
            ->when($request->input('status'), fn ($q, $s) => $this->filterStatus($q, $s))
            ->when($request->input('q'), fn ($q, $term) => $q->where(fn ($q) => $q
                ->where('number', 'like', "%{$term}%")
                ->orWhere('supplier_reference', 'like', "%{$term}%")
                ->orWhereHas('supplier', fn ($c) => $c->where('name', 'like', "%{$term}%"))))
            ->orderByDesc('issue_date')->orderByDesc('id')
            ->paginate(25)->withQueryString();

        return view('purchases.documents.index', [
            'docs' => $docs,
            'type' => $this->type,
            'routes' => $this->routes,
            'statuses' => $this->statusFilters(),
            'limit' => $this->purchases->approvalLimit(),
        ]);
    }

    public function show(Request $request, PurchaseDocument $document): View
    {
        $this->assertType($document);
        $document->load(['supplier', 'project', 'lines.account', 'lines.taxCode', 'related', 'bill', 'allocations.payment', 'journalEntry', 'creator', 'approver']);

        return view('purchases.documents.show', [
            'doc' => $document,
            'routes' => $this->routes,
            'company' => Company::current(),
            'limit' => $this->purchases->approvalLimit(),
            'canApprove' => $document->type === 'order' && $this->purchases->canApprove($document, $request->user()),
        ]);
    }

    public function create(Request $request): View
    {
        $supplier = $request->integer('supplier') ? Supplier::find($request->integer('supplier')) : null;

        return $this->form(new PurchaseDocument([
            'type' => $this->type,
            'supplier_id' => $supplier?->id,
            'issue_date' => now(Company::current()->timezone)->startOfDay(),
        ]));
    }

    public function store(Request $request): RedirectResponse
    {
        $doc = $this->purchases->save(null, $this->type, $this->header($request), $this->rows($request), $request->user());

        return $this->afterSave($request, $doc);
    }

    public function edit(PurchaseDocument $document): View|RedirectResponse
    {
        $this->assertType($document);
        if (! $document->isEditable()) {
            return redirect()->route($this->routes.'.show', $document)->withErrors(['document' => 'This '.strtolower($document->typeLabel()).' can\'t be changed any more.']);
        }

        return $this->form($document->load('lines'));
    }

    public function update(Request $request, PurchaseDocument $document): RedirectResponse
    {
        $this->assertType($document);
        $doc = $this->purchases->save($document, $this->type, $this->header($request), $this->rows($request), $request->user());

        return $this->afterSave($request, $doc);
    }

    public function destroy(PurchaseDocument $document): RedirectResponse
    {
        $this->assertType($document);
        $label = $document->displayNumber();
        $this->purchases->deleteDraft($document);

        return redirect()->route($this->routes.'.index')->with('status', "{$label} deleted.");
    }

    abstract protected function afterSave(Request $request, PurchaseDocument $doc): RedirectResponse;

    protected function filterStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    protected function statusFilters(): array
    {
        return [];
    }

    protected function assertType(PurchaseDocument $document): void
    {
        abort_unless($document->type === $this->type, 404);
    }

    protected function form(PurchaseDocument $doc): View
    {
        $lines = $doc->exists
            ? $doc->lines->map(fn ($l) => [
                'description' => $l->description, 'quantity' => $l->quantityText(),
                'unit_price' => Money::input($l->unit_price) ?: '0', 'account_id' => $l->account_id, 'tax_code_id' => $l->tax_code_id,
            ])->all()
            : [];
        $lines = old('lines', $lines);

        $suppliers = Supplier::active()->orderBy('name')->get();
        if ($doc->supplier_id && ! $suppliers->contains('id', $doc->supplier_id)) {
            $suppliers->push($doc->supplier);
        }
        $accounts = self::lineAccounts();
        $supplier = $doc->supplier_id ? $suppliers->firstWhere('id', $doc->supplier_id) : null;
        $defaultAccount = $supplier?->default_account_id ?? $accounts->firstWhere('code', '6900')?->id ?? $accounts->first()?->id;
        $suggested = $supplier?->suggestedTaxCodeId() ?? TaxCode::where('code', 'P-SR')->value('id');
        while (count($lines) < 3) {
            $lines[] = ['description' => null, 'quantity' => '1', 'unit_price' => null, 'account_id' => $defaultAccount, 'tax_code_id' => $suggested];
        }

        return view('purchases.documents.form', [
            'doc' => $doc,
            'type' => $this->type,
            'routes' => $this->routes,
            'lines' => array_values($lines),
            'suppliers' => $suppliers,
            'projects' => Project::where(fn ($q) => $q->open()->orWhere('id', $doc->project_id))->orderBy('code')->get(['id', 'code', 'name']),
            'accounts' => $accounts,
            'taxCodes' => TaxCode::where('is_active', true)->where('direction', 'purchase')->orderBy('code')->get(),
            'limit' => $this->purchases->approvalLimit(),
        ]);
    }

    /** Accounts a purchase line can go to: expenses, cost of sales and assets like equipment or prepayments. */
    public static function lineAccounts()
    {
        return Account::active()->where(fn ($q) => $q->where('type', 'expense')
            ->orWhere(fn ($q) => $q->where('type', 'asset')->where(fn ($q) => $q->whereNull('subtype')->orWhere('subtype', 'fixed_asset'))))
            ->orderBy('code')->get();
    }

    protected function header(Request $request): array
    {
        return $request->validate([
            'supplier_id' => ['required', Rule::exists('suppliers', 'id')],
            'project_id' => ['nullable', Rule::exists('projects', 'id')],
            'issue_date' => ['required', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:issue_date'],
            'expected_date' => ['nullable', 'date', 'after_or_equal:issue_date'],
            'supplier_reference' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [], ['supplier_id' => 'supplier', 'supplier_reference' => 'supplier\'s invoice number']);
    }

    /** Read the typed lines, skip empty ones and turn prices into fils. */
    protected function rows(Request $request): array
    {
        $allowed = self::lineAccounts()->pluck('id')->all();
        $request->validate([
            'lines' => ['required', 'array'],
            'lines.*.description' => ['nullable', 'string', 'max:255'],
            'lines.*.quantity' => ['nullable', 'string', 'max:20'],
            'lines.*.unit_price' => ['nullable', 'string', 'max:20'],
            'lines.*.account_id' => ['nullable', Rule::in($allowed)],
            'lines.*.tax_code_id' => ['nullable', Rule::exists('tax_codes', 'id')->where('direction', 'purchase')],
        ]);

        $rows = [];
        $errors = [];
        foreach ($request->input('lines') as $i => $line) {
            if (blank($line['description'] ?? null) && blank($line['unit_price'] ?? null)) {
                continue;
            }
            $n = $i + 1;
            if (blank($line['description'] ?? null)) {
                $errors["lines.$i.description"] = "Line $n needs a description.";
            }
            if (! Money::isValid($line['unit_price'] ?? null) || blank($line['unit_price'] ?? null)) {
                $errors["lines.$i.unit_price"] = "Line $n: \"".($line['unit_price'] ?? '')."\" isn't a price. Use numbers like 1250.50.";
            }
            if (blank($line['account_id'] ?? null)) {
                $errors["lines.$i.account_id"] = "Line $n needs an account.";
            }
            if (isset($errors["lines.$i.description"]) || isset($errors["lines.$i.unit_price"]) || isset($errors["lines.$i.account_id"])) {
                continue;
            }
            $rows[] = [
                'description' => $line['description'],
                'quantity' => ($line['quantity'] ?? '') === '' ? '1' : $line['quantity'],
                'unit_price' => Money::parse($line['unit_price']),
                'account_id' => (int) $line['account_id'],
                'tax_code_id' => ($line['tax_code_id'] ?? null) ?: null,
            ];
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $rows;
    }
}
