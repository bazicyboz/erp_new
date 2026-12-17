<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** Placeholder screen for modules that are planned but not built yet. */
class ModuleController extends Controller
{
    public function __invoke(string $module): View|RedirectResponse
    {
        abort_unless($info = config("erp.modules.$module"), 404);
        if (isset($info['route'])) {
            return redirect()->route($info['route']);
        }

        return view('modules.planned', ['key' => $module, 'module' => $info]);
    }
}
