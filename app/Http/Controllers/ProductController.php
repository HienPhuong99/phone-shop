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
            ->sorted($request->string('sort')->toString(), $request->all())
            ->paginateToLastPage(12);

        if (Product::versionFilters($request->all()) !== []) {
            $products->getCollection()->each(fn (Product $product) => $product->listed_variant = $product->cheapestMatchingVariant($request->all()));
        }

        $allSeries = ProductSeries::navList();
        $categories = Category::navList();
        $storageOptions = Product::availableStorages();
        $colorOptions = Product::availableColors();

        // /san-pham?series=iphone-15-series alone (from the menu, a breadcrumb)
        // is that series' own page: its name as heading, and its own address
        // for search engines. Any other filter mix stays a view of /san-pham.
        $filters = array_keys(array_diff_key($request->query(), array_flip(['page', 'sort'])));
        $landing = match (true) {
            $filters === ['series'] && is_string($request->query('series')) => ProductSeries::firstWhere('slug', $request->query('series')),
            $filters === ['category'] && is_string($request->query('category')) => Category::firstWhere('slug', $request->query('category')),
            default => null,
        };
        $landingUrl = $landing ? route('products.index', [$filters[0] => $landing->slug]) : null;

        return view('products.index', compact('products', 'allSeries', 'categories', 'storageOptions', 'colorOptions', 'landing', 'landingUrl'));
    }

    public function show(Request $request, Product $product): View
    {
        // A hidden product is a 404 for everyone except an admin, who
        // needs to preview it before switching it back on — same rule as
        // an unpublished post.
        abort_unless($product->status === 'active' || $request->user()?->is_admin, 404);

        // Only the ten reviews the page lists; the star bars come from one
        // grouped count, so a much-reviewed product costs no more to show.
        $product->load(['series', 'category', 'brand', 'variants', 'images', 'reviews' => fn ($q) => $q->with('user')->latest()->limit(10)]);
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
            ->orderByRaw('ABS('.Product::OFFER_PRICE_SQL.' - ?)', [$product->offer_price])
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
