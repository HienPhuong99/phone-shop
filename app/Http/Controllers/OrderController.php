<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function index(Request $request): View
    {
        $orders = $request->user()->orders()->latest()->paginateToLastPage(10);

        return view('orders.index', compact('orders'));
    }

    public function show(Request $request, Order $order): View
    {
        abort_unless($order->user_id === $request->user()->id, 403);

        $order->load(['items.product', 'items.devices', 'address', 'payment']);

        return view('orders.show', [
            'order' => $order,
            'isGuestView' => false,
            'reviewedProductIds' => $request->user()->reviews()->pluck('product_id')->all(),
        ]);
    }
}
