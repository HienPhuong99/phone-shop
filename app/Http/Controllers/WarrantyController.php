<?php

namespace App\Http\Controllers;

use App\Models\SoldDevice;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WarrantyController extends Controller
{
    public function create(): View
    {
        return view('pages.warranty-check');
    }

    /**
     * Anyone holding the phone can check it, so the answer names the phone and
     * its dates only: never the buyer, the order code or the price. A POST,
     * so IMEIs stay out of URLs, server logs and browser history.
     */
    public function show(Request $request): View
    {
        $typed = $request->validate(['imei' => ['required', 'string', 'max:40']])['imei'];
        $imei = SoldDevice::normalizeImei($typed);

        return view('pages.warranty-check', [
            'typed' => $typed,
            'invalid' => $imei === null,
            'device' => $imei === null ? null : SoldDevice::with('orderItem.order')->firstWhere('imei', $imei),
        ]);
    }
}
