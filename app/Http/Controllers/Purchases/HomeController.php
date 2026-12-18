<?php

namespace App\Http\Controllers\Purchases;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Finance lands on bills; everyone else on their own expense claims. */
class HomeController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($user->can('purchases.view')) {
            return redirect()->route('purchases.bills.index');
        }
        abort_unless($user->can('expenses.submit') || $user->can('expenses.approve'), 403);

        return redirect()->route('purchases.expenses.mine');
    }
}
