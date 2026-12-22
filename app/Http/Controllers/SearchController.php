<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProductFilterRequest;
use App\Http\Resources\ProductSuggestionResource;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductSeries;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class SearchController extends Controller
{
    /**
     * Below this length we don't query at all — too short to be
     * meaningful, and it would match almost every row.
     */
    private const MIN_QUERY_LENGTH = 2;

    private const SUGGESTION_LIMIT = 5;

    public function index(ProductFilterRequest $request): View
    {
        $term = trim($request->string('q')->toString());

        $products = Product::query()
            ->active()
            ->with(['series', 'category', 'variants'])
            ->withRatingStats()
            ->when($term !== '', fn ($query) => $query->search($term))
            ->filter($request->all())
            ->sorted($request->string('sort')->toString(), $request->all())
            ->paginateToLastPage(12);

        if (Product::versionFilters($request->all()) !== []) {
            $products->getCollection()->each(fn (Product $product) => $product->listed_variant = $product->cheapestMatchingVariant($request->all()));
        }

        $suggestion = $products->isEmpty() && $term !== ''
            ? $this->closestProductName($term)
            : null;

        $allSeries = ProductSeries::navList();
        $categories = Category::navList();
        $storageOptions = Product::availableStorages();
        $colorOptions = Product::availableColors();

        return view('search.index', compact('products', 'term', 'suggestion', 'allSeries', 'categories', 'storageOptions', 'colorOptions'));
    }

    /**
     * Today's details of the phones a browser remembers viewing, in its
     * order: ones since hidden or deleted drop out instead of linking to a 404.
     */
    public function recentlyViewed(Request $request): JsonResponse
    {
        $raw = $request->query('slugs');
        $slugs = array_slice(array_values(array_filter(explode(',', is_string($raw) ? $raw : ''))), 0, 8);

        $products = Product::query()->active()->whereIn('slug', $slugs)
            ->with(['series', 'variants'])
            ->get()
            ->sortBy(fn (Product $product) => array_search($product->slug, $slugs, true))
            ->values();

        return response()->json(['products' => ProductSuggestionResource::collection($products)]);
    }

    /**
     * JSON suggestions for the header search dropdown.
     */
    public function suggest(Request $request): JsonResponse
    {
        // q[]=… in a hand-made URL is an array, which string() can't take.
        $q = $request->query('q');
        // Capped as on the results page: each word is one more LIKE scan.
        $term = is_string($q) ? trim(mb_substr($q, 0, 100)) : '';

        if (mb_strlen($term) < self::MIN_QUERY_LENGTH) {
            return response()->json(['products' => [], 'total' => 0]);
        }

        $query = Product::query()->active()->search($term);

        $products = (clone $query)
            ->with(['series', 'variants'])
            ->limit(self::SUGGESTION_LIMIT)
            ->get();

        return response()->json([
            'products' => ProductSuggestionResource::collection($products),
            'total' => $query->count(),
        ]);
    }

    /**
     * "Có phải bạn muốn tìm...?" — the closest active product name to a
     * mistyped search term, for the zero-result page. Only suggested when
     * genuinely close (a handful of edits), not just the least-bad option.
     *
     * @return array{name: string, slug: string}|null
     */
    private function closestProductName(string $term): ?array
    {
        $normalizedTerm = Str::lower(Str::ascii($term));

        $best = null;
        $bestDistance = null;

        foreach (Product::query()->active()->pluck('name', 'slug') as $slug => $name) {
            $distance = levenshtein($normalizedTerm, Str::lower(Str::ascii($name)));

            if ($bestDistance === null || $distance < $bestDistance) {
                $best = ['name' => $name, 'slug' => (string) $slug];
                $bestDistance = $distance;
            }
        }

        return $bestDistance !== null && $bestDistance <= 3 ? $best : null;
    }
}
