<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Holiday;
use App\Services\Leave;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HolidayController extends Controller
{
    public function index(Leave $leave): View
    {
        $year = $leave->today()->year;

        return view('hr.holidays', [
            'holidays' => Holiday::where('date', '>=', "$year-01-01")->orderBy('date')->get(),
            'basis' => Company::current()->leave_day_basis,
            'today' => $leave->today(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date', 'unique:holidays,date'],
            'name' => ['required', 'string', 'max:100'],
        ], ['date.unique' => 'That date is already on the list.']);
        Holiday::create($data);

        return back()->with('status', 'Holiday added.');
    }

    public function destroy(Holiday $holiday): RedirectResponse
    {
        $holiday->delete();

        return back()->with('status', 'Holiday removed.');
    }
}
