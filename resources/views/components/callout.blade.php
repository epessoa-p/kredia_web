{{--
    Aviso de color estándar (reemplaza las cajas de aviso con colores escritos a mano).

    Uso:
      <x-callout tone="warning" icon="exclamation-triangle" title="Caja cerrada">Debes aperturar una caja…</x-callout>
      <x-callout tone="info">Texto informativo.</x-callout>

    tone: info · success · warning · danger · module (color del módulo) · muted
--}}
@props([
    'tone' => 'info',
    'icon' => null,
    'title' => null,
])

@php
    $icon ??= [
        'info' => 'info-circle',
        'success' => 'check-circle',
        'warning' => 'exclamation-triangle',
        'danger' => 'x-octagon',
        'module' => 'lightbulb',
        'muted' => 'info-circle',
    ][$tone] ?? 'info-circle';
@endphp

<div {{ $attributes->merge(['class' => 'k-callout tone-' . $tone]) }} role="{{ in_array($tone, ['warning', 'danger'], true) ? 'alert' : 'status' }}">
    <i class="bi bi-{{ $icon }}" aria-hidden="true"></i>
    <div class="k-callout-body">
        @if($title)<div class="k-callout-title">{{ $title }}</div>@endif
        {{ $slot }}
    </div>
</div>
