<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

/** Placeholder screen for modules that are planned but not built yet. */
class ModuleController extends Controller
{
    public function __invoke(string $module): View
    {
        abort_unless($info = config("erp.modules.$module"), 404);

        return view('modules.planned', ['key' => $module, 'module' => $info]);
    }
}
