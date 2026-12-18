<?php

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The menu link: managers land on the project list, everyone else on their own timesheet. */
class HomeController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($user->can('projects.view')) {
            return redirect()->route('projects.index');
        }
        abort_unless($user->can('timesheets.submit'), 403);

        return redirect()->route('projects.timesheet');
    }
}
