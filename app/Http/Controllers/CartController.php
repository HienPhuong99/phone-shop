<?php

namespace App\Http\Controllers;

use App\Http\Requests\AddToCartRequest;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\ProductVariant;
use App\Services\CartService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CartController extends Controller
{
    public function __construct(private readonly CartService $cartService) {}

    public function index(Request $request): View
    {
        if ($cancelled = $this->cartService->cancelledUnpaidOrder($request)) {
            $restored = $this->cartService->restoreFromOrder($request, $cancelled);
            $request->session()->put('vnpay_cart_restored.'.$cancelled->order_code, true);
            $request->session()->forget(CartService::UNPAID_ORDER_SESSION_KEY);

            if ($restored > 0) {
                $request->session()->now('status', "Đơn #{$cancelled->order_code} đã huỷ vì chưa thanh toán, sản phẩm đã quay lại giỏ.");
            } else {
                $request->session()->now('error', "Đơn #{$cancelled->order_code} đã huỷ vì chưa thanh toán, nhưng sản phẩm vừa hết hàng.");
            }
        }

        $cart = $this->cartService->currentCart($request);
        $cart->load(['items.variant.product']);

        $subtotal = (float) $cart->items->sum(fn ($item) => $item->quantity * $item->variant->price);
        $coupon = $this->cartService->appliedCoupon($request, $subtotal);
        $discount = $coupon?->discountFor($subtotal) ?? 0.0;

        // A code that stopped applying (items taken out, expired) is
        // explained, not silently dropped from the totals.
        if (! $coupon && $problem = $this->cartService->couponProblem($request, $subtotal)) {
            $request->session()->now('error', $problem);
        }

        $unpaidOrder = $this->cartService->unpaidOrder($request);

        return view('cart.index', compact('cart', 'coupon', 'discount', 'unpaidOrder'));
    }

    /**
     * "Huỷ đơn và đưa lại vào giỏ" for someone who left VNPay without paying.
     * Asked for by a button, never done on its own: VNPay's page may still be
     * open, and being paid on, in another tab.
     */
    public function reclaimUnpaid(Request $request): RedirectResponse
    {
        $order = $this->cartService->unpaidOrder($request);

        if (! $order?->cancelUnpaid()) {
            return redirect()->route('cart.index')->with('error', 'Đơn này đã được thanh toán, đang kiểm tra hoặc đã huỷ nên không đưa lại vào giỏ được.');
        }

        $request->session()->forget(CartService::UNPAID_ORDER_SESSION_KEY);
        $request->session()->put('vnpay_cart_restored.'.$order->order_code, true);

        return $this->cartService->restoreFromOrder($request, $order) > 0
            ? redirect()->route('cart.index')->with('status', "Đã huỷ đơn #{$order->order_code} và đưa sản phẩm lại vào giỏ.")
            : redirect()->route('cart.index')->with('error', "Đã huỷ đơn #{$order->order_code}, nhưng sản phẩm vừa hết hàng.");
    }

    public function store(AddToCartRequest $request): RedirectResponse
    {
        $variant = ProductVariant::findOrFail($request->integer('variant_id'));

        if ($variant->product->status !== 'active') {
            return back()->with('error', 'Sản phẩm này hiện không còn bán.');
        }

        $cart = $this->cartService->currentCart($request);

        if (! $cart->exists) {
            // Unique per user/session: a request adding at the same moment
            // that created it first is reused, not given a second cart.
            $cart = Cart::createOrFirst($cart->getAttributes());
        }

        // Locking the variant row queues concurrent adds of the same phone,
        // so each one sees the quantity the previous one wrote. The cart comes
        // first, as in checkout: the other way round, ordering in one tab while
        // adding in another deadlocks and one of them gets an error page.
        $error = DB::transaction(function () use ($cart, $variant, $request) {
            Cart::whereKey($cart->id)->lockForUpdate()->first();
            $stock = ProductVariant::whereKey($variant->id)->lockForUpdate()->value('stock_quantity');
            $item = $cart->items()->where('variant_id', $variant->id)->first();
            $newQuantity = ($item?->quantity ?? 0) + $request->integer('quantity');

            if ($newQuantity > $stock) {
                return match (true) {
                    $stock < 1 => 'Phiên bản này đã hết hàng.',
                    $item !== null => "Chỉ còn {$stock} sản phẩm trong kho, giỏ hàng của bạn đã có {$item->quantity}.",
                    default => "Chỉ còn {$stock} sản phẩm trong kho.",
                };
            }

            $item
                ? $item->update(['quantity' => $newQuantity])
                : $cart->items()->create(['variant_id' => $variant->id, 'quantity' => $newQuantity]);

            return null;
        });

        return $error
            ? back()->with('error', $error)
            : back()->with('status', 'Đã thêm vào giỏ hàng.');
    }

    public function update(Request $request, CartItem $cartItem): RedirectResponse
    {
        $this->authorizeCartItem($request, $cartItem);

        $quantity = $request->integer('quantity');

        if ($quantity < 1) {
            return back()->with('error', 'Số lượng không hợp lệ.');
        }

        if ($quantity > $cartItem->variant->stock_quantity) {
            return back()->with('error', $cartItem->variant->stock_quantity < 1
                ? 'Phiên bản này đã hết hàng, vui lòng xoá khỏi giỏ.'
                : "Chỉ còn {$cartItem->variant->stock_quantity} sản phẩm trong kho.");
        }

        $cartItem->update(['quantity' => $quantity]);

        return back()->with('status', 'Đã cập nhật giỏ hàng.');
    }

    public function destroy(Request $request, CartItem $cartItem): RedirectResponse
    {
        $this->authorizeCartItem($request, $cartItem);

        $cartItem->delete();

        return back()->with('status', 'Đã xoá sản phẩm khỏi giỏ hàng.');
    }

    public function applyCoupon(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:50']]);

        $cart = $this->cartService->currentCart($request);
        $cart->load('items.variant');
        $subtotal = (float) $cart->items->sum(fn ($item) => $item->quantity * $item->variant->price);

        $this->cartService->applyCoupon($request, $data['code']);

        if ($problem = $this->cartService->couponProblem($request, $subtotal)) {
            $this->cartService->removeCoupon($request);

            return back()->with('error', $problem);
        }

        return back()->with('status', 'Đã áp dụng mã giảm giá.');
    }

    public function removeCoupon(Request $request): RedirectResponse
    {
        $this->cartService->removeCoupon($request);

        return back()->with('status', 'Đã bỏ mã giảm giá.');
    }

    private function authorizeCartItem(Request $request, CartItem $cartItem): void
    {
        $cart = $this->cartService->currentCart($request);

        abort_unless($cartItem->cart_id === $cart->id, 403);
    }
}
