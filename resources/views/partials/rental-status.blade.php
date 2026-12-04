{{-- Selo do estado do aluguel. Uso: @include('partials.rental-status', ['rental' => $rental]) --}}
@php
    $states = [
        'reserved'  => 'border border-[#53c7ff]/50 text-[#53c7ff]',
        'active'    => 'bg-[#53c7ff]/15 text-[#53c7ff]',
        'late'      => 'bg-[#ff5b5b]/15 text-[#ff9b9b]',
        'returned'  => 'bg-[#2c3440] text-[#9ab]',
        'cancelled' => 'bg-[#2c3440] text-[#678]',
        'expired'   => 'bg-[#2c3440] text-[#678]',
    ];
    $classes = $states[$rental->displayStatus()];
@endphp
<span class="inline-block text-[11px] font-semibold uppercase tracking-[0.1em] px-2.5 py-0.5 rounded-[3px] whitespace-nowrap {{ $classes }}">{{ $rental->displayStatusLabel() }}</span>
