<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\TaxCode;
use App\Models\VatReturn;
use App\Services\Ledger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function edit(): View
    {
        return view('accounting.settings', [
            'company' => Company::current(),
            'taxCodes' => TaxCode::with(['outputAccount', 'inputAccount'])->orderBy('direction', 'desc')->orderBy('code')->get(),
        ]);
    }

    public function lock(Request $request, Ledger $ledger): RedirectResponse
    {
        $data = $request->validate(['books_locked_until' => ['nullable', 'date', 'before_or_equal:today']]);
        $lastFiled = VatReturn::max('period_end');
        if ($lastFiled && (($data['books_locked_until'] ?? null) === null || $data['books_locked_until'] < $lastFiled)) {
            return back()->withErrors(['books_locked_until' => 'A VAT return is filed up to '.Carbon::parse($lastFiled)->format('j M Y').', so the books stay locked at least to that date.'])->withInput();
        }
        $ledger->lockBooks($data['books_locked_until'] ?? null, $request->user());

        return back()->with('status', $data['books_locked_until'] ?? null
            ? 'Books locked up to '.Carbon::parse($data['books_locked_until'])->format('j M Y').'.'
            : 'Lock date removed. Any date can be posted to.');
    }
}
