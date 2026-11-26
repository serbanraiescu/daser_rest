<?php

namespace App\View\Components;

use App\Modules\Public\Support\AllergenNotice;
use Illuminate\View\Component;
use Illuminate\View\View;

class AllergenInformation extends Component
{
    public array $notice;

    public function __construct(public string $titleId = 'allergen-page-title')
    {
        $this->notice = AllergenNotice::content();
    }

    public function render(): View
    {
        return view('components.allergen-information');
    }
}
