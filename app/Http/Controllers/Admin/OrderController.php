<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\AdminListFilterRequest;
use App\Models\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function index(AdminListFilterRequest $request): View
    {
        $orders = Order::query()
            ->with(['user'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.orders.index', compact('orders'));
    }

    public function show(Order $order): View
    {
        $order->load(['items', 'address', 'user', 'payment']);

        return view('admin.orders.show', compact('order'));
    }

    public function update(Request $request, Order $order): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:pending,paid,shipping,completed,cancelled'],
        ]);

        $updated = DB::transaction(function () use ($order, $data) {
            // Re-read under a lock so a double-submitted "cancel" (or a
            // VNPay IPN landing at the same moment) restores stock once.
            $order = Order::whereKey($order->id)->lockForUpdate()->first();
            $wasCancelled = $order->status === Order::STATUS_CANCELLED;

            // A cancelled order's stock is already back on the shelf, so
            // reopening it would sell goods the shop may no longer have.
            if ($wasCancelled && $data['status'] !== Order::STATUS_CANCELLED) {
                return 'reopen';
            }

            // A completed order is in the customer's hands: cancelling it would
            // put phones back in stock that the shop no longer has. A return
            // is handled as a return, not as a cancellation. Final like a
            // cancel, or "back to pending, then cancel" gets round it.
            if ($order->status === Order::STATUS_COMPLETED && $data['status'] !== Order::STATUS_COMPLETED) {
                return 'completed';
            }

            $order->update($data);

            if (! $wasCancelled && $data['status'] === Order::STATUS_CANCELLED) {
                $order->releaseStockAndCoupon();
            }

            return 'ok';
        });

        if ($updated === 'reopen') {
            return back()->with('error', 'Đơn đã huỷ không thể mở lại. Hãy tạo đơn mới nếu khách vẫn muốn mua.');
        }

        if ($updated === 'completed') {
            return back()->with('error', 'Đơn đã hoàn thành (khách đã nhận hàng) nên không đổi trạng thái được nữa. Đổi trả xử lý riêng.');
        }

        return back()->with('status', 'Đã cập nhật trạng thái đơn hàng.');
    }
}
