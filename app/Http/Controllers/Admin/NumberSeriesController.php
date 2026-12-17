<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\NumberSeries;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NumberSeriesController extends Controller
{
    public function index(Request $request): View
    {
        return view('admin.series.index', [
            'series' => NumberSeries::orderBy('label')->get(),
            'canEdit' => $request->user()->can('company.manage'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'series' => ['required', 'array'],
            'series.*.prefix' => ['required', 'alpha_dash', 'max:20'],
            'series.*.next_number' => ['required', 'integer', 'min:1'],
            'series.*.padding' => ['required', 'integer', 'between:1,10'],
        ]);

        foreach ($data['series'] as $id => $row) {
            $series = NumberSeries::findOrFail($id);
            if ($row['next_number'] < $series->next_number) {
                return back()->withErrors(["series.$id.next_number" => $series->label.' can\'t go back below '.$series->next_number.', or numbers would repeat.'])->withInput();
            }
            $series->update([
                'prefix' => strtoupper($row['prefix']),
                'next_number' => $row['next_number'],
                'padding' => $row['padding'],
                'include_year' => (bool) ($row['include_year'] ?? false),
            ]);
        }

        return back()->with('status', 'Numbering saved.');
    }
}
