<?php

namespace App\Http\Controllers;

use App\Services\Gmo\GmoErrorMessages;
use Illuminate\View\View;

final class HomeController extends Controller
{
    public function index(): View
    {
        return view('home', [
            'paymentsConfigured' => GmoErrorMessages::shopConfigError() === null,
            'cardsConfigured' => GmoErrorMessages::siteConfigError() === null,
            'endpoint' => (string) config('services.gmo.endpoint', ''),
        ]);
    }
}
