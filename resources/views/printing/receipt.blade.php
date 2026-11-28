{{--
    Recibo ÚNICO: pagos de préstamo, ventas, cuotas de venta, liquidación y devolución de venta,
    y comprobante de compra. Mismo diseño en ticket 80 mm, media carta y carta.
--}}
@php
    $s = $settings;
    $money = fn ($v) => \App\Support\Currency::format((float) $v, $company);
    $logo = !empty($s['show_logo']) ? \App\Support\Printing\DocumentRenderer::logo($company) : null;
    $phone = $branch?->phone ?: $company->phone;
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $title }} {{ $number }}</title>
    @include('printing._styles', ['accent' => '#111111'])
</head>
<body>
@include('printing._toolbar')
<div class="paper sheet">
<div class="rc">
    <div class="c">
        @if($logo)<div class="logo"><img src="{{ $logo }}" alt=""></div>@endif
        <div class="company">{{ $company->name }}</div>
        @if($company->ruc)<div class="muted small">NIT {{ $company->ruc }}</div>@endif
        @if($branch)<div class="muted small">{{ $branch->name }}@if($branch->address) · {{ $branch->address }}@endif</div>@endif
        @if($phone)<div class="muted small">Tel. {{ $phone }}</div>@endif
        @if(!empty($s['header_note']))<div class="small">{{ $s['header_note'] }}</div>@endif
        <div class="title">{{ $title }}</div>
        <div>N.º {{ $number }}</div>
    </div>
    <hr>
    <table>
        <tr><td>Fecha:</td><td class="r">{{ $date }}</td></tr>
        @if($reference)<tr><td>Referencia:</td><td class="r">{{ $reference }}</td></tr>@endif
        <tr><td>Cliente:</td><td class="r">{{ $client['name'] }}</td></tr>
        @if($client['id'])<tr><td>C.I./NIT:</td><td class="r">{{ $client['id'] }}</td></tr>@endif
        @foreach($info as [$label, $value])
            <tr><td>{{ $label }}:</td><td class="r">{{ $value }}</td></tr>
        @endforeach
    </table>
    <hr>
    <table>
        <tr><td>Concepto:</td><td class="r">{{ $concept }}</td></tr>
        @foreach($lines as [$label, $amount])
            <tr><td>{{ $label }}:</td><td class="r">{{ $money($amount) }}</td></tr>
        @endforeach
        @if($method)<tr><td>Método:</td><td class="r">{{ $method }}</td></tr>@endif
        <tr class="total"><td>TOTAL:</td><td class="r">{{ $money($total) }}</td></tr>
    </table>
    @if(($balance && !empty($s['show_balance'])) || $cashier || $register)
        <hr>
        <table>
            @if($balance && !empty($s['show_balance']))<tr><td>{{ $balance['label'] }}:</td><td class="r b">{{ $money($balance['amount']) }}</td></tr>@endif
            @if($cashier)<tr><td>Atendido por:</td><td class="r">{{ $cashier }}</td></tr>@endif
            @if($register)<tr><td>Caja:</td><td class="r">{{ $register }}</td></tr>@endif
        </table>
    @endif
    @if($notes)<p class="small">Nota: {{ $notes }}</p>@endif
    @if(!empty($s['show_signature']))<div class="sign c">Firma del cliente</div>@endif
    @if(!empty($s['footer']))<p class="c muted small">{{ $s['footer'] }}</p>@endif
</div>
</div>
</body>
</html>
