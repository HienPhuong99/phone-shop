@props(['products'])

<div
    x-data="{
        active: 0,
        goal: 0,
        going: false,
        count: {{ $products->count() }},
        init() {
            // Turning the phone changes the width of a slide: stay on the same one.
            new ResizeObserver(() => this.$refs.rail.scrollTo({ left: this.goal * this.$refs.rail.clientWidth, behavior: 'instant' })).observe(this.$refs.rail);
        },
        show(index) {
            if (! this.going) this.goal = index;
            if (index !== this.active) window.settle(this.$refs.dots?.children ?? [], () => { this.active = index; });
        },
        // goal, not active: quick taps count on from where the last one is still heading.
        go(index) {
            this.goal = (index + this.count) % this.count;
            this.going = true;
            this.$refs.rail.scrollTo({ left: this.goal * this.$refs.rail.clientWidth });
        },
    }"
    class="h-[27rem] sm:h-auto sm:aspect-square bg-white border border-line rounded-2xl shadow-sm relative overflow-hidden">
    @if ($products->count() > 1)
        <span class="absolute top-5 right-6 z-10 text-xs font-semibold text-ink-soft" x-text="(active + 1) + ' / ' + count"></span>
    @endif

    <div
        x-ref="rail"
        @scroll.passive="show(Math.round($el.scrollLeft / $el.clientWidth))"
        @scroll.debounce.120ms="goal = active; going = false"
        class="hero-rail absolute inset-0 flex overflow-x-auto snap-x snap-mandatory rounded-2xl"
    >
    @foreach ($products as $index => $product)
        <a
            href="{{ route('products.show', $product->slug) }}"
            :inert="active !== {{ $index }}"
            data-no-press
            class="hero-slide relative w-full h-full shrink-0 snap-center snap-always flex flex-col items-center justify-center text-center p-8 pb-12 rounded-2xl focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-brand group"
        >
            <div class="h-44 sm:h-64 xl:h-80 w-full flex items-center justify-center">
                <img src="{{ $product->picture() }}" alt="{{ $product->name }}" class="h-full max-w-full object-contain group-hover:scale-105 transition" />
            </div>

            <div class="w-full flex flex-col items-center">
            <p class="mt-5 text-xs font-bold tracking-wide uppercase text-ink-soft">{{ $product->series->name }}</p>
            <p class="mt-1 text-lg font-bold text-ink group-hover:text-brand transition">{{ $product->name }}</p>

            @if ($product->featured_tagline)
                <p class="mt-2 text-sm text-ink-soft italic line-clamp-2 max-w-sm">&ldquo;{{ $product->featured_tagline }}&rdquo;</p>
            @endif

            <p class="mt-3 text-2xl font-extrabold text-brand">{{ number_format($product->offer_price, 0, ',', '.') }}đ</p>
            </div>
        </a>
    @endforeach
    </div>

    @if ($products->count() > 1)
        <button
            type="button"
            @click.prevent="go(goal - 1)"
            class="absolute left-4 top-1/2 -translate-y-1/2 w-9 h-9 rounded-full bg-white border border-line shadow-sm flex items-center justify-center text-ink hover:border-brand hover:text-brand focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 transition"
            aria-label="Sản phẩm trước"
        >
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 6l-6 6 6 6" /></svg>
        </button>
        <button
            type="button"
            @click.prevent="go(goal + 1)"
            class="absolute right-4 top-1/2 -translate-y-1/2 w-9 h-9 rounded-full bg-white border border-line shadow-sm flex items-center justify-center text-ink hover:border-brand hover:text-brand focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 transition"
            aria-label="Sản phẩm tiếp theo"
        >
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 6l6 6-6 6" /></svg>
        </button>

        <div x-ref="dots" class="absolute bottom-[11px] inset-x-0 flex items-center justify-center">
            @foreach ($products as $index => $product)
                <button
                    type="button"
                    @click.prevent="go({{ $index }})"
                    :class="active === {{ $index }} ? 'w-5 bg-brand' : 'w-1.5 bg-line'"
                    class="box-content h-1.5 p-[9px] bg-clip-content rounded-full focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand"
                    aria-label="Xem sản phẩm {{ $index + 1 }}"
                ></button>
            @endforeach
        </div>
    @endif
</div>
