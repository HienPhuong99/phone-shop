@props(['order'])

@php
    $color = match ($order->status) {
        App\Models\Order::STATUS_PENDING => 'bg-amber-100 text-amber-800',
        App\Models\Order::STATUS_PAID => 'bg-brand/10 text-brand',
        App\Models\Order::STATUS_SHIPPING => 'bg-sky-100 text-sky-800',
        App\Models\Order::STATUS_COMPLETED => 'bg-emerald-100 text-emerald-800',
        default => 'bg-gray-100 text-gray-600',
    };
@endphp

<span {{ $attributes->merge(['class' => "inline-block whitespace-nowrap px-2 py-0.5 rounded-full text-xs font-semibold {$color}"]) }}>{{ $order->status_label }}</span>
