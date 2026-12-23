@props(['product'])

@php
    // The version on offer: the filtered one, else the cheapest still in stock.
    $shown = $product->listed_variant ?? $product->cheapestMatchingVariant([]);
    $picture = $product->picture($shown?->color);
    // The "was" price and its badge belong to the cheapest version only.
    $onSale = $product->discount_percent && (! $shown || (float) $shown->price === (float) $product->base_price);
    $stockToneClasses = match ($product->stock_status) {
        'out_of_stock' => 'text-red-600',
        'low_stock' => 'text-amber-700',
        default => 'text-emerald-700',
    };
    $colorTones = $product->colorTones();
    $cardColors = $product->variants->pluck('color')->unique()->values();
@endphp

<div data-press class="rise group relative bg-white border border-line rounded-2xl shadow-sm hover:shadow-md transition overflow-hidden">
    <a href="{{ route('products.show', $product->listed_variant ? ['product' => $product->slug, 'phien-ban' => $product->listed_variant->id] : $product->slug) }}" class="block focus-visible:outline-none focus-visible:after:pointer-events-none focus-visible:after:absolute focus-visible:after:inset-0 focus-visible:after:z-20 focus-visible:after:rounded-2xl focus-visible:after:ring-2 focus-visible:after:ring-inset focus-visible:after:ring-brand focus-visible:after:content-['']">
        <div class="relative aspect-square bg-white border-b border-line/60 flex items-center justify-center overflow-hidden p-4 sm:p-5">
            @if ($onSale)
                <span class="absolute top-2.5 left-2.5 z-10 px-2 py-0.5 rounded-lg bg-[#C2410C] text-white text-[11px] font-bold">Giảm {{ $product->discount_percent }}%</span>
            @endif

            <img src="{{ $picture }}" alt="{{ $product->name }}" loading="lazy" decoding="async" class="w-full h-full object-contain group-hover:scale-105 transition duration-300" />
        </div>
        <div class="p-4 pb-12">
            <p class="text-xs font-bold tracking-wide uppercase text-ink-soft">{{ $product->series->name }}</p>
            <h3 class="mt-1 text-sm font-semibold text-ink group-hover:text-brand transition truncate">{{ $product->name }}</h3>

            @if ($cardColors->isNotEmpty())
                <div class="mt-2 flex items-center gap-1.5" role="img" aria-label="Màu sắc: {{ $cardColors->implode(', ') }}">
                    @foreach ($cardColors->take(5) as $color)
                        <span
                            title="{{ $color }}"
                            class="w-3.5 h-3.5 rounded-full border border-black/15 shrink-0"
                            style="background-color: {{ $colorTones[$color] ?? '#9ca3af' }}"
                        ></span>
                    @endforeach
                    @if ($cardColors->count() > 5)
                        <span class="text-[11px] font-medium text-ink-soft">+{{ $cardColors->count() - 5 }}</span>
                    @endif
                </div>
            @endif

            @if ($product->storage_options->count() > 1)
                <div class="mt-2 flex flex-wrap gap-1">
                    @foreach ($product->storage_options as $storage)
                        <span class="text-[11px] font-medium text-ink-soft border border-line rounded-md px-1.5 py-0.5">{{ $storage }}</span>
                    @endforeach
                </div>
            @endif

            <div class="mt-2 flex items-baseline gap-1.5 flex-wrap">
                {{-- On a filtered list, the price of the version that matched. --}}
                <p class="text-brand font-bold">{{ number_format($shown?->price ?? $product->base_price, 0, ',', '.') }}đ</p>
                @if ($onSale)
                    <p class="text-xs text-ink-soft line-through">{{ number_format($product->compare_at_price, 0, ',', '.') }}đ</p>
                @endif
            </div>

            @if ($product->reviews_count)
                <div class="mt-1.5 flex items-center gap-1">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5 text-amber-500" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M12 3.5l2.6 5.3 5.9.85-4.25 4.15 1 5.85L12 16.9l-5.25 2.75 1-5.85L3.5 9.65l5.9-.85z" />
                    </svg>
                    <span class="text-xs font-semibold text-ink">{{ $product->average_rating }}</span>
                    <span class="text-xs text-ink-soft">({{ $product->reviews_count }})</span>
                </div>
            @endif

            <p class="mt-1.5 text-xs font-semibold {{ $stockToneClasses }}">{{ $product->stock_label }}</p>
        </div>
    </a>

    <button
        type="button"
        x-data
        @click="$store.compare.toggle({
            slug: {{ Illuminate\Support\Js::from($product->slug) }},
            name: {{ Illuminate\Support\Js::from($product->name) }},
            thumbnail: {{ Illuminate\Support\Js::from($picture) }},
        })"
        :aria-pressed="$store.compare.has({{ Illuminate\Support\Js::from($product->slug) }}).toString()"
        :class="$store.compare.has({{ Illuminate\Support\Js::from($product->slug) }}) ? 'border-brand bg-brand/5 text-brand' : 'border-line bg-white text-ink-soft'"
        class="absolute bottom-4 right-4 flex items-center gap-1.5 before:absolute before:-inset-2 before:content-[''] text-[11px] font-semibold border rounded-lg px-2 py-1 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 transition"
    >
        <svg xmlns="http://www.w3.org/2000/svg" class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
            <rect x="4" y="4" width="16" height="16" rx="4" />
            <path stroke-linecap="round" stroke-linejoin="round" d="M8.5 12l2.25 2.25L15.5 9.5" :class="$store.compare.has({{ Illuminate\Support\Js::from($product->slug) }}) ? 'opacity-100' : 'opacity-0'" class="transition-opacity" />
        </svg>
        So sánh
    </button>
</div>
