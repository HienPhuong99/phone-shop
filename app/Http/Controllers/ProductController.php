<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProductFilterRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductSeries;
use App\Services\SpecificationGrouper;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function __construct(private SpecificationGrouper $specGrouper) {}

    public function index(ProductFilterRequest $request): View
    {
        $products = Product::query()
            ->active()
            ->with(['series', 'category', 'variants'])
            ->withRatingStats()
            ->filter($request->all())
            ->sorted($request->string('sort')->toString())
            ->paginate(12)
            ->withQueryString();

        $allSeries = ProductSeries::navList();
        $categories = Category::navList();
        $storageOptions = Product::availableStorages();
        $colorOptions = Product::availableColors();

        return view('products.index', compact('products', 'allSeries', 'categories', 'storageOptions', 'colorOptions'));
    }

    public function show(Request $request, Product $product): View
    {
        // A hidden product is a 404 for everyone except an admin, who
        // needs to preview it before switching it back on — same rule as
        // an unpublished post.
        abort_unless($product->status === 'active' || $request->user()?->is_admin, 404);

        // Only the ten reviews the page lists; the star bars come from one
        // grouped count, so a much-reviewed product costs no more to show.
        $product->load(['series', 'category', 'variants', 'images', 'reviews' => fn ($q) => $q->with('user')->latest()->limit(10)]);
        $product->loadCount('reviews')->loadAvg('reviews', 'rating');
        $ratingCounts = $product->reviews()->selectRaw('rating, count(*) as total')->groupBy('rating')->pluck('total', 'rating');

        $relatedProducts = Product::query()
            ->active()
            ->where('series_id', $product->series_id)
            ->where('id', '!=', $product->id)
            ->with(['series', 'variants'])
            ->withRatingStats()
            ->take(4)
            ->get();

        // "So sánh nhanh" picks whichever other active product sits closest
        // in price — usually the previous generation of the same tier.
        $comparisonProduct = Product::query()
            ->active()
            ->where('id', '!=', $product->id)
            ->with(['series', 'variants'])
            ->orderByRaw('ABS(base_price - ?)', [$product->base_price])
            ->first();

        $user = $request->user();
        $canReview = $user && ! $user->hasReviewed($product) && $user->purchasedOrderItemFor($product) !== null;
        $hasReviewed = $user && $user->hasReviewed($product);
        $isWishlisted = $user && $product->wishlists()->where('user_id', $user->id)->exists();

        $specGroups = $this->specGrouper->group($product->specifications);

        return view('products.show', compact(
            'product', 'relatedProducts', 'comparisonProduct', 'canReview', 'hasReviewed', 'isWishlisted', 'specGroups', 'ratingCounts'
        ));
    }
}
