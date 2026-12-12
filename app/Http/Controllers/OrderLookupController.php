<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class OrderLookupController extends Controller
{
    public function create(): View
    {
        return view('orders.lookup');
    }

    /**
     * Order code + phone is the guest's proof of identity — no login
     * needed. Matches on the shipping address's phone, since a guest order
     * has no user account to check against.
     */
    public function show(Request $request): View
    {
        $data = $request->validate([
            'order_code' => ['required', 'string', 'max:50'],
            'phone' => ['required', 'string', 'max:20'],
        ]);

        $order = Order::where('order_code', $data['order_code'])
            // Older orders kept the number as typed ('0912 345 678'): compare
            // both sides without separators, in either 0… or +84… form.
            ->whereHas('address', fn ($q) => $q->whereIn(
                DB::raw("replace(replace(replace(replace(phone, ' ', ''), '.', ''), '-', ''), '+', '')"),
                $this->phoneSpellings($data['phone']),
            ))
            ->with(['items', 'address', 'payment'])
            ->first();

        if (! $order) {
            // Keep what was typed: a miss usually means one small typo.
            $request->flash();

            return view('orders.lookup', [
                'error' => 'Không tìm thấy đơn hàng khớp với mã đơn và số điện thoại đã nhập.',
            ]);
        }

        return view('orders.show', ['order' => $order, 'isGuestView' => true]);
    }

    /**
     * Reachable only via a valid signed URL (route middleware 'signed'),
     * generated once at the end of guest checkout — that signature is
     * what proves ownership here, no further check needed.
     */
    public function confirmation(Order $order): View
    {
        $order->load(['items', 'address', 'payment']);

        return view('orders.show', ['order' => $order, 'isGuestView' => true]);
    }

    /**
     * The number as stored, separators removed: '0912345678' or '84912345678'.
     *
     * @return list<string>
     */
    private function phoneSpellings(string $phone): array
    {
        $local = User::normalizePhone($phone);

        return str_starts_with($local, '0') ? [$local, '84'.substr($local, 1)] : [$local];
    }
}
