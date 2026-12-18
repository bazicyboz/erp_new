<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\CustomerPayment;
use App\Models\SalesDocument;
use App\Services\Sales;
use Illuminate\View\View;

class OverviewController extends Controller
{
    public function __invoke(Sales $sales): View
    {
        $company = Company::current();
        $today = now($company->timezone)->startOfDay();
        $monthStart = $today->copy()->startOfMonth()->toDateString();
        $aging = $sales->aging($today);

        $invoiced = SalesDocument::ofType('invoice')->whereIn('status', ['issued'])->whereDate('issue_date', '>=', $monthStart)->sum('total')
            - SalesDocument::ofType('credit_note')->where('status', 'issued')->whereDate('issue_date', '>=', $monthStart)->sum('total');
        $received = CustomerPayment::where('status', 'posted')->whereDate('payment_date', '>=', $monthStart)->sum('amount');
        $overdue = $aging['totals']['total'] - $aging['totals']['current'];

        return view('sales.overview', [
            'company' => $company,
            'kpis' => [
                ['label' => 'Customers owe', 'value' => $aging['totals']['total'], 'note' => count($aging['rows']).' customers with open invoices'],
                ['label' => 'Overdue', 'value' => $overdue, 'note' => 'Past the due date', 'bad' => $overdue > 0],
                ['label' => 'Invoiced this month', 'value' => (int) $invoiced, 'note' => 'Including VAT, less credit notes'],
                ['label' => 'Received this month', 'value' => (int) $received, 'note' => 'Customer payments'],
            ],
            'aging' => $aging,
            'recent' => SalesDocument::with('customer')->ofType('invoice')->latest('issue_date')->latest('id')->limit(8)->get(),
            'quotes' => SalesDocument::with('customer')->ofType('quotation')->whereIn('status', ['sent', 'accepted'])->latest('issue_date')->limit(5)->get(),
            'drafts' => SalesDocument::ofType('invoice')->where('status', 'draft')->count(),
        ]);
    }
}
