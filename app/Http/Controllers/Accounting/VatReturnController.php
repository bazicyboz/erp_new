<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Company;
use App\Models\VatReturn;
use App\Services\Ledger;
use App\Services\Reports;
use App\Services\VatReturnReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class VatReturnController extends Controller
{
    public function index(Request $request, VatReturnReport $vat): View
    {
        [$from, $to] = $this->period($request);
        $company = Company::current();

        return view('accounting.vat.index', [
            'company' => $company,
            'report' => $vat->build($from, $to),
            'filed' => VatReturn::with('filer')->orderByDesc('period_end')->get(),
            'alreadyFiled' => VatReturn::where('period_start', $from)->where('period_end', $to)->first(),
            'quarters' => $this->quarters(),
        ]);
    }

    public function export(Request $request, VatReturnReport $vat): StreamedResponse
    {
        [$from, $to] = $this->period($request);
        $rows = $vat->csvRows($vat->build($from, $to));

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            foreach ($rows as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, "vat-201-{$from}-to-{$to}.csv", ['Content-Type' => 'text/csv']);
    }

    /**
     * Record that the return was filed on the FTA portal: keep the figures, move the VAT balances
     * to "VAT payable to FTA", and lock the books up to the end of the period.
     */
    public function store(Request $request, VatReturnReport $vat, Ledger $ledger, Reports $reports): RedirectResponse
    {
        [$from, $to] = $this->period($request);
        $request->validate(['confirm' => ['accepted']], ['confirm.accepted' => 'Tick the box to confirm the return was submitted on the FTA portal.']);

        if (VatReturn::where('period_start', $from)->where('period_end', $to)->exists()) {
            throw ValidationException::withMessages(['confirm' => 'This period is already marked as filed.']);
        }
        $company = Company::current();
        if ($company->isLocked($to)) {
            throw ValidationException::withMessages(['confirm' => 'The books are already locked for this period, so the VAT can\'t be moved. Pick a later period.']);
        }

        $report = $vat->build($from, $to);

        DB::transaction(function () use ($request, $from, $to, $report, $ledger, $reports) {
            $return = VatReturn::create([
                'period_start' => $from,
                'period_end' => $to,
                'figures' => $report,
                'net_vat_due' => $report['b14'],
                'filed_by' => $request->user()->id,
                'filed_at' => now(),
            ]);

            $output = Account::bySubtype('vat_output');
            $input = Account::bySubtype('vat_input');
            $due = Account::bySubtype('vat_due');
            $outBal = $output ? $reports->balanceOfSubtype('vat_output', $to) : 0;
            $inBal = $input ? $reports->balanceOfSubtype('vat_input', $to) : 0;

            if ($due && ($outBal !== 0 || $inBal !== 0)) {
                $rows = [];
                $line = fn ($account, int $amount, string $text) => [
                    'account_id' => $account->id, 'description' => $text,
                    'debit' => $amount > 0 ? $amount : 0, 'credit' => $amount < 0 ? -$amount : 0,
                ];
                if ($outBal !== 0) {
                    $rows[] = $line($output, $outBal, 'Clear output VAT');
                }
                if ($inBal !== 0) {
                    $rows[] = $line($input, -$inBal, 'Clear input VAT');
                }
                $net = $outBal - $inBal;
                if ($net !== 0) {
                    $rows[] = $line($due, -$net, $net > 0 ? 'VAT payable for the period' : 'VAT refund due for the period');
                }
                $ledger->record([
                    'entry_date' => $to,
                    'reference' => 'VAT 201',
                    'memo' => 'VAT return '.Carbon::parse($from)->format('j M Y').' to '.Carbon::parse($to)->format('j M Y'),
                ], $rows, $request->user(), $return);
            }

            $ledger->lockBooks($to, $request->user());
        });

        return redirect()->route('accounting.vat.index', ['from' => $from, 'to' => $to])
            ->with('status', 'Return marked as filed. The VAT balance moved to VAT payable to FTA and the books are locked up to '.Carbon::parse($to)->format('j M Y').'.');
    }

    private function period(Request $request): array
    {
        $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);
        $tz = Company::current()->timezone;
        $from = $request->input('from', now($tz)->firstOfQuarter()->toDateString());
        $to = $request->input('to', Carbon::parse($from)->lastOfQuarter()->toDateString());

        return [Carbon::parse($from)->toDateString(), Carbon::parse($to)->toDateString()];
    }

    private function quarters(): array
    {
        $tz = Company::current()->timezone;
        $start = now($tz)->firstOfQuarter();
        $list = [];
        for ($i = 0; $i < 6; $i++) {
            $q = $start->copy()->subQuarters($i);
            $list[] = ['from' => $q->toDateString(), 'to' => $q->copy()->lastOfQuarter()->toDateString(),
                'label' => $q->format('M').' to '.$q->copy()->lastOfQuarter()->format('M Y')];
        }

        return $list;
    }
}
