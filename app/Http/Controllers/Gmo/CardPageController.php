<?php

namespace App\Http\Controllers\Gmo;

use App\Http\Controllers\Controller;
use App\Services\Gmo\GmoCardService;
use App\Services\Gmo\GmoErrorMessages;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class CardPageController extends Controller
{
    public function index(Request $request): View
    {
        return view('gmo.cards', [
            'memberId' => GmoCardService::memberId((string) $request->query('member_id', '')),
            'shopId' => (string) config('services.gmo.shop_id'),
            'tokenJsUrl' => (string) config('services.gmo.token_js_url', ''),
            'siteError' => GmoErrorMessages::siteConfigError(),
            'endpoint' => (string) config('services.gmo.endpoint', ''),
        ]);
    }
}
