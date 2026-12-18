<?php

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Services\Projects;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Turn approved, unbilled hours into a draft invoice. */
class BillingController extends Controller
{
    public function __construct(private Projects $projects) {}

    public function create(Request $request, Project $project): View
    {
        $upTo = $request->date('up_to')?->toDateString();

        return view('projects.bill', [
            'project' => $project->load('customer'),
            'upTo' => $upTo,
            'lines' => $this->projects->unbilled($project, $upTo),
        ]);
    }

    public function store(Request $request, Project $project): RedirectResponse
    {
        $data = $request->validate(['up_to' => ['nullable', 'date']]);
        $invoice = $this->projects->billHours($project, $data['up_to'] ?? null, $request->user());

        return redirect()->route('sales.invoices.show', $invoice)
            ->with('status', 'Draft invoice made from the approved hours. Check it, then issue it.');
    }
}
