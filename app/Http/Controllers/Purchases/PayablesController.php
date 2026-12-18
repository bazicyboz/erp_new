<?php

namespace App\Http\Controllers\Purchases;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Services\Purchases;
use Illuminate\View\View;

class PayablesController extends Controller
{
    public function __invoke(Purchases $purchases): View
    {
        $today = now(Company::current()->timezone)->startOfDay();

        return view('purchases.payables', ['aging' => $purchases->aging($today), 'today' => $today]);
    }
}
