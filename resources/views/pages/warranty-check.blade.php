<x-shop-layout :title="'Tra cứu bảo hành theo IMEI - '.config('app.name')"
    :description="'Nhập số IMEI để xem iPhone mua tại '.config('app.name').' còn bảo hành đến ngày nào, không cần hoá đơn hay tài khoản.'">
    <div class="max-w-md mx-auto px-4 sm:px-6 lg:px-8 py-12">
        <h1 class="font-bold text-3xl text-ink mb-2 text-center">Tra cứu bảo hành</h1>
        <p class="text-ink-soft mb-8 text-center">Nhập số IMEI của máy mua tại {{ config('app.name') }} để xem thời hạn bảo hành.</p>

        @isset($typed)
            <div role="status" class="mb-6">
                @if ($invalid)
                    <div class="bg-red-50 text-red-800 border border-red-200 rounded-xl px-4 py-3 text-sm">
                        Số IMEI chưa đúng. IMEI gồm 15 chữ số, bạn kiểm tra lại xem có gõ thiếu hoặc nhầm số nào không.
                    </div>
                @elseif (! $device)
                    <div class="bg-amber-50 text-amber-800 border border-amber-200 rounded-xl px-4 py-3 text-sm">
                        Chưa thấy máy này trong sổ bảo hành trên web. Nếu bạn mua máy tại cửa hàng, gọi
                        <a href="tel:{{ preg_replace('/[^0-9+]/', '', config('shop.phone')) }}" class="font-semibold underline whitespace-nowrap">{{ config('shop.phone') }}</a>
                        kèm mã đơn hàng để được kiểm tra.
                    </div>
                @else
                    @php
                        $endsOn = $device->orderItem->order->warrantyEndsOn();
                        $covered = $endsOn->isFuture();
                    @endphp
                    <div class="bg-white border border-line rounded-2xl shadow-sm p-6">
                        <p class="inline-flex rounded-full px-3 py-1 text-sm font-semibold {{ $covered ? 'bg-green-50 text-green-800' : 'bg-slate-100 text-ink-soft' }}">
                            {{ $covered ? 'Còn bảo hành' : 'Đã hết bảo hành' }}
                        </p>
                        <h2 class="mt-3 font-bold text-lg text-ink">{{ $device->orderItem->product_name_snapshot }}</h2>
                        <p class="text-sm text-ink-soft">{{ $device->orderItem->variant_label_snapshot }}</p>
                        <dl class="mt-4 grid grid-cols-[auto_1fr] gap-x-6 gap-y-1 text-sm">
                            <dt class="text-ink-soft">IMEI</dt>
                            <dd class="text-ink text-right tabular-nums">{{ $device->imei }}</dd>
                            <dt class="text-ink-soft">Ngày mua</dt>
                            <dd class="text-ink text-right tabular-nums">{{ $device->orderItem->order->created_at->format('d/m/Y') }}</dd>
                            <dt class="text-ink-soft">Bảo hành đến hết</dt>
                            <dd class="text-ink text-right font-semibold tabular-nums">{{ $endsOn->format('d/m/Y') }}</dd>
                        </dl>
                    </div>
                @endif
            </div>
        @endisset

        <form method="POST" action="{{ route('warranty.show') }}" class="bg-white border border-line rounded-2xl shadow-sm p-6 space-y-4">
            @csrf

            <div>
                <x-input-label for="imei" value="Số IMEI" />
                <x-text-input id="imei" name="imei" inputmode="numeric" autocomplete="off" maxlength="40" aria-describedby="imei-help" class="block mt-1 w-full rounded-xl border-line focus:border-brand focus:ring-brand" :value="$typed ?? old('imei')" required />
                <x-input-error :messages="$errors->get('imei')" class="mt-2" />
                <p id="imei-help" class="mt-2 text-sm text-ink-soft">Bấm gọi <span class="font-semibold text-ink whitespace-nowrap">*#06#</span> hoặc mở Cài đặt › Cài đặt chung › Giới thiệu. Máy hai SIM có hai số, bạn thử số IMEI thứ nhất trước.</p>
            </div>

            <button type="submit" class="w-full bg-brand hover:bg-brand-dark text-white font-semibold py-3 rounded-2xl shadow-sm transition">
                Kiểm tra
            </button>
        </form>

        <p class="mt-6 text-center text-sm text-ink-soft">
            Xem <a href="{{ route('pages.policies.warranty') }}" class="font-semibold text-brand hover:text-brand-dark transition">chính sách bảo hành</a>
            hoặc <a href="{{ route('orders.lookup') }}" class="font-semibold text-brand hover:text-brand-dark transition">tra cứu đơn hàng</a>.
        </p>
    </div>
</x-shop-layout>
