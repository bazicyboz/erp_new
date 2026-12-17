<?php

namespace App\Http\Controllers\Sales;

use App\Models\Company;
use App\Models\SalesDocument;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class InvoiceController extends DocumentController
{
    protected string $type = 'invoice';

    protected string $routes = 'sales.invoices';

    public function issue(Request $request, SalesDocument $document): RedirectResponse
    {
        $this->assertType($document);
        $doc = $this->sales->issue($document, $request->user());

        return redirect()->route('sales.invoices.show', $doc)->with('status', "Issued as {$doc->number} and posted to the books.");
    }

    public function markSent(SalesDocument $document): RedirectResponse
    {
        $this->assertType($document);
        abort_unless($document->status === 'issued', 404);
        $document->update(['sent_at' => $document->sent_at ? null : now()]);

        return back()->with('status', $document->sent_at ? 'Marked as sent to the customer.' : 'Marked as not sent.');
    }

    public function void(Request $request, SalesDocument $document): RedirectResponse
    {
        $this->assertType($document);
        $data = $request->validate([
            'void_date' => ['required', 'date', 'after_or_equal:'.$document->issue_date->toDateString()],
            'reason' => ['required', 'string', 'max:150'],
        ], ['void_date.after_or_equal' => 'The void date can\'t be before the invoice date.']);
        $this->sales->void($document, $data['void_date'], $data['reason'], $request->user());

        return redirect()->route('sales.invoices.show', $document)->with('status', "{$document->number} voided. Its entry in the books was reversed.");
    }

    public function creditForm(SalesDocument $document): View|RedirectResponse
    {
        $this->assertType($document);
        if ($document->status !== 'issued' || $document->balance() <= 0) {
            return redirect()->route('sales.invoices.show', $document)->withErrors(['document' => 'Credit notes can be raised only on issued invoices with something still unpaid.']);
        }

        return view('sales.credit-notes.create', [
            'invoice' => $document->load(['customer', 'lines.taxCode']),
            'today' => now(Company::current()->timezone)->toDateString(),
        ]);
    }

    public function credit(Request $request, SalesDocument $document): RedirectResponse
    {
        $this->assertType($document);
        $data = $request->validate([
            'credit_date' => ['required', 'date'],
            'reason' => ['required', 'string', 'max:255'],
            'credit' => ['required', 'array'],
            'credit.*.line_id' => ['required', 'integer'],
            'credit.*.quantity' => ['nullable', 'string', 'max:20'],
        ]);
        try {
            $note = $this->sales->creditNote($document, $data['credit_date'], $data['reason'], $data['credit'], $request->user());
        } catch (ValidationException $e) {
            return back()->withInput()->withErrors($e->errors());
        }

        return redirect()->route('sales.credit-notes.show', $note)->with('status', "Credit note {$note->number} issued against {$document->number} and posted to the books.");
    }

    protected function afterSave(Request $request, SalesDocument $doc): RedirectResponse
    {
        if ($request->input('action') === 'issue') {
            try {
                $doc = $this->sales->issue($doc, $request->user());
            } catch (ValidationException $e) {
                return redirect()->route('sales.invoices.edit', $doc)->withErrors($e->errors())->with('status', 'Saved as a draft, but not issued.');
            }

            return redirect()->route('sales.invoices.show', $doc)->with('status', "Issued as {$doc->number} and posted to the books.");
        }

        return redirect()->route('sales.invoices.show', $doc)->with('status', 'Draft saved. It gets a number and reaches the books when you issue it.');
    }

    protected function statusFilters(): array
    {
        return ['draft' => 'Drafts', 'unpaid' => 'Unpaid', 'overdue' => 'Overdue', 'paid' => 'Paid', 'void' => 'Void'];
    }

    protected function filterStatus($query, string $status)
    {
        $today = now(Company::current()->timezone)->toDateString();

        return match ($status) {
            'unpaid' => $query->openInvoices(),
            'overdue' => $query->openInvoices()->whereDate('due_date', '<', $today),
            'paid' => $query->where('status', 'issued')->whereRaw(SalesDocument::BALANCE_SQL.' <= 0'),
            default => $query->where('status', $status),
        };
    }
}
