<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CompanyController extends Controller
{
    public function edit(Request $request): View
    {
        return view('admin.company.edit', [
            'company' => Company::current(),
            'emirates' => config('erp.emirates'),
            'canEdit' => $request->user()->can('company.manage'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'legal_name' => ['nullable', 'string', 'max:190'],
            'trn' => ['nullable', 'digits:15'],
            'emirate' => ['nullable', Rule::in(config('erp.emirates'))],
            'address' => ['nullable', 'string', 'max:190'],
            'po_box' => ['nullable', 'string', 'max:20'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:190'],
            'website' => ['nullable', 'url', 'max:190'],
            'fiscal_year_start_month' => ['required', 'integer', 'between:1,12'],
            'vat_return_period' => ['required', Rule::in(['quarterly', 'monthly'])],
            'mohre_employer_id' => ['nullable', 'digits:13'],
            'wps_bank_routing_code' => ['nullable', 'digits:9'],
            'leave_day_basis' => ['nullable', Rule::in(['calendar', 'working'])],
            'invoice_bank_details' => ['nullable', 'string', 'max:500'],
            'invoice_terms' => ['nullable', 'string', 'max:1000'],
            'purchase_approval_limit' => ['nullable', 'string', 'max:20'],
        ], [
            'trn.digits' => 'The TRN is 15 digits, with no spaces.',
            'mohre_employer_id.digits' => 'The MOHRE employer ID is 13 digits. Add leading zeros if yours is shorter.',
            'wps_bank_routing_code.digits' => 'The routing code is 9 digits.',
        ]);
        $data['vat_registered'] = $request->boolean('vat_registered');
        $data['leave_day_basis'] = ($data['leave_day_basis'] ?? null) ?: (Company::current()->leave_day_basis ?? 'calendar');

        if (blank($data['purchase_approval_limit'] ?? null)) {
            unset($data['purchase_approval_limit']);
        } elseif (! Money::isValid($data['purchase_approval_limit']) || Money::parse($data['purchase_approval_limit']) < 0) {
            throw ValidationException::withMessages(['purchase_approval_limit' => 'Type the limit as an amount, like 5000. Use 0 to have every order need approval.']);
        } else {
            $data['purchase_approval_limit'] = Money::parse($data['purchase_approval_limit']);
        }
        Company::current()->update($data);

        return back()->with('status', 'Company settings saved.');
    }
}
