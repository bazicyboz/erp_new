<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Company;
use App\Models\JournalLine;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Financial reports, worked out from posted journal lines. Amounts are fils.
 * "Balance" is shown the natural way round: assets and expenses positive when debit,
 * liabilities, equity and income positive when credit.
 */
class Reports
{
    /** Debit and credit totals per account for posted entries, optionally between two dates (inclusive). */
    public function totals(?string $from, ?string $to, array $excludeSourceTypes = []): Collection
    {
        return JournalLine::query()
            ->join('journal_entries as je', 'je.id', '=', 'journal_lines.journal_entry_id')
            ->whereIn('je.status', ['posted', 'reversed'])
            ->when($from, fn ($q) => $q->whereDate('je.entry_date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('je.entry_date', '<=', $to))
            ->when($excludeSourceTypes, fn ($q) => $q->where(fn ($q) => $q->whereNull('je.source_type')->orWhereNotIn('je.source_type', $excludeSourceTypes)))
            ->groupBy('journal_lines.account_id')
            ->select('journal_lines.account_id', DB::raw('SUM(journal_lines.debit) as dr'), DB::raw('SUM(journal_lines.credit) as cr'))
            ->get()
            ->keyBy('account_id')
            ->map(fn ($r) => ['dr' => (int) $r->dr, 'cr' => (int) $r->cr]);
    }

    public static function natural(Account $account, int $dr, int $cr): int
    {
        return $account->isDebitNormal() ? $dr - $cr : $cr - $dr;
    }

    /** Balance of every account with a given subtype, as of a date. */
    public function balanceOfSubtype(string|array $subtypes, ?string $asOf = null): int
    {
        $accounts = Account::whereIn('subtype', (array) $subtypes)->get();
        $totals = $this->totals(null, $asOf);

        return $accounts->sum(fn ($a) => self::natural($a, $totals[$a->id]['dr'] ?? 0, $totals[$a->id]['cr'] ?? 0));
    }

    public function trialBalance(string $asOf): array
    {
        $totals = $this->totals(null, $asOf);
        $rows = Account::orderBy('code')->get()
            ->filter(fn ($a) => isset($totals[$a->id]))
            ->map(function ($a) use ($totals) {
                $net = $totals[$a->id]['dr'] - $totals[$a->id]['cr'];

                return ['account' => $a, 'debit' => max($net, 0), 'credit' => max(-$net, 0)];
            })->values();

        return [
            'rows' => $rows,
            'debit' => $rows->sum('debit'),
            'credit' => $rows->sum('credit'),
        ];
    }

    public function profitAndLoss(string $from, string $to): array
    {
        $totals = $this->totals($from, $to);
        $accounts = Account::whereIn('type', ['income', 'expense'])->orderBy('code')->get();

        $section = fn ($filter) => $accounts->filter($filter)
            ->map(fn ($a) => ['account' => $a, 'amount' => self::natural($a, $totals[$a->id]['dr'] ?? 0, $totals[$a->id]['cr'] ?? 0)])
            ->filter(fn ($r) => $r['amount'] !== 0)->values();

        $income = $section(fn ($a) => $a->type === 'income');
        $cost = $section(fn ($a) => $a->type === 'expense' && $a->subtype === 'cost_of_sales');
        $expenses = $section(fn ($a) => $a->type === 'expense' && $a->subtype !== 'cost_of_sales');

        $totalIncome = $income->sum('amount');
        $totalCost = $cost->sum('amount');
        $totalExpenses = $expenses->sum('amount');

        return [
            'income' => $income, 'cost' => $cost, 'expenses' => $expenses,
            'total_income' => $totalIncome,
            'total_cost' => $totalCost,
            'gross_profit' => $totalIncome - $totalCost,
            'total_expenses' => $totalExpenses,
            'net_profit' => $totalIncome - $totalCost - $totalExpenses,
        ];
    }

    public function netProfit(?string $from, string $to): int
    {
        $totals = $this->totals($from, $to);

        return Account::whereIn('type', ['income', 'expense'])->get()
            ->sum(fn ($a) => ($totals[$a->id]['cr'] ?? 0) - ($totals[$a->id]['dr'] ?? 0));
    }

    public function balanceSheet(string $asOf): array
    {
        $company = Company::current();
        $yearStart = $company->fiscalYearStart($asOf);
        $totals = $this->totals(null, $asOf);
        $accounts = Account::whereIn('type', ['asset', 'liability', 'equity'])->orderBy('code')->get();

        $section = fn ($type) => $accounts->where('type', $type)
            ->map(fn ($a) => ['account' => $a, 'amount' => self::natural($a, $totals[$a->id]['dr'] ?? 0, $totals[$a->id]['cr'] ?? 0)])
            ->filter(fn ($r) => $r['amount'] !== 0)->values();

        $assets = $section('asset');
        $liabilities = $section('liability');
        $equity = $section('equity');

        $earlier = $this->netProfit(null, $yearStart->copy()->subDay()->toDateString());
        $thisYear = $this->netProfit($yearStart->toDateString(), $asOf);
        if ($earlier !== 0) {
            $equity->push(['account' => null, 'label' => 'Profit from earlier years (not yet moved to retained earnings)', 'amount' => $earlier]);
        }
        $equity->push(['account' => null, 'label' => 'Profit this financial year (from '.$yearStart->format('j M Y').')', 'amount' => $thisYear]);

        $totalAssets = $assets->sum('amount');
        $totalLiabilities = $liabilities->sum('amount');
        $totalEquity = $equity->sum('amount');

        return [
            'assets' => $assets, 'liabilities' => $liabilities, 'equity' => $equity,
            'total_assets' => $totalAssets,
            'total_liabilities' => $totalLiabilities,
            'total_equity' => $totalEquity,
            'balanced' => $totalAssets === $totalLiabilities + $totalEquity,
        ];
    }

    /** One account's lines with a running balance. */
    public function ledger(Account $account, string $from, string $to): array
    {
        $before = $this->totals(null, Carbon::parse($from)->subDay()->toDateString())[$account->id] ?? ['dr' => 0, 'cr' => 0];
        $opening = self::natural($account, $before['dr'], $before['cr']);

        $lines = JournalLine::query()
            ->with('entry')
            ->select('journal_lines.*')
            ->join('journal_entries as je', 'je.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_lines.account_id', $account->id)
            ->whereIn('je.status', ['posted', 'reversed'])
            ->whereDate('je.entry_date', '>=', $from)
            ->whereDate('je.entry_date', '<=', $to)
            ->orderBy('je.entry_date')->orderBy('je.number')->orderBy('journal_lines.line_no')
            ->get();

        $running = $opening;
        $rows = $lines->map(function ($line) use (&$running, $account) {
            $running += self::natural($account, $line->debit, $line->credit);

            return ['line' => $line, 'balance' => $running];
        });

        return ['opening' => $opening, 'rows' => $rows, 'closing' => $running,
            'debit' => (int) $lines->sum('debit'), 'credit' => (int) $lines->sum('credit')];
    }
}
