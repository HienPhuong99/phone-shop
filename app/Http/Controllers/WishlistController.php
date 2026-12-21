<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Wishlist;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WishlistController extends Controller
{
    public function index(Request $request): View
    {
        $products = Product::query()
            ->active()
            ->whereHas('wishlists', fn ($q) => $q->where('user_id', $request->user()->id))
            ->with(['series', 'category', 'variants'])
            ->withRatingStats()
            // Most recently saved first — not reshuffled when the shop edits a price.
            ->orderByDesc(Wishlist::select('created_at')
                ->whereColumn('wishlists.product_id', 'products.id')
                ->where('user_id', $request->user()->id)
                ->limit(1))
            ->paginateToLastPage(12);

        return view('wishlist.index', compact('products'));
    }

    public function store(Request $request, Product $product): RedirectResponse
    {
        // A hidden product is not on sale and the list never shows
        // it: saying "added" would be untrue and would confirm it exists.
        abort_unless($product->status === 'active', 404);

        $request->user()->wishlists()->firstOrCreate(['product_id' => $product->id]);

        return back()->with('status', 'Đã thêm vào danh sách yêu thích.');
    }

    public function destroy(Request $request, Product $product): RedirectResponse
    {
        $request->user()->wishlists()->where('product_id', $product->id)->delete();

        return back()->with('status', 'Đã bỏ khỏi danh sách yêu thích.');
    }
}
