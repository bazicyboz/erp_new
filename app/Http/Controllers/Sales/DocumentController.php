<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Project;
use App\Models\SalesDocument;
use App\Models\TaxCode;
use App\Services\Sales;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Shared list, form and print screens for invoices and quotations. */
abstract class DocumentController extends Controller
{
    /** 'invoice' or 'quotation' */
    protected string $type;

    /** Route name prefix, e.g. 'sales.invoices' */
    protected string $routes;

    public function __construct(protected Sales $sales) {}

    public function index(Request $request): View
    {
        $docs = SalesDocument::with('customer')->ofType($this->type)
            ->when($request->input('customer'), fn ($q, $id) => $q->where('customer_id', $id))
            ->when($request->input('status'), fn ($q, $s) => $this->filterStatus($q, $s))
            ->when($request->input('q'), fn ($q, $term) => $q->where(fn ($q) => $q
                ->where('number', 'like', "%{$term}%")
                ->orWhere('reference', 'like', "%{$term}%")
                ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$term}%"))))
            ->orderByDesc('issue_date')->orderByDesc('id')
            ->paginate(25)->withQueryString();

        return view('sales.documents.index', [
            'docs' => $docs,
            'type' => $this->type,
            'routes' => $this->routes,
            'statuses' => $this->statusFilters(),
        ]);
    }

    public function show(SalesDocument $document): View
    {
        $this->assertType($document);
        $document->load(['customer', 'project', 'lines.account', 'lines.taxCode', 'related', 'creditNotes', 'allocations.payment', 'journalEntry', 'creator']);

        return view('sales.documents.show', ['doc' => $document, 'routes' => $this->routes, 'company' => Company::current()]);
    }

    public function print(SalesDocument $document): View
    {
        $this->assertType($document);
        $document->load(['customer', 'lines.taxCode', 'related']);

        return view('sales.documents.print', ['doc' => $document, 'company' => Company::current()]);
    }

    public function create(Request $request): View
    {
        $company = Company::current();
        $customer = $request->integer('customer') ? Customer::find($request->integer('customer')) : null;

        return $this->form(new SalesDocument([
            'type' => $this->type,
            'customer_id' => $customer?->id,
            'issue_date' => now($company->timezone)->startOfDay(),
        ]));
    }

    public function store(Request $request): RedirectResponse
    {
        $doc = $this->sales->save(null, $this->type, $this->header($request), $this->rows($request), $request->user());

        return $this->afterSave($request, $doc);
    }

    public function edit(SalesDocument $document): View|RedirectResponse
    {
        $this->assertType($document);
        if (! $document->isEditable()) {
            return redirect()->route($this->routes.'.show', $document)->withErrors(['document' => 'This '.strtolower($document->typeLabel()).' can\'t be changed any more.']);
        }

        return $this->form($document->load('lines'));
    }

    public function update(Request $request, SalesDocument $document): RedirectResponse
    {
        $this->assertType($document);
        $doc = $this->sales->save($document, $this->type, $this->header($request), $this->rows($request), $request->user());

        return $this->afterSave($request, $doc);
    }

    public function destroy(SalesDocument $document): RedirectResponse
    {
        $this->assertType($document);
        $label = $document->displayNumber();
        $this->sales->deleteDraft($document);

        return redirect()->route($this->routes.'.index')->with('status', "{$label} deleted.");
    }

    protected function afterSave(Request $request, SalesDocument $doc): RedirectResponse
    {
        return redirect()->route($this->routes.'.show', $doc)->with('status', 'Saved.');
    }

    protected function filterStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    protected function statusFilters(): array
    {
        return [];
    }

    protected function assertType(SalesDocument $document): void
    {
        abort_unless($document->type === $this->type, 404);
    }

    protected function form(SalesDocument $doc): View
    {
        $lines = $doc->exists
            ? $doc->lines->map(fn ($l) => [
                'description' => $l->description, 'quantity' => $l->quantityText(),
                'unit_price' => Money::input($l->unit_price) ?: '0', 'account_id' => $l->account_id, 'tax_code_id' => $l->tax_code_id,
            ])->all()
            : [];
        $lines = old('lines', $lines);

        $customers = Customer::active()->orderBy('name')->get();
        if ($doc->customer_id && ! $customers->contains('id', $doc->customer_id)) {
            $customers->push($doc->customer);
        }
        $incomeAccounts = Account::active()->where('type', 'income')->orderBy('code')->get();
        $defaultAccount = $incomeAccounts->first()?->id;
        $suggested = $doc->customer_id ? Customer::find($doc->customer_id)?->suggestedTaxCodeId() : TaxCode::where('code', 'S-SR')->value('id');
        while (count($lines) < 3) {
            $lines[] = ['description' => null, 'quantity' => '1', 'unit_price' => null, 'account_id' => $defaultAccount, 'tax_code_id' => $suggested];
        }

        return view('sales.documents.form', [
            'doc' => $doc,
            'type' => $this->type,
            'routes' => $this->routes,
            'lines' => array_values($lines),
            'customers' => $customers,
            'projects' => Project::whereNotNull('customer_id')->where(fn ($q) => $q->open()->orWhere('id', $doc->project_id))->orderBy('code')->get(['id', 'code', 'name', 'customer_id']),
            'incomeAccounts' => $incomeAccounts,
            'taxCodes' => TaxCode::where('is_active', true)->where('direction', 'sales')->orderBy('code')->get(),
            'company' => Company::current(),
        ]);
    }

    protected function header(Request $request): array
    {
        return $request->validate([
            'customer_id' => ['required', Rule::exists('customers', 'id')],
            'project_id' => ['nullable', Rule::exists('projects', 'id')->where('customer_id', $request->input('customer_id'))],
            'issue_date' => ['required', 'date'],
            'supply_date' => ['nullable', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:issue_date'],
            'valid_until' => ['nullable', 'date', 'after_or_equal:issue_date'],
            'emirate' => ['nullable', Rule::in(config('erp.emirates'))],
            'reference' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], ['project_id.exists' => 'Pick a project for this customer, or leave it empty.'], ['customer_id' => 'customer']);
    }

    /** Read the typed lines, skip empty ones and turn prices into fils. */
    protected function rows(Request $request): array
    {
        $request->validate([
            'lines' => ['required', 'array'],
            'lines.*.description' => ['nullable', 'string', 'max:255'],
            'lines.*.quantity' => ['nullable', 'string', 'max:20'],
            'lines.*.unit_price' => ['nullable', 'string', 'max:20'],
            'lines.*.account_id' => ['nullable', Rule::exists('accounts', 'id')->where('type', 'income')],
            'lines.*.tax_code_id' => ['nullable', Rule::exists('tax_codes', 'id')->where('direction', 'sales')],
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
                $errors["lines.$i.account_id"] = "Line $n needs an income account.";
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
