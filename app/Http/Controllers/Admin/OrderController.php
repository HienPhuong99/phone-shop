<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\AdminListFilterRequest;
use App\Models\Order;
use App\Models\Payment;
use App\Models\SoldDevice;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function index(AdminListFilterRequest $request): View
    {
        $orders = Order::query()
            ->with(['user', 'address'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            // A customer on the phone reads out the order code, their number or name;
            // one at the counter hands over a phone, so its IMEI finds the order too.
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = trim((string) $request->string('q'));
                $code = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $term));
                $digits = (string) User::normalizePhone($term);
                $imei = SoldDevice::normalizeImei($term);

                $query->where(fn ($q) => $q
                    ->when($code !== '', fn ($q) => $q->orWhere('order_code', 'like', "%{$code}%"))
                    ->when($imei, fn ($q) => $q->orWhereHas('items.devices', fn ($d) => $d->where('imei', $imei)))
                    ->orWhereHas('address', fn ($a) => $a->whereContains('recipient_name', $term)
                        ->when(strlen($digits) >= 4, fn ($a) => $a->orWhere(
                            DB::raw("replace(replace(replace(replace(phone, ' ', ''), '.', ''), '-', ''), '+', '')"), 'like', '%'.ltrim($digits, '0').'%')))
                    ->orWhereHas('user', fn ($u) => $u->whereContains('name', $term)->whereContains('email', $term, 'or')));
            })
            ->latest()
            ->paginateToLastPage(20);

        return view('admin.orders.index', compact('orders'));
    }

    public function show(Order $order): View
    {
        $order->load(['items.devices', 'address', 'user', 'payment']);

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

            // Cancelling an order whose VNPay money was in doubt is the shop's
            // answer: it looked, and no money came.
            if ($order->status === Order::STATUS_PENDING && $data['status'] === Order::STATUS_CANCELLED && $order->payment?->needsReview()) {
                $order->payment->update(['status' => Payment::STATUS_FAILED]);
            }

            $changed = $order->status !== $data['status'];

            // Marking a VNPay order paid by hand confirms the payment as well,
            // so revenue, review flags, and later refund prompts stay in sync.
            if ($changed && $data['status'] === Order::STATUS_PAID && $order->payment_method === 'vnpay' && $order->payment?->status === Payment::STATUS_PENDING) {
                $order->payment->update(['status' => Payment::STATUS_SUCCESS]);
            }

            $order->update($data);

            if ($changed) {
                $order->sendStatusUpdate();
            }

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

    /**
     * Replaces the IMEIs recorded for each line. Open for finished orders too:
     * a 1-for-1 exchange swaps the phone but keeps the first purchase date.
     */
    public function updateDevices(Request $request, Order $order): RedirectResponse
    {
        $typed = $request->validate([
            'imeis' => ['required', 'array'],
            'imeis.*' => ['nullable', 'string', 'max:5000'],
        ])['imeis'];

        try {
            DB::transaction(function () use ($order, $typed) {
                // Same lock as a cancellation, which drops the IMEIs.
                $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

                if ($order->status === Order::STATUS_CANCELLED) {
                    throw ValidationException::withMessages(['imeis' => 'Đơn đã huỷ nên không ghi IMEI được.']);
                }

                $items = $order->items->whereIn('id', array_keys($typed));
                $wanted = $items->mapWithKeys(fn ($item) => [$item->id => $this->parseImeis((string) $typed[$item->id], $item->quantity)]);
                $all = $wanted->flatten();

                if ($repeated = $all->duplicates()->first()) {
                    throw ValidationException::withMessages(['imeis' => "IMEI {$repeated} bị nhập hai lần."]);
                }

                $elsewhere = SoldDevice::with('orderItem.order')->whereIn('imei', $all)
                    ->whereNotIn('order_item_id', $items->modelKeys())->first();

                if ($elsewhere) {
                    throw ValidationException::withMessages(['imeis' => "IMEI {$elsewhere->imei} đã ghi cho đơn #{$elsewhere->orderItem->order->order_code}. Máy đổi trả thì xoá IMEI ở đơn cũ trước."]);
                }

                // All removals first, so an IMEI can move from one line to another.
                foreach ($items as $item) {
                    $item->devices()->whereNotIn('imei', $wanted[$item->id])->delete();
                }

                foreach ($items as $item) {
                    foreach ($wanted[$item->id] as $imei) {
                        $item->devices()->firstOrCreate(['imei' => $imei]);
                    }
                }
            });
        } catch (UniqueConstraintViolationException) {
            // Two people saving the same phone at the same moment.
            throw ValidationException::withMessages(['imeis' => 'Một IMEI vừa được ghi cho đơn khác. Tải lại trang rồi thử lại.']);
        }

        return back()->with('status', 'Đã lưu IMEI.');
    }

    /**
     * One IMEI per line, as a barcode scanner types them.
     *
     * @return list<string>
     */
    private function parseImeis(string $typed, int $quantity): array
    {
        $lines = array_values(array_filter(array_map(trim(...), preg_split('/[\r\n,;]+/', $typed) ?: []), fn ($line) => $line !== ''));

        if (count($lines) > $quantity) {
            throw ValidationException::withMessages(['imeis' => "Dòng này bán {$quantity} máy nhưng có ".count($lines).' IMEI.']);
        }

        return array_map(fn ($line) => SoldDevice::normalizeImei($line)
            ?? throw ValidationException::withMessages(['imeis' => "“{$line}” không phải IMEI đúng. IMEI có 15 số, kiểm tra xem có gõ nhầm số nào không."]), $lines);
    }
}
