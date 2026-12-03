<?php

namespace App\Http\Controllers\Gmo;

use App\Http\Controllers\Controller;
use App\Services\Gmo\GmoCardService;
use App\Services\Gmo\GmoErrorMessages;
use Illuminate\View\View;

final class ApiDocsController extends Controller
{
    public function index(): View
    {
        return view('gmo.api', [
            'endpoint' => (string) config('services.gmo.endpoint', ''),
            'shopId' => (string) config('services.gmo.shop_id'),
            'siteId' => (string) config('services.gmo.site_id'),
            'memberId' => GmoCardService::memberId(),
            'paymentsConfigured' => GmoErrorMessages::shopConfigError() === null,
            'cardsConfigured' => GmoErrorMessages::siteConfigError() === null,
        ]);
    }
}
