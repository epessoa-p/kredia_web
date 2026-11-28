@extends('layouts.app')

@section('title', 'Plantillas de impresión')

@section('page')
@php
    $canEdit = auth()->user()->hasPermissionInCompany('document-templates.edit', $company);
    $tabs = collect($configs)->map(fn ($c, $doc) => ['label' => $c['label'], 'icon' => $doc === 'receipt' ? 'receipt' : 'file-earmark-text'])->all();
    $sizes = config('printing.sizes');
@endphp

<x-page-header title="Plantillas de impresión" icon="file-earmark-ruled"
               subtitle="Un solo diseño por documento; aquí configuras sus textos y opciones" />

@if(session('success'))<x-callout tone="success" class="mb-3">{{ session('success') }}</x-callout>@endif
@if($errors->any())<x-callout tone="danger" class="mb-3">{{ $errors->first() }}</x-callout>@endif

<x-callout tone="info" class="mb-3">
    El logo, nombre, NIT, dirección y teléfono salen de <a href="{{ route('my-company.edit') }}">Mi empresa</a> y de la sucursal.
    Cada documento se imprime en <strong>ticket 80 mm, media carta o carta</strong> con el mismo diseño.
</x-callout>

<x-tabs id="pt" :tabs="$tabs" :active="$active" />

<div class="tab-content">
@foreach($configs as $doc => $cfg)
    @php $s = $cfg['settings']; $isReceipt = $doc === 'receipt'; @endphp
    <div class="tab-pane fade {{ $doc === $active ? 'show active' : '' }}" id="pt-{{ $doc }}" role="tabpanel">
        <form method="POST" action="{{ route('print-settings.update', $doc) }}" id="form-{{ $doc }}">
            @csrf @method('PUT')
            <div class="row g-3">
                <div class="col-lg-{{ $isReceipt ? '6' : '8' }}">
                    <div class="card">
                        <div class="card-body">
                            @if($isReceipt)
                                <p class="fs-sm text-muted">Un solo recibo para pagos de préstamos (interés, amortización, liquidación, multa y cuotas), ventas, cuotas de venta, liquidación y devolución de ventas, y el comprobante de compra.</p>
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label">Tamaño por defecto</label>
                                        <select name="default_size" class="form-select">
                                            @foreach($sizes as $k => $l)<option value="{{ $k }}" @selected($s['default_size'] === $k)>{{ $l }}</option>@endforeach
                                        </select>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label">Nota debajo del encabezado <span class="text-muted fs-xs">(opcional)</span></label>
                                        <input type="text" name="header_note" class="form-control no-upper" maxlength="200" value="{{ $s['header_note'] }}" placeholder="Ej.: Horario de atención 8:00 a 18:00">
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label">Mensaje del pie</label>
                                        <input type="text" name="footer" class="form-control no-upper" maxlength="300" value="{{ $s['footer'] }}">
                                    </div>
                                    <div class="col-12">
                                        @foreach(['show_logo' => 'Mostrar logo', 'show_balance' => 'Mostrar saldo pendiente', 'show_signature' => 'Línea de firma del cliente'] as $k => $l)
                                            <div class="form-check form-switch">
                                                <input class="form-check-input" type="checkbox" name="{{ $k }}" value="1" id="{{ $doc }}-{{ $k }}" @checked($s[$k])>
                                                <label class="form-check-label" for="{{ $doc }}-{{ $k }}">{{ $l }}</label>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @else
                                <label class="form-label fw-semibold">Texto del contrato (cláusulas)</label>
                                @include('printing._editor', [
                                    'id' => 'body-' . $doc, 'name' => 'body', 'value' => $cfg['body'],
                                    'groups' => $cfg['groups'], 'blocks' => $cfg['blocks'], 'conditions' => $cfg['conditions'],
                                ])
                            @endif
                        </div>
                    </div>
                </div>

                @unless($isReceipt)
                    <div class="col-lg-4">
                        <div class="card">
                            <div class="card-body row g-2">
                                <div class="col-12">
                                    <label class="form-label">Título</label>
                                    <input type="text" name="title" class="form-control no-upper" maxlength="150" value="{{ $s['title'] }}" required>
                                </div>
                                <div class="col-7">
                                    <label class="form-label">Ciudad (lugar de firma)</label>
                                    <input type="text" name="city" class="form-control" maxlength="80" value="{{ $s['city'] }}" placeholder="Ej.: Santa Cruz">
                                </div>
                                <div class="col-5">
                                    <label class="form-label">Plazo (días)</label>
                                    <input type="number" name="term_days" class="form-control" min="0" max="3650" value="{{ $s['term_days'] }}">
                                </div>
                                <div class="col-7">
                                    <label class="form-label">Moneda en letras</label>
                                    <input type="text" name="currency_words" class="form-control text-uppercase" maxlength="40" value="{{ $s['currency_words'] }}" required>
                                </div>
                                <div class="col-5">
                                    <label class="form-label">Color</label>
                                    <input type="color" name="accent_color" class="form-control form-control-color w-100" value="{{ $s['accent_color'] }}">
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Tamaño por defecto</label>
                                    <select name="default_size" class="form-select">
                                        @foreach($sizes as $k => $l)<option value="{{ $k }}" @selected($s['default_size'] === $k)>{{ $l }}</option>@endforeach
                                    </select>
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Firma del cliente</label>
                                    <input type="text" name="signature_client" class="form-control no-upper" maxlength="120" value="{{ $s['signature_client'] }}">
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Firma de la empresa</label>
                                    <input type="text" name="signature_company" class="form-control no-upper" maxlength="120" value="{{ $s['signature_company'] }}">
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Recuadros de aviso <span class="text-muted fs-xs">(hasta 3; la 1.ª línea va en negrita)</span></label>
                                    @for($i = 0; $i < 3; $i++)
                                        <textarea name="notes[]" class="form-control mb-2 no-upper" rows="2" maxlength="300">{{ $s['notes'][$i] ?? '' }}</textarea>
                                    @endfor
                                </div>
                                <div class="col-12">
                                    @foreach(['show_logo' => 'Mostrar logo', 'show_number' => 'Mostrar número del documento'] as $k => $l)
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" name="{{ $k }}" value="1" id="{{ $doc }}-{{ $k }}" @checked($s[$k])>
                                            <label class="form-check-label" for="{{ $doc }}-{{ $k }}">{{ $l }}</label>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    </div>
                @endunless

                <div class="col-12 d-flex gap-2 flex-wrap align-items-center">
                    @if($cfg['sample'])
                        @foreach($sizes as $k => $l)
                            <x-btn variant="secondary" icon="eye" type="submit" :formaction="route('print-settings.preview', $doc)" formtarget="_blank" name="size" :value="$k">Vista previa · {{ $l }}</x-btn>
                        @endforeach
                    @else
                        <span class="fs-sm text-muted">La vista previa aparece cuando haya un registro de ejemplo.</span>
                    @endif
                    @if($canEdit)
                        <x-btn type="submit" icon="check-lg" class="ms-auto">Guardar</x-btn>
                    @endif
                </div>
            </div>
        </form>
        @if($canEdit && ($cfg['customized'] || \App\Models\PrintSetting::where('document', $doc)->exists()))
            <form method="POST" action="{{ route('print-settings.reset', $doc) }}" class="mt-2"
                  onsubmit="return confirm('¿Volver al texto y opciones originales de este documento? Se perderán tus cambios.')">
                @csrf @method('DELETE')
                <x-btn variant="outline-danger" type="submit" icon="arrow-counterclockwise">Restaurar texto original</x-btn>
            </form>
        @endif
    </div>
@endforeach
</div>
@endsection
