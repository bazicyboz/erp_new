<?php

namespace App\View\Components;

use App\Models\Company;
use Illuminate\View\Component;
use Illuminate\View\View;

class AppLayout extends Component
{
    public function __construct(public ?string $title = null) {}

    public function render(): View
    {
        return view('layouts.app', ['companyName' => Company::current()->name]);
    }
}
