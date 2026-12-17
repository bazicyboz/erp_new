<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Services\Reports;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function trialBalance(Request $request, Reports $reports): View
    {
        $asOf = $this->asOf($request);

        return view('accounting.reports.trial-balance', ['asOf' => $asOf, 'report' => $reports->trialBalance($asOf)]);
    }

    public function profitAndLoss(Request $request, Reports $reports): View
    {
        $company = Company::current();
        $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);
        $to = $request->input('to', now($company->timezone)->toDateString());
        $from = $request->input('from', $company->fiscalYearStart($to)->toDateString());

        return view('accounting.reports.profit-and-loss', ['from' => $from, 'to' => $to, 'report' => $reports->profitAndLoss($from, $to)]);
    }

    public function balanceSheet(Request $request, Reports $reports): View
    {
        $asOf = $this->asOf($request);

        return view('accounting.reports.balance-sheet', ['asOf' => $asOf, 'report' => $reports->balanceSheet($asOf)]);
    }

    private function asOf(Request $request): string
    {
        $request->validate(['as_of' => ['nullable', 'date']]);

        return $request->input('as_of', now(Company::current()->timezone)->toDateString());
    }
}
