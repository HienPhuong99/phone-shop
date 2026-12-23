<?php

namespace App\Models;

use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

#[Fillable(['category_id', 'brand_id', 'series_id', 'name', 'slug', 'description', 'specifications', 'spec_highlights', 'base_price', 'compare_at_price', 'thumbnail', 'thumbnail_thumb', 'status', 'is_featured', 'featured_tagline', 'search_text'])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    /**
     * Total stock at or below this is "sắp hết hàng" rather than "còn hàng".
     */
    private const LOW_STOCK_THRESHOLD = 5;

    /**
     * Cached model definitions from scripts/product-art.json.
     *
     * @var array<string, mixed>|null
     */
    private static ?array $artModels = null;

    /** Cheapest in-stock version's price, else base_price (all sold out). */
    public const OFFER_PRICE_SQL = 'COALESCE((SELECT MIN(price) FROM product_variants WHERE product_variants.product_id = products.id AND stock_quantity > 0), base_price)';

    /**
     * Mirrors the products table's own default(false) for is_featured
     * (migration 2026_09_16_075458). Without this, a freshly created()
     * model has no is_featured attribute at all until it's reloaded from
     * the database — the column default is applied by the database, not
     * reflected back onto the in-memory model — so $product->is_featured
     * reads as null instead of false right after create().
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_featured' => false,
    ];

    protected function casts(): array
    {
        return [
            'base_price' => 'decimal:2',
            'compare_at_price' => 'decimal:2',
            'specifications' => 'array',
            'spec_highlights' => 'array',
            'is_featured' => 'boolean',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    protected static function booted(): void
    {
        // Keep search_text (name + series + category, lowercased and
        // accent-stripped) in sync on every save so search matches
        // Vietnamese input typed without diacritics. This does NOT fire
        // during `db:seed` — DatabaseSeeder uses WithoutModelEvents, so
        // ProductSeeder sets search_text itself via buildSearchText().
        static::saving(function (self $product): void {
            $seriesName = ProductSeries::whereKey($product->series_id)->value('name');

            $categoryName = Category::whereKey($product->category_id)->value('name');

            $product->search_text = self::buildSearchText($product->name, $seriesName, $categoryName);

            // Lists, sorting and the price filter read base_price, so it follows
            // the cheapest version; a product with no versions yet keeps the
            // price typed in the form.
            if ($product->exists && ($cheapest = $product->variants()->min('price')) !== null) {
                $product->base_price = $cheapest;

                // A "was" price no longer above the price shows no discount;
                // kept, it would only make the product form refuse to save.
                if ($product->compare_at_price !== null && (float) $product->compare_at_price <= (float) $cheapest) {
                    $product->compare_at_price = null;
                }
            }
        });
    }

    public static function buildSearchText(string $name, ?string $seriesName, ?string $categoryName): string
    {
        return Str::lower(Str::ascii(
            collect([$name, $seriesName, $categoryName])->filter()->implode(' ')
        ));
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function series(): BelongsTo
    {
        return $this->belongsTo(ProductSeries::class, 'series_id');
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort_order');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class)->where('is_hidden', false);
    }

    public function wishlists(): HasMany
    {
        return $this->hasMany(Wishlist::class);
    }

    /**
     * Adds reviews_count and reviews_avg_rating (Laravel's withCount/
     * withAvg naming) via SQL aggregates — cheap on listing pages, unlike
     * eager-loading every review row just to average it in PHP.
     */
    public function scopeWithRatingStats(Builder $query): Builder
    {
        return $query->withCount('reviews')->withAvg('reviews', 'rating');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }

    /**
     * Match every space-separated word of $term against search_text (AND
     * between words), so typing more narrows the result set. $term is
     * normalized the same way search_text is, so diacritics don't matter.
     */
    public function scopeSearch(Builder $query, string $term): Builder
    {
        $text = Str::lower(Str::ascii(trim($term)));
        // "256 gb" is one storage word; "iphone15" is "iphone 15".
        $text = preg_replace('/(\d)\s+(gb|tb)\b/', '$1$2', $text);
        $text = preg_replace(['/([a-z])(\d)/', '/(\d)(?!gb\b|tb\b)([a-z])/'], '$1 $2', $text);
        $text = preg_replace('/\bpromax\b/', 'pro max', $text);

        // Colours are stored with their accents ("Đen"): matched here, the
        // way search_text is, against the handful of colours in stock.
        $colors = ProductVariant::distinct()->pluck('color');

        foreach (array_filter(explode(' ', $text)) as $word) {
            if (preg_match('/^\d+(gb|tb)$/', $word)) {
                // The capacity is a version's, not in the name.
                $query->whereHas('variants', fn (Builder $v) => $v->whereContains('storage', $word));

                continue;
            }

            if (in_array($word, ['64', '128', '256', '512'], true)) {
                // "iphone 15 128": sizes no model is named after, typed bare.
                $query->where(fn (Builder $q) => $q->whereContains('search_text', $word)
                    ->orWhereHas('variants', fn (Builder $v) => $v->where('storage', "{$word}GB")));

                continue;
            }

            $matching = $colors->filter(fn ($color) => str_contains(Str::lower(Str::ascii($color)), $word))->values();

            $query->where(fn (Builder $q) => $q->whereContains('search_text', $word)
                ->when($matching->isNotEmpty(), fn (Builder $q) => $q->orWhereHas('variants', fn (Builder $v) => $v->whereIn('color', $matching))));
        }

        return $query;
    }

    /**
     * Apply the series/category/price/storage/color/stock filters shared by
     * the product listing and search results pages. series/storage/color
     * each accept either a single value or an array of values (checkboxes
     * post arrays, a quick-filter link posts one string).
     *
     * @param  array<string, mixed>  $filters
     */
    /**
     * The filters that describe one buyable version, min/max already in order.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public static function versionFilters(array $filters): array
    {
        // "Từ 30 triệu đến 10 triệu" typed the wrong way round means the same range.
        if (! empty($filters['min_price']) && ! empty($filters['max_price'])
            && (float) $filters['min_price'] > (float) $filters['max_price']) {
            [$filters['min_price'], $filters['max_price']] = [$filters['max_price'], $filters['min_price']];
        }

        return array_filter([
            'min_price' => $filters['min_price'] ?? null,
            'max_price' => $filters['max_price'] ?? null,
            'storage' => $filters['storage'] ?? null,
            'color' => $filters['color'] ?? null,
            'in_stock' => $filters['in_stock'] ?? null,
        ]);
    }

    /**
     * The version a card shows and the product page opens on: the cheapest
     * one that can be bought, among those fitting the list's filters (all of
     * them with none) — filtering for 1TB shows the 1TB, and a sold-out
     * 128GB is not the price on offer.
     *
     * @param  array<string, mixed>  $filters
     */
    public function cheapestMatchingVariant(array $filters): ?ProductVariant
    {
        $f = self::versionFilters($filters);

        return $this->variants
            ->filter(fn (ProductVariant $v) => (! isset($f['min_price']) || (float) $v->price >= (float) $f['min_price'])
                && (! isset($f['max_price']) || (float) $v->price <= (float) $f['max_price'])
                && (! isset($f['storage']) || in_array($v->storage, Arr::wrap($f['storage']), true))
                && (! isset($f['color']) || in_array($v->color, Arr::wrap($f['color']), true))
                && (! isset($f['in_stock']) || $v->stock_quantity > 0))
            // One that can be bought first, then the cheapest, then the colour in the studio picture.
            ->sortBy([
                fn (ProductVariant $a, ProductVariant $b) => ($b->stock_quantity > 0) <=> ($a->stock_quantity > 0),
                fn (ProductVariant $a, ProductVariant $b) => (float) $a->price <=> (float) $b->price,
                fn (ProductVariant $a, ProductVariant $b) => ($b->color === $this->studioColor()) <=> ($a->color === $this->studioColor()),
            ])
            ->first();
    }

    public function scopeFilter(Builder $query, array $filters): Builder
    {
        if (! empty($filters['series'])) {
            $query->whereHas('series', fn (Builder $q) => $q->whereIn('slug', Arr::wrap($filters['series'])));
        }

        if (! empty($filters['category'])) {
            // A parent category also lists what sits in its subcategories.
            $query->whereHas('category', fn (Builder $q) => $q->where('slug', $filters['category'])
                ->orWhereHas('parent', fn (Builder $p) => $p->where('slug', $filters['category'])));
        }

        // Storage, colour, stock and price all describe one version you can
        // buy: a pink 1TB under 30 triệu, not a 1TB, a pink one and a cheap
        // 128GB that happen to share a product page.
        $versionFilters = self::versionFilters($filters);

        if ($versionFilters !== []) {
            $query->whereHas('variants', fn (Builder $v) => self::whereVersionFits($v, $versionFilters));
        }

        return $query;
    }

    /** @param  array<string, mixed>  $versionFilters  from versionFilters() */
    private static function whereVersionFits(Builder $variants, array $versionFilters): Builder
    {
        return $variants
            ->when($versionFilters['min_price'] ?? null, fn ($v, $min) => $v->where('price', '>=', (float) $min))
            ->when($versionFilters['max_price'] ?? null, fn ($v, $max) => $v->where('price', '<=', (float) $max))
            ->when($versionFilters['storage'] ?? null, fn ($v, $storage) => $v->whereIn('storage', Arr::wrap($storage)))
            ->when($versionFilters['color'] ?? null, fn ($v, $color) => $v->whereIn('color', Arr::wrap($color)))
            ->when($versionFilters['in_stock'] ?? null, fn ($v) => $v->where('stock_quantity', '>', 0));
    }

    /**
     * By the price on the card: the cheapest version in stock (else the
     * cheapest) among those fitting the list's filters.
     *
     * @param  array<string, mixed>  $filters
     */
    private function orderByCardPrice(Builder $query, array $filters, string $direction): Builder
    {
        $cheapest = fn () => self::whereVersionFits(ProductVariant::query(), self::versionFilters($filters))
            ->selectRaw('MIN(price)')
            ->whereColumn('product_variants.product_id', 'products.id');
        $inStock = $cheapest()->where('stock_quantity', '>', 0);

        return $query->orderByRaw(
            "COALESCE(({$inStock->toSql()}), ({$cheapest()->toSql()}), base_price) {$direction}",
            [...$inStock->getBindings(), ...$cheapest()->getBindings()]
        );
    }

    /** @param  array<string, mixed>  $filters  the list's own, see scopeFilter() */
    public function scopeSorted(Builder $query, ?string $sort, array $filters = []): Builder
    {
        return match ($sort) {
            'price_asc' => $this->orderByCardPrice($query, $filters, 'ASC'),
            'price_desc' => $this->orderByCardPrice($query, $filters, 'DESC'),
            // "* 1.0" forces floating-point division — on SQLite, dividing
            // two integer columns truncates to 0 for every product whose
            // discount is under 100%, which silently broke this sort.
            'discount' => $query->orderByRaw(
                'CASE WHEN compare_at_price IS NOT NULL AND compare_at_price > base_price
                    THEN (compare_at_price - base_price) * 1.0 / compare_at_price
                    ELSE 0 END DESC'
            ),
            'best_selling' => $this->orderByUnitsSold($query),
            default => $query->latest(),
        };
    }

    /**
     * Summing every order item ever sold on each page view grows with the
     * shop's whole sales history, so the ranking is worked out once and kept
     * for ten minutes. Ids are cast to int before they go into the SQL.
     */
    private function orderByUnitsSold(Builder $query): Builder
    {
        $ranked = Cache::remember('products.best_selling', now()->addMinutes(10), fn () => OrderItem::query()
            ->join('product_variants', 'product_variants.id', '=', 'order_items.variant_id')
            ->whereHas('order', fn (Builder $q) => $q->where('status', '!=', Order::STATUS_CANCELLED))
            ->groupBy('product_variants.product_id')
            ->orderByRaw('SUM(order_items.quantity) DESC')
            ->pluck('product_variants.product_id')
            ->all());

        if ($ranked === []) {
            return $query->latest();
        }

        $cases = collect($ranked)->map(fn ($id, $rank) => 'WHEN '.(int) $id.' THEN '.$rank)->implode(' ');

        return $query->orderByRaw("CASE products.id {$cases} ELSE ".count($ranked).' END')->latest();
    }

    /** The one colour each studio picture (public/images/products/studio) shows. */
    private const STUDIO_COLORS = [
        'iphone-12' => 'Xanh dương',
        'iphone-12-pro' => 'Than chì',
        'iphone-12-pro-max' => 'Pacific Blue',
        'iphone-13-mini' => 'Hồng',
        'iphone-13' => 'Xanh lục bảo',
        'iphone-13-pro' => 'Bạc',
        'iphone-13-pro-max' => 'Sierra Blue',
        'iphone-se-3-2022' => 'Đỏ',
        'iphone-14' => 'Tím',
        'iphone-14-plus' => 'Vàng',
        'iphone-14-pro' => 'Vàng',
        'iphone-14-pro-max' => 'Deep Purple',
        'iphone-15' => 'Hồng pastel',
        'iphone-15-plus' => 'Xanh lá',
        'iphone-15-pro' => 'Titan Xanh',
        'iphone-15-pro-max' => 'Titan Tự nhiên',
        'iphone-16' => 'Xanh Lưu Ly (Ultramarine)',
        'iphone-16-plus' => 'Hồng',
        'iphone-16-pro' => 'Titan Trắng',
        'iphone-16-pro-max' => 'Titan Sa Mạc (Desert)',
    ];

    /** The colour of this phone's studio picture; null when it has none. */
    private function studioColor(): ?string
    {
        return str_starts_with((string) $this->thumbnail, '/images/products/studio/')
            ? self::STUDIO_COLORS[$this->illustration] ?? null
            : null;
    }

    /**
     * The name of our own picture set (public/images/products/<name>.webp and
     * its colours, or the studio picture of the same name), or null when the
     * shop uploaded a photo or there is no picture at all.
     */
    public function getIllustrationAttribute(): ?string
    {
        return preg_match('#^/images/products/(?:studio/)?([a-z0-9-]+)\.webp$#D', (string) $this->thumbnail, $match) ? $match[1] : null;
    }

    /**
     * The picture in $color, full size and small: the studio one for the
     * colour it shows, else our render; the phone's main picture when that
     * one was never drawn. Only for a product with an `illustration`.
     *
     * @return array{url: string, thumb: string, alt: string, drawn: bool, note: string}
     */
    public function illustrationIn(?string $color): array
    {
        if ($color !== null && $color === $this->studioColor()) {
            return [
                'url' => $this->thumbnail,
                'thumb' => $this->thumbnail_thumb ?: $this->thumbnail,
                'alt' => "{$this->name} màu {$color}",
                'drawn' => true,
                'note' => 'Ảnh minh hoạ.',
            ];
        }

        $base = "/images/products/{$this->illustration}/".Str::slug((string) $color);
        $drawn = is_file(public_path("{$base}.webp"));

        return [
            'url' => $drawn ? "{$base}.webp" : $this->thumbnail,
            'thumb' => $drawn ? "{$base}-thumb.webp" : ($this->thumbnail_thumb ?: $this->thumbnail),
            'alt' => $drawn ? "{$this->name} màu {$color}" : $this->name,
            'drawn' => $drawn,
            'note' => $drawn || $this->studioColor() === null ? 'Ảnh dựng 3D minh hoạ.' : 'Ảnh minh hoạ.',
        ];
    }

    /**
     * The small picture lists show: the uploaded photo, else our render in
     * $color (by default the version the product page opens on), else a plain
     * grey phone. Relies on `variants` being eager-loaded.
     */
    public function picture(?string $color = null): string
    {
        if (! $this->illustration) {
            return $this->thumbnail_thumb ?: $this->thumbnail ?: '/images/products/placeholder.svg';
        }

        return $this->illustrationIn($color ?? $this->cheapestMatchingVariant([])?->color)['thumb'];
    }

    /**
     * The real tone of each colour of this model, keyed by colour name, from
     * the data the renders were made with. Empty for a phone not in it.
     *
     * @return array<string, string>
     */
    public function colorTones(): array
    {
        self::$artModels ??= File::json(base_path('scripts/product-art.json'))['models'] ?? [];

        return array_column(self::$artModels[$this->slug]['colors'] ?? [], 'back', 'name');
    }

    /** The render as a wide JPG for links shared on Zalo and Facebook. */
    public function getShareImageAttribute(): ?string
    {
        $image = "/images/products/og/{$this->illustration}.jpg";

        return $this->illustration && is_file(public_path($image)) ? $image : null;
    }

    /**
     * Percent off compare_at_price, or null when there's nothing to show
     * (no compare price set, or it's not actually higher than base_price).
     */
    public function getDiscountPercentAttribute(): ?int
    {
        if ($this->compare_at_price === null || (float) $this->compare_at_price <= (float) $this->base_price) {
            return null;
        }

        return (int) round((1 - ((float) $this->base_price / (float) $this->compare_at_price)) * 100);
    }

    /**
     * Relies on `variants` being eager-loaded — same convention as
     * getFinalPriceAttribute() above, no extra query.
     */
    /** The price on offer: the cheapest version still in stock (else the cheapest). */
    public function getOfferPriceAttribute(): float
    {
        return (float) ($this->cheapestMatchingVariant([])?->price ?? $this->base_price);
    }

    public function getTotalStockAttribute(): int
    {
        // On a filtered list the card speaks for the version it shows.
        return (int) ($this->listed_variant?->stock_quantity ?? $this->variants->sum('stock_quantity'));
    }

    public function getStockStatusAttribute(): string
    {
        return match (true) {
            $this->total_stock <= 0 => 'out_of_stock',
            $this->total_stock <= self::LOW_STOCK_THRESHOLD => 'low_stock',
            default => 'in_stock',
        };
    }

    public function getStockLabelAttribute(): string
    {
        return match ($this->stock_status) {
            'out_of_stock' => 'Hết hàng',
            'low_stock' => 'Sắp hết hàng',
            default => "Còn {$this->total_stock} máy",
        };
    }

    /**
     * Rounded average rating, or null when withRatingStats() wasn't applied
     * or the product has no reviews yet.
     */
    public function getAverageRatingAttribute(): ?float
    {
        return $this->reviews_avg_rating !== null ? round((float) $this->reviews_avg_rating, 1) : null;
    }

    /**
     * Splits the description into typed blocks so the page can give each
     * its own weight instead of rendering one flat run of text.
     *
     * Every seeded description follows the same shape: a lead paragraph,
     * a chapter title, then alternating sub-heading/body pairs. Anything
     * that does not follow it still renders — trailing lines fall through
     * as body paragraphs.
     *
     * @return list<array{type: 'lead'|'chapter'|'heading'|'body', text: string}>
     */
    public function getDescriptionBlocksAttribute(): array
    {
        // /u: read as bytes, \R also matches the last byte of "ễ" and cuts it in two.
        $lines = array_values(array_filter(
            array_map('trim', preg_split('/\R/u', (string) $this->description) ?: []),
            fn (string $line) => $line !== ''
        ));

        if ($lines === []) {
            return [];
        }

        $blocks = [['type' => 'lead', 'text' => array_shift($lines)]];

        if ($lines !== []) {
            $blocks[] = ['type' => 'chapter', 'text' => array_shift($lines)];
        }

        // What is left alternates heading, body, heading, body…
        foreach ($lines as $index => $line) {
            $blocks[] = ['type' => $index % 2 === 0 ? 'heading' : 'body', 'text' => $line];
        }

        return $blocks;
    }

    /**
     * Distinct storages across this product's variants, smallest first.
     *
     * @return Collection<int, string>
     */
    public function getStorageOptionsAttribute(): Collection
    {
        return $this->variants
            ->pluck('storage')
            ->unique()
            ->sortBy(fn (string $storage) => self::storageSortKey($storage))
            ->values();
    }

    /**
     * Distinct storages across every active product's variants, for the
     * listing/search filter sidebar. Cheap enough on this catalog size to
     * run uncached — revisit if the catalog grows into the thousands.
     *
     * @return Collection<int, string>
     */
    public static function availableStorages(): Collection
    {
        return ProductVariant::whereHas('product', fn (Builder $q) => $q->active())
            ->distinct()
            ->pluck('storage')
            ->sortBy(fn (string $storage) => self::storageSortKey($storage))
            ->values();
    }

    /**
     * Distinct colors across every active product's variants, for the
     * listing/search filter sidebar.
     *
     * @return Collection<int, string>
     */
    public static function availableColors(): Collection
    {
        return ProductVariant::whereHas('product', fn (Builder $q) => $q->active())
            ->distinct()
            ->orderBy('color')
            ->pluck('color');
    }

    /**
     * Sorts "128GB" < "256GB" < ... < "1TB" — a plain string sort would put
     * "1TB" before "256GB".
     */
    private static function storageSortKey(string $storage): int
    {
        return str_contains($storage, 'TB') ? ((int) $storage) * 1024 : (int) $storage;
    }
}
