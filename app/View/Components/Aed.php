<?php

namespace App\View\Components;

use App\Support\Money;
use Illuminate\View\Component;

/** <x-aed :fils="125050" /> prints 1,250.50; negatives in brackets. */
class Aed extends Component
{
    public function __construct(public int $fils, public bool $blankZero = false) {}

    public function render(): string
    {
        $text = ($this->blankZero && $this->fils === 0) ? '' : Money::format($this->fils, true);

        return '<span class="money'.($this->fils < 0 ? ' dn' : '').'">'.e($text).'</span>';
    }
}
