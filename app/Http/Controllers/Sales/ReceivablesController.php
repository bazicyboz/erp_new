<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Services\Sales;
use Illuminate\View\View;

class ReceivablesController extends Controller
{
    public function __invoke(Sales $sales): View
    {
        $today = now(Company::current()->timezone)->startOfDay();

        return view('sales.receivables', ['aging' => $sales->aging($today), 'today' => $today]);
    }
}
