<?php

namespace App\Services;

use App\Models\Account;
use App\Models\JournalLine;
use App\Models\VatReturn;

/**
 * Works out the UAE VAT 201 return boxes for a period from posted journal lines that carry a tax code.
 * Box numbers follow the FTA form. Amounts are fils.
 */
class VatReturnReport
{
    public function __construct(private Reports $reports) {}

    public function build(string $from, string $to): array
    {
        $emirates = config('erp.emirates');
        $box1 = collect($emirates)->mapWithKeys(fn ($e) => [$e => ['amount' => 0, 'vat' => 0]])->all();
        $boxes = [
            'b3' => ['amount' => 0, 'vat' => 0], // supplies subject to reverse charge
            'b4' => ['amount' => 0, 'vat' => 0], // zero-rated supplies
            'b5' => ['amount' => 0, 'vat' => 0], // exempt supplies
            'b9' => ['amount' => 0, 'vat' => 0], // standard-rated expenses
            'b10' => ['amount' => 0, 'vat' => 0], // reverse charge recoverable
        ];
        $unknownEmirate = 0;

        $lines = JournalLine::query()
            ->with('taxCode')
            ->select('journal_lines.*')
            ->join('journal_entries as je', 'je.id', '=', 'journal_lines.journal_entry_id')
            ->whereIn('je.status', ['posted', 'reversed'])
            ->whereDate('je.entry_date', '>=', $from)
            ->whereDate('je.entry_date', '<=', $to)
            ->whereNotNull('journal_lines.tax_code_id')
            ->get();

        foreach ($lines as $line) {
            $tax = $line->taxCode;
            if ($tax->direction === 'sales') {
                $sign = $line->credit > 0 ? 1 : -1;     // a sale is a credit; a debit on a sales code is a credit note
                $amount = $sign * ($line->credit + $line->debit);
                $vat = $sign * $line->tax_amount;
                if ($tax->kind === 'standard') {
                    if (isset($box1[$line->emirate])) {
                        $box1[$line->emirate]['amount'] += $amount;
                        $box1[$line->emirate]['vat'] += $vat;
                    } else {
                        $unknownEmirate += $amount;
                    }
                } elseif ($tax->kind === 'zero') {
                    $boxes['b4']['amount'] += $amount;
                } elseif ($tax->kind === 'exempt') {
                    $boxes['b5']['amount'] += $amount;
                }
            } else {
                $sign = $line->debit > 0 ? 1 : -1;      // a purchase is a debit; a credit is a supplier credit note
                $amount = $sign * ($line->debit + $line->credit);
                $vat = $sign * $line->tax_amount;
                if ($tax->kind === 'standard') {
                    $boxes['b9']['amount'] += $amount;
                    $boxes['b9']['vat'] += $vat;
                } elseif ($tax->kind === 'reverse_charge') {
                    $boxes['b3']['amount'] += $amount;
                    $boxes['b3']['vat'] += $vat;
                    $boxes['b10']['amount'] += $amount;
                    $boxes['b10']['vat'] += $vat;
                }
            }
        }

        $b1Amount = array_sum(array_column($box1, 'amount'));
        $b1Vat = array_sum(array_column($box1, 'vat'));
        $b8 = [
            'amount' => $b1Amount + $boxes['b3']['amount'] + $boxes['b4']['amount'] + $boxes['b5']['amount'],
            'vat' => $b1Vat + $boxes['b3']['vat'],
        ];
        $b11 = [
            'amount' => $boxes['b9']['amount'] + $boxes['b10']['amount'],
            'vat' => $boxes['b9']['vat'] + $boxes['b10']['vat'],
        ];

        // Check against the VAT accounts, leaving out the closing entries made when a return is filed.
        $movements = $this->reports->totals($from, $to, [VatReturn::class]);
        $out = Account::bySubtype('vat_output');
        $in = Account::bySubtype('vat_input');
        $ledgerOutput = $out ? ($movements[$out->id]['cr'] ?? 0) - ($movements[$out->id]['dr'] ?? 0) : 0;
        $ledgerInput = $in ? ($movements[$in->id]['dr'] ?? 0) - ($movements[$in->id]['cr'] ?? 0) : 0;

        return [
            'from' => $from,
            'to' => $to,
            'box1' => $box1,
            'b1_total' => ['amount' => $b1Amount, 'vat' => $b1Vat],
            ...$boxes,
            'b8' => $b8,
            'b11' => $b11,
            'b12' => $b8['vat'],
            'b13' => $b11['vat'],
            'b14' => $b8['vat'] - $b11['vat'],
            'unknown_emirate' => $unknownEmirate,
            'ledger_output' => $ledgerOutput,
            'ledger_input' => $ledgerInput,
            'matches_ledger' => $ledgerOutput === $b8['vat'] && $ledgerInput === $b11['vat'],
            'line_count' => $lines->count(),
        ];
    }

    /** Rows for the CSV download, in the order of the FTA form. */
    public function csvRows(array $r): array
    {
        $rows = [['Box', 'Description', 'Amount (AED)', 'VAT (AED)']];
        $i = 0;
        foreach ($r['box1'] as $emirate => $v) {
            $rows[] = ['1'.chr(97 + $i++), "Standard rated supplies in {$emirate}", self::aed($v['amount']), self::aed($v['vat'])];
        }
        $rows[] = ['3', 'Supplies subject to the reverse charge', self::aed($r['b3']['amount']), self::aed($r['b3']['vat'])];
        $rows[] = ['4', 'Zero rated supplies', self::aed($r['b4']['amount']), ''];
        $rows[] = ['5', 'Exempt supplies', self::aed($r['b5']['amount']), ''];
        $rows[] = ['8', 'Totals (sales)', self::aed($r['b8']['amount']), self::aed($r['b8']['vat'])];
        $rows[] = ['9', 'Standard rated expenses', self::aed($r['b9']['amount']), self::aed($r['b9']['vat'])];
        $rows[] = ['10', 'Supplies subject to the reverse charge', self::aed($r['b10']['amount']), self::aed($r['b10']['vat'])];
        $rows[] = ['11', 'Totals (expenses)', self::aed($r['b11']['amount']), self::aed($r['b11']['vat'])];
        $rows[] = ['12', 'Total value of due tax for the period', '', self::aed($r['b12'])];
        $rows[] = ['13', 'Total value of recoverable tax for the period', '', self::aed($r['b13'])];
        $rows[] = ['14', 'Payable tax for the period', '', self::aed($r['b14'])];

        return $rows;
    }

    private static function aed(int $fils): string
    {
        return number_format($fils / 100, 2, '.', '');
    }
}
