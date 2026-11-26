<?php

namespace App\Modules\Public\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Settings\Models\CompanySetting;
use Illuminate\View\View;

class AllergenController extends Controller
{
    public function __invoke(): View
    {
        $settings = CompanySetting::first() ?? new CompanySetting();

        return view('public.pages.allergens', compact('settings'));
    }
}
