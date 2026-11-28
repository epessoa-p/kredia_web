{{--
    Botón "Imprimir" con los 3 tamaños (ticket 80 mm, media carta, carta). Abre el documento
    en otra pestaña y lanza la impresión. El tamaño por defecto va primero y marcado.

    Uso:
      <x-print-menu :url="route('print.receipt', ['loan-payment', $payment->id])" default="ticket">Recibo</x-print-menu>
      <x-print-menu :url="..." icon-only label="Imprimir recibo" />
--}}
@props([
    'url',
    'default' => 'letter',
    'variant' => 'secondary',
    'icon' => 'printer',
    'iconOnly' => false,
    'label' => 'Imprimir',
])

@php
    $sizes = config('printing.sizes');
    $sep = str_contains($url, '?') ? '&' : '?';
    $link = fn ($size) => $url . $sep . 'size=' . $size . '&print=1';
    $ordered = array_merge([$default => $sizes[$default] ?? $default], $sizes);
@endphp

<div class="btn-group" {{ $attributes->only('class') }}>
    @if($iconOnly)
        <a href="{{ $link($default) }}" target="_blank" class="btn btn-sm btn-icon-only btn-{{ $variant }}" title="{{ $label }} · {{ $sizes[$default] ?? '' }}" aria-label="{{ $label }}"><i class="bi bi-{{ $icon }}"></i></a>
    @else
        <a href="{{ $link($default) }}" target="_blank" class="btn btn-sm btn-{{ $variant }}" title="{{ $sizes[$default] ?? '' }}"><i class="bi bi-{{ $icon }}"></i> {{ trim($slot) !== '' ? $slot : $label }}</a>
    @endif
    <button type="button" class="btn btn-sm btn-{{ $variant }} dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Elegir tamaño">
        <span class="visually-hidden">Elegir tamaño</span>
    </button>
    <ul class="dropdown-menu dropdown-menu-end">
        @foreach($ordered as $key => $name)
            <li><a class="dropdown-item {{ $key === $default ? 'fw-semibold' : '' }}" href="{{ $link($key) }}" target="_blank">{{ $name }}@if($key === $default) <span class="text-muted fs-xs">(por defecto)</span>@endif</a></li>
        @endforeach
    </ul>
</div>
