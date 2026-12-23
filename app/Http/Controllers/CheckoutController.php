<?php

namespace App\Http\Controllers;

use App\Models\Address;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\CartService;
use App\Services\ShippingService;
use App\Services\VnpayService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CheckoutController extends Controller
{
    public function __construct(
        private readonly CartService $cartService,
        private readonly VnpayService $vnpay,
    ) {}

    public function index(Request $request): View|RedirectResponse
    {
        $cart = $this->cartService->currentCart($request);
        $cart->load(['items.variant.product']);

        if ($cart->items->isEmpty()) {
            // The cart page is about to refill itself from that order and say so.
            if ($this->cartService->cancelledUnpaidOrder($request)) {
                return redirect()->route('cart.index');
            }

            return redirect()->route('cart.index')->with('error', 'Hãy thêm sản phẩm vào giỏ trước khi thanh toán.');
        }

        // The cart page already flags these lines; sending the customer on to
        // fill in the whole form only for the order to be refused wastes it.
        if ($cart->items->contains(fn ($item) => $item->variant->product->status !== 'active' || $item->quantity > $item->variant->stock_quantity)) {
            return redirect()->route('cart.index')->with('error', 'Giỏ hàng có sản phẩm đã ngừng bán hoặc không đủ hàng. Hãy sửa các dòng báo đỏ rồi thanh toán.');
        }

        $user = $request->user();
        $addresses = $user ? $user->addresses()->orderByDesc('is_default')->get() : collect();

        $subtotal = (float) $cart->items->sum(fn ($item) => $item->quantity * $item->variant->price);
        $coupon = $this->cartService->appliedCoupon($request, $subtotal);
        $discount = $coupon?->discountFor($subtotal) ?? 0.0;

        // Ran out, expired or the cart fell below its minimum since it was
        // applied: say so, rather than quietly showing the full price.
        if (! $coupon && $problem = $this->cartService->couponProblem($request, $subtotal)) {
            $this->cartService->removeCoupon($request);
            $request->session()->now('error', "{$problem} Mã đã được bỏ khỏi đơn này.");
        }

        $provinces = ShippingService::PROVINCES;
        $vnpayEnabled = $this->vnpay->isEnabled();
        $cartFingerprint = $this->fingerprint($cart->items, fn ($item) => $item->variant->price, $discount);

        return view('checkout.index', compact('cart', 'addresses', 'subtotal', 'discount', 'coupon', 'provinces', 'vnpayEnabled', 'cartFingerprint'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'address_id' => ['nullable', 'integer', 'exists:addresses,id'],
            'recipient_name' => ['required_without:address_id', 'nullable', 'string', 'max:255'],
            'phone' => ['required_without:address_id', ...User::PHONE_RULE],
            'address_line' => ['required_without:address_id', 'nullable', 'string', 'max:255'],
            'province' => ['required_without:address_id', 'nullable', Rule::in(ShippingService::PROVINCES)],
            'payment_method' => ['required', Rule::in($this->vnpay->isEnabled() ? ['cod', 'vnpay'] : ['cod'])],
            'cart_fingerprint' => ['nullable', 'string', 'max:64'],
        ], [
            // The default reads "... khi một trong address id không có giá trị".
            'recipient_name.required_without' => 'Vui lòng nhập họ tên người nhận.',
            'phone.required_without' => 'Vui lòng nhập số điện thoại.',
            'address_line.required_without' => 'Vui lòng nhập địa chỉ giao hàng.',
            'province.required_without' => 'Vui lòng chọn tỉnh/thành.',
            'phone.regex' => 'Số điện thoại không hợp lệ, ví dụ 0912 345 678.',
        ]);

        $user = $request->user();

        $cart = $this->cartService->currentCart($request);
        $cart->load('items.variant');

        if ($cart->items->isEmpty()) {
            // Back from VNPay's page to pay on delivery instead: sending them to
            // VNPay again (alreadyOrdered) would ignore what they just chose.
            if ($data['payment_method'] !== 'vnpay' && $unpaid = $this->cartService->unpaidOrder($request)) {
                return redirect()->route('cart.index')->with('error', "Đơn #{$unpaid->order_code} đang chờ thanh toán VNPay. Muốn đổi cách trả tiền, hãy huỷ đơn đó và đặt lại.");
            }

            if ($earlier = $this->alreadyOrdered($request)) {
                return $earlier;
            }

            if ($this->cartService->cancelledUnpaidOrder($request)) {
                return redirect()->route('cart.index');
            }

            return redirect()->route('cart.index')->with('error', 'Hãy thêm sản phẩm vào giỏ trước khi thanh toán.');
        }

        if (! empty($data['address_id'])) {
            // A saved address only exists for — and can only be reused by
            // — a logged-in owner; a guest never has address_id in $data.
            abort_if(! $user, 403);
            $address = $user->addresses()->findOrFail($data['address_id']);
        } else {
            // Saved inside the order transaction below, so an order that fails
            // (out of stock, coupon used up) leaves no stray address behind.
            $fields = [
                'recipient_name' => $data['recipient_name'],
                // Stored in one spelling so the guest's order lookup finds it
                // however they type the number then.
                'phone' => User::normalizePhone($data['phone']),
                'address_line' => $data['address_line'],
                'province' => $data['province'],
            ];

            // The same address typed again is the saved one, not a second copy
            // in the "saved addresses" list. Compared here, not in SQL: MySQL takes
            // "Tran Thi Hoa" for "Trần Thị Hòa" and would ship to the old spelling.
            $address = $user?->addresses()->where('phone', $fields['phone'])->get()
                ->first(fn (Address $saved) => $saved->only(array_keys($fields)) === $fields)
                ?? new Address($fields + [
                    'user_id' => $user?->id,
                    'is_default' => $user ? $user->addresses()->doesntExist() : false,
                ]);
        }

        try {
            $order = DB::transaction(function () use ($cart, $user, $address, $data, $request) {
                // Lock the cart first: a double click or a retried request for
                // the same cart waits here, then re-reads the items the first
                // request already turned into an order and finds none.
                Cart::whereKey($cart->id)->lockForUpdate()->first();
                $items = $cart->items()->with('variant.product')->get();

                if ($items->isEmpty()) {
                    return null;
                }

                $address->save();

                $variantIds = $items->pluck('variant_id');
                // Two rows for one variant must not each pass the stock check.
                $wanted = $items->groupBy('variant_id')->map->sum('quantity');

                $variants = ProductVariant::whereIn('id', $variantIds)
                    ->with('product')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                foreach ($items as $item) {
                    $variant = $variants->get($item->variant_id);

                    // Hidden after it went into the cart — no longer for sale.
                    if ($variant && $variant->product->status !== 'active') {
                        throw ValidationException::withMessages([
                            'quantity' => "Sản phẩm \"{$variant->product->name}\" hiện không còn bán, vui lòng xoá khỏi giỏ hàng.",
                        ]);
                    }

                    if (! $variant || $variant->stock_quantity < $wanted[$item->variant_id]) {
                        throw ValidationException::withMessages([
                            'quantity' => "Sản phẩm \"{$item->variant->product->name} ({$item->variant->label})\" không đủ hàng.",
                        ]);
                    }
                }

                // Recomputed here (not from the page-load subtotal) against
                // the just-locked variant prices — the same "never trust a
                // value older than this transaction" reasoning the existing
                // stock check already followed.
                $subtotal = (float) $items->sum(fn ($item) => $item->quantity * $variants->get($item->variant_id)->price);
                $shippingFee = ShippingService::FEE;
                $coupon = null;

                if ($code = $this->cartService->couponCode($request)) {
                    // Locked, so two checkouts racing for the last use of a
                    // limited coupon cannot both get it. One that stopped
                    // working after the page showed its discount stops the
                    // order: the customer must see the new total first.
                    $coupon = Coupon::where('code', $code)->lockForUpdate()->first();

                    if (! $coupon?->isValidFor($subtotal)) {
                        $this->cartService->removeCoupon($request);

                        throw ValidationException::withMessages([
                            'coupon' => ($coupon?->problemFor($subtotal) ?? "Mã giảm giá {$code} không còn tồn tại.").' Mã đã được bỏ, vui lòng xem lại tổng tiền rồi đặt hàng.',
                        ]);
                    }
                }

                $discount = $coupon?->discountFor($subtotal) ?? 0.0;

                // A price or the coupon's worth changed since the page showed the
                // total: the customer must see the new one first, as with a
                // coupon that stopped working. Pages rendered before this field
                // existed send none.
                if (filled($data['cart_fingerprint'] ?? null)
                    && ! hash_equals($data['cart_fingerprint'], $this->fingerprint($items, fn ($item) => $variants->get($item->variant_id)->price, $discount))) {
                    throw ValidationException::withMessages([
                        'cart' => 'Giá, mã giảm giá hoặc giỏ hàng vừa thay đổi. Vui lòng xem lại tổng tiền rồi đặt hàng.',
                    ]);
                }

                // A coupon can cover the whole order now that shipping is free,
                // and VNPay cannot take a payment of 0đ.
                if ($data['payment_method'] === 'vnpay' && $subtotal + $shippingFee - $discount <= 0) {
                    throw ValidationException::withMessages([
                        'payment_method' => 'Đơn hàng 0đ không cần thanh toán online, vui lòng chọn thanh toán khi nhận hàng.',
                    ]);
                }

                $order = Order::create([
                    'user_id' => $user?->id,
                    'order_code' => $this->generateOrderCode(),
                    'address_id' => $address->id,
                    'total_amount' => $subtotal + $shippingFee - $discount,
                    'shipping_fee' => $shippingFee,
                    'coupon_code' => $coupon?->code,
                    'discount_amount' => $discount,
                    'status' => Order::STATUS_PENDING,
                    'payment_method' => $data['payment_method'],
                ]);

                foreach ($items as $item) {
                    $variant = $variants->get($item->variant_id);

                    OrderItem::create([
                        'order_id' => $order->id,
                        'variant_id' => $variant->id,
                        'product_name_snapshot' => $variant->product->name,
                        'variant_label_snapshot' => $variant->label,
                        'price_snapshot' => $variant->price,
                        'quantity' => $item->quantity,
                    ]);

                    $variant->decrement('stock_quantity', $item->quantity);
                }

                $coupon?->increment('used_count');

                $cart->items()->delete();

                return $order;
            });
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        }

        if (! $order) {
            return $this->alreadyOrdered($request)
                ?? redirect()->route('cart.index')->with('status', 'Đơn hàng của bạn đã được đặt. Hãy dùng link trong trang xác nhận hoặc tra cứu đơn để xem lại.');
        }

        $this->cartService->removeCoupon($request);

        // This order replaces the one whose payment failed: opening the cart
        // later must not offer those phones a second time.
        if ($failed = $this->cartService->cancelledUnpaidOrder($request)) {
            $request->session()->put('vnpay_cart_restored.'.$failed->order_code, true);
        }

        if ($data['payment_method'] === 'vnpay') {
            Payment::create([
                'order_id' => $order->id,
                'gateway' => 'vnpay',
                'amount' => $order->total_amount,
                'status' => Payment::STATUS_PENDING,
            ]);
            $request->session()->put(CartService::UNPAID_ORDER_SESSION_KEY, $order->id);

            return redirect()->away($this->vnpay->buildPaymentUrl($order, $request->ip()));
        }

        $order->sendConfirmation();

        if ($user) {
            return redirect()->route('orders.show', $order)->with('order_placed', true);
        }

        // A guest has no account to view "my orders" on, so the signed
        // link is their way back to this confirmation — the signature is
        // what proves it's genuinely their order without a login.
        $signedUrl = $order->guestUrl();

        return redirect($signedUrl)->with('order_placed', true);
    }

    /**
     * A second submit of a cart an earlier submit just turned into an order
     * (double click, browser retry): the browser shows this last response, so
     * send the customer on to that order, or to paying it if it is a VNPay
     * order still unpaid. A guest's earlier order cannot be told apart.
     */
    private function alreadyOrdered(Request $request): ?RedirectResponse
    {
        $earlier = $request->user()?->orders()
            ->where('status', '!=', Order::STATUS_CANCELLED)
            ->where('created_at', '>=', now()->subMinutes(2))
            ->latest('id')
            ->first();

        if (! $earlier) {
            return null;
        }

        if ($earlier->isAwaitingPayment()) {
            return redirect()->away($this->vnpay->buildPaymentUrl($earlier, $request->ip()));
        }

        return redirect()->route('orders.show', $earlier)->with('order_placed', true);
    }

    /**
     * What the customer was shown: each line's variant, quantity and price,
     * and the discount.
     *
     * @param  Collection<int, CartItem>  $items
     */
    private function fingerprint(Collection $items, callable $priceOf, float $discount): string
    {
        return hash('sha256', $items
            ->map(fn ($item) => $item->variant_id.':'.$item->quantity.':'.number_format((float) $priceOf($item), 2, '.', ''))
            ->sort()
            ->push('-'.number_format($discount, 2, '.', ''))
            ->implode('|'));
    }

    private function generateOrderCode(): string
    {
        do {
            $code = 'DH'.now()->format('ymd').Str::upper(Str::random(5));
        } while (Order::where('order_code', $code)->exists());

        return $code;
    }
}
