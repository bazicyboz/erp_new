<?php

namespace App\Http\Controllers\Sales;

use App\Models\SalesDocument;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class QuotationController extends DocumentController
{
    protected string $type = 'quotation';

    protected string $routes = 'sales.quotations';

    public function status(Request $request, SalesDocument $document): RedirectResponse
    {
        $this->assertType($document);
        $data = $request->validate(['status' => ['required', Rule::in(['draft', 'sent', 'accepted', 'declined'])]]);
        $this->sales->setQuotationStatus($document, $data['status']);

        return back()->with('status', "{$document->number} marked as ".strtolower(SalesDocument::QUOTE_STATUSES[$data['status']]).'.');
    }

    public function convert(Request $request, SalesDocument $document): RedirectResponse
    {
        $this->assertType($document);
        $invoice = $this->sales->convertQuotation($document, $request->user());

        return redirect()->route('sales.invoices.edit', $invoice)->with('status', "Draft invoice made from {$document->number}. Check it, then issue it.");
    }

    protected function afterSave(Request $request, SalesDocument $doc): RedirectResponse
    {
        return redirect()->route('sales.quotations.show', $doc)->with('status', "Quotation {$doc->number} saved.");
    }

    protected function statusFilters(): array
    {
        return SalesDocument::QUOTE_STATUSES;
    }
}
