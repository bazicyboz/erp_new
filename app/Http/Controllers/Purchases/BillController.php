<?php

namespace App\Http\Controllers\Purchases;

use App\Models\Company;
use App\Models\PurchaseDocument;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class BillController extends DocumentController
{
    protected string $type = 'bill';

    protected string $routes = 'purchases.bills';

    public function post(Request $request, PurchaseDocument $document): RedirectResponse
    {
        $this->assertType($document);
        $doc = $this->purchases->postBill($document, $request->user());

        return redirect()->route('purchases.bills.show', $doc)->with('status', "Posted as {$doc->number}.");
    }

    public function void(Request $request, PurchaseDocument $document): RedirectResponse
    {
        $this->assertType($document);
        $data = $request->validate([
            'void_date' => ['required', 'date', 'after_or_equal:'.$document->issue_date->toDateString()],
            'reason' => ['required', 'string', 'max:150'],
        ], ['void_date.after_or_equal' => 'The void date can\'t be before the bill date.']);
        $this->purchases->voidBill($document, $data['void_date'], $data['reason'], $request->user());

        return redirect()->route('purchases.bills.show', $document)->with('status', "{$document->number} voided. Its entry in the books was reversed.");
    }

    protected function afterSave(Request $request, PurchaseDocument $doc): RedirectResponse
    {
        if ($request->input('action') === 'post') {
            try {
                $doc = $this->purchases->postBill($doc, $request->user());
            } catch (ValidationException $e) {
                return redirect()->route('purchases.bills.edit', $doc)->withErrors($e->errors())->with('status', 'Saved as a draft, but not posted.');
            }

            return redirect()->route('purchases.bills.show', $doc)->with('status', "Posted as {$doc->number}.");
        }

        return redirect()->route('purchases.bills.show', $doc)->with('status', 'Draft saved. It gets a number and reaches the books when you post it.');
    }

    protected function statusFilters(): array
    {
        return ['draft' => 'Drafts', 'unpaid' => 'To pay', 'overdue' => 'Overdue', 'paid' => 'Paid', 'void' => 'Void'];
    }

    protected function filterStatus($query, string $status)
    {
        $today = now(Company::current()->timezone)->toDateString();

        return match ($status) {
            'unpaid' => $query->openBills(),
            'overdue' => $query->openBills()->whereDate('due_date', '<', $today),
            'paid' => $query->where('status', 'posted')->whereRaw(PurchaseDocument::BALANCE_SQL.' <= 0'),
            default => $query->where('status', $status),
        };
    }
}
