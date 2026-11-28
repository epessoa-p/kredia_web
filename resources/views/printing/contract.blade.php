{{--
    Diseño ÚNICO de los contratos (préstamo, compra y venta a crédito). El texto (cláusulas) y las
    opciones vienen de la configuración de la empresa; los datos, de DocumentData.
--}}
@php
    $s = $settings;
    $ticket = $size === 'ticket';
    $logo = !empty($s['show_logo']) ? \App\Support\Printing\DocumentRenderer::logo($company) : null;
    $phone = $vars['sucursal_telefono'] ?: $vars['empresa_telefono'];
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ strip_tags($title) }} {{ !empty($s['show_number']) ? 'N.º ' . $number : '' }}</title>
    @include('printing._styles', ['accent' => $s['accent_color'] ?? null])
</head>
<body>
@include('printing._toolbar')
<div class="paper sheet">
    {{-- Encabezado --}}
    @if($ticket)
        <div class="c">
            @if($logo)<img src="{{ $logo }}" alt="" style="max-height:40px"><br>@endif
            <div class="b acc">{{ $company->name }}</div>
            <div class="small muted">
                @if($company->ruc)NIT {{ $company->ruc }} · @endif{{ $vars['sucursal_direccion'] ?: $company->address }}@if($phone) · Tel. {{ $phone }}@endif
            </div>
            <div class="b acc" style="margin-top:6px">{!! $title !!}</div>
            @if(!empty($s['show_number']))<div>N.º {{ $number }}</div>@endif
        </div>
    @else
        <table class="doc-head">
            <tr>
                @if($logo)<td class="logo"><img src="{{ $logo }}" alt=""></td>@endif
                <td style="width:{{ $logo ? '42%' : '50%' }}">
                    <div class="company-name">{{ $company->name }}</div>
                    @if($company->ruc)<div class="small acc">NIT {{ $company->ruc }}</div>@endif
                    @if($vars['sucursal_direccion'] ?: $company->address)<div class="small acc">{{ $vars['sucursal_direccion'] ?: $company->address }}</div>@endif
                    @if($phone)<div class="small acc">Tel. {{ $phone }}</div>@endif
                </td>
                <td>
                    <div class="title">{!! $title !!}</div>
                    @if(!empty($s['show_number']))<div class="number"><b class="acc small">N.º</b> <span>{{ $number }}</span></div>@endif
                </td>
            </tr>
        </table>
    @endif

    {{-- Cláusulas (texto editable de la empresa, ya saneado y con variables escapadas) --}}
    <div class="doc-body">{!! $html !!}</div>

    {{-- Recuadros de notas --}}
    @if(!empty($s['notes']))
        <table class="notes">
            <tr>
                @foreach($s['notes'] as $note)
                    @php $lines = preg_split('/\r?\n/', trim($note)); @endphp
                    <td style="width:{{ round(100 / count($s['notes']), 2) }}%">
                        <div class="first">{{ array_shift($lines) }}</div>
                        @foreach($lines as $line)<div>{{ $line }}</div>@endforeach
                    </td>
                    @if($ticket)</tr><tr>@endif
                @endforeach
            </tr>
        </table>
    @endif

    <div class="place">{{ $place }}</div>

    {{-- Firmas --}}
    <table class="signs">
        <tr>
            <td>
                @if($signatures['client'])<img src="{{ $signatures['client'] }}" alt="Firma"><br>@endif
                <div class="line"></div>
                <b>{!! $signatureClient !!}</b><br>
                <span class="small">{{ $vars['cliente_nombre'] }}@if($vars['cliente_cedula']) · C.I. {{ $vars['cliente_cedula'] }}@endif</span>
            </td>
            @if($ticket)</tr><tr>@endif
            <td>
                @if($signatures['company'])<img src="{{ $signatures['company'] }}" alt="Firma"><br>@endif
                <div class="line"></div>
                <b>{!! $signatureCompany !!}</b>
            </td>
        </tr>
    </table>
</div>
</body>
</html>
