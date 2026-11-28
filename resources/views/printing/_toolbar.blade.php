{{-- Barra para cambiar el tamaño e imprimir (solo en pantalla, nunca en el PDF). --}}
@unless($pdf ?? false)
    <div class="toolbar">
        @foreach(config('printing.sizes') as $key => $label)
            <a href="{{ request()->fullUrlWithQuery(['size' => $key, 'print' => null]) }}" class="{{ $size === $key ? 'on' : '' }}">{{ $label }}</a>
        @endforeach
        <button type="button" onclick="window.print()">Imprimir</button>
    </div>
    @if(request()->boolean('print'))
        <script>window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 250); });</script>
    @endif
@endunless
