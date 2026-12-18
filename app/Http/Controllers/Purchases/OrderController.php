<?php

namespace App\Http\Controllers\Purchases;

use App\Models\PurchaseDocument;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OrderController extends DocumentController
{
    protected string $type = 'order';

    protected string $routes = 'purchases.orders';

    public function submit(Request $request, PurchaseDocument $document): RedirectResponse
    {
        $this->assertType($document);
        $order = $this->purchases->submitOrder($document, $request->user());

        return redirect()->route('purchases.orders.show', $order)->with('status', $order->status === 'approved'
            ? "{$order->number} is within the approval limit, so it's approved. You can send it to the supplier."
            : "{$order->number} is above the approval limit and waits for approval.");
    }

    public function approvals(Request $request): View
    {
        $orders = PurchaseDocument::with(['supplier', 'creator'])->ofType('order')->where('status', 'pending')
            ->orderBy('submitted_at')->get();

        return view('purchases.orders.approvals', [
            'orders' => $orders,
            'mine' => $orders->where('created_by', $request->user()->id),
            'limit' => $this->purchases->approvalLimit(),
        ]);
    }

    public function approve(Request $request, PurchaseDocument $document): RedirectResponse
    {
        $this->assertType($document);
        $this->purchases->approveOrder($document, $request->user());

        return back()->with('status', "{$document->number} approved.");
    }

    public function reject(Request $request, PurchaseDocument $document): RedirectResponse
    {
        $this->assertType($document);
        $data = $request->validate(['review_note' => ['required', 'string', 'max:255']], [], ['review_note' => 'reason']);
        $this->purchases->rejectOrder($document, $request->user(), $data['review_note']);

        return back()->with('status', "{$document->number} sent back with your note.");
    }

    public function cancel(Request $request, PurchaseDocument $document): RedirectResponse
    {
        $this->assertType($document);
        $data = $request->validate(['reason' => ['required', 'string', 'max:150']]);
        $this->purchases->cancelOrder($document, $data['reason']);

        return redirect()->route('purchases.orders.show', $document)->with('status', "{$document->number} cancelled.");
    }

    public function makeBill(Request $request, PurchaseDocument $document): RedirectResponse
    {
        $this->assertType($document);
        $bill = $this->purchases->billFromOrder($document->load('lines'), $request->user());

        return redirect()->route('purchases.bills.edit', $bill)->with('status', "Draft bill made from {$document->number}. Add the supplier's invoice number and date, check the amounts, then post it.");
    }

    protected function afterSave(Request $request, PurchaseDocument $doc): RedirectResponse
    {
        if ($request->input('action') === 'submit') {
            return $this->submit($request, $doc);
        }

        return redirect()->route('purchases.orders.show', $doc)->with('status', "{$doc->number} saved as a draft.");
    }

    protected function statusFilters(): array
    {
        return PurchaseDocument::ORDER_STATUSES;
    }
}
