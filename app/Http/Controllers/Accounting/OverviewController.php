<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\JournalEntry;
use App\Services\Reports;
use App\Services\VatReturnReport;
use Illuminate\View\View;

class OverviewController extends Controller
{
    public function __invoke(Reports $reports, VatReturnReport $vat): View
    {
        $company = Company::current();
        $today = now($company->timezone)->toDateString();
        $quarterStart = now($company->timezone)->firstOfQuarter()->toDateString();
        $quarterEnd = now($company->timezone)->lastOfQuarter()->toDateString();
        $yearStart = $company->fiscalYearStart($today)->toDateString();
        $vatNow = $vat->build($quarterStart, $quarterEnd);

        return view('accounting.overview', [
            'company' => $company,
            'kpis' => [
                ['label' => 'Cash and bank', 'value' => $reports->balanceOfSubtype(['bank', 'cash'], $today), 'note' => 'All bank and cash accounts today'],
                ['label' => 'Customers owe us', 'value' => $reports->balanceOfSubtype('receivable', $today), 'note' => 'Accounts receivable'],
                ['label' => 'We owe suppliers', 'value' => $reports->balanceOfSubtype('payable', $today), 'note' => 'Accounts payable'],
                ['label' => 'VAT due this quarter', 'value' => $vatNow['b14'], 'note' => now($company->timezone)->firstOfQuarter()->format('M').' to '.now($company->timezone)->lastOfQuarter()->format('M Y').', so far'],
            ],
            'profit' => $reports->profitAndLoss($yearStart, $today),
            'yearStart' => $yearStart,
            'recent' => JournalEntry::with('lines')->latest('entry_date')->latest('id')->limit(8)->get(),
            'drafts' => JournalEntry::where('status', 'draft')->count(),
        ]);
    }
}
