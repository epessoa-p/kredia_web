{{--
    Después de registrar un cobro / venta / compra: ofrece imprimir su documento y lo abre solo.
    Variables: $url (ruta del documento sin tamaño), $default (tamaño), $label.
    Si el navegador bloquea la ventana emergente, queda el botón.
--}}
@if(!empty($url))
    <x-callout tone="success" icon="printer" class="mb-3">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <span>{{ $label ?? 'Listo para imprimir.' }}</span>
            <x-print-menu :url="$url" :default="$default" variant="success" icon="printer-fill">Imprimir</x-print-menu>
        </div>
    </x-callout>
    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                // Si el formulario dejó abierta la ventana 'kredia_print_window', se usa esa (evita el bloqueo de ventanas emergentes).
                window.open(@json($url . (str_contains($url, '?') ? '&' : '?') . 'size=' . $default . '&print=1'), 'kredia_print_window');
            });
        </script>
    @endpush
@endif
