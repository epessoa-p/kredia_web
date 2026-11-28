{{--
    Estilos de TODAS las impresiones. Sin flex, grid ni variables CSS: deben verse igual en el
    navegador y en el PDF (Dompdf). $size: ticket (80 mm) · half (media carta) · letter (carta).
    $accent: color de la empresa para títulos y bordes.
--}}
@php
    $accent = preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($accent ?? '')) ? $accent : '#0B2E59';
    $page = [
        'ticket' => ['size' => '80mm 297mm', 'margin' => '4mm 4mm', 'font' => '8.5pt'],
        'half' => ['size' => '215.9mm 139.7mm', 'margin' => '7mm 9mm', 'font' => '8.5pt'],
        'letter' => ['size' => 'letter portrait', 'margin' => '12mm 14mm', 'font' => '10pt'],
    ][$size] ?? ['size' => 'letter portrait', 'margin' => '12mm 14mm', 'font' => '10pt'];
@endphp
<style>
    @page { size: {{ $page['size'] }}; margin: {{ $page['margin'] }}; }
    * { box-sizing: border-box; }
    body { font-family: "DejaVu Sans", Arial, Helvetica, sans-serif; font-size: {{ $page['font'] }}; color: #111; margin: 0; line-height: 1.35; }
    .sheet { width: 100%; }
    table { width: 100%; border-collapse: collapse; }
    td, th { vertical-align: top; }
    .acc { color: {{ $accent }}; }
    .b { font-weight: bold; }
    .c { text-align: center; }
    .r { text-align: right; }
    .muted { color: #555; }
    .small { font-size: 0.85em; }

    /* ── Encabezado de contratos ── */
    .doc-head td { border: 1px solid {{ $accent }}; padding: 6px 8px; vertical-align: middle; }
    .doc-head .logo { width: 62px; text-align: center; }
    .doc-head .logo img { max-width: 54px; max-height: 54px; }
    .doc-head .company-name { font-size: 1.2em; font-weight: bold; color: {{ $accent }}; }
    .doc-head .title { font-size: 1.25em; font-weight: bold; color: {{ $accent }}; text-align: center; }
    .doc-head .number { text-align: right; margin-top: 4px; }
    .doc-head .number span { color: #c00; font-weight: bold; border-bottom: 1.5px solid #c00; padding: 0 4px; }

    .doc-body { margin-top: 8px; text-align: justify; }
    .doc-body p { margin: 0 0 7px; }
    .doc-body table { margin: 4px 0 8px; }
    .grid th { border: 1px solid {{ $accent }}; background: #f3f6f3; color: {{ $accent }}; font-size: 0.85em; padding: 3px 5px; }
    .grid td { border: 1px solid {{ $accent }}; padding: 4px 6px; font-weight: bold; }
    .grid .head { text-align: center; background: #eef3ee; }
    .plan th { border-bottom: 1px solid {{ $accent }}; color: {{ $accent }}; font-size: 0.85em; padding: 2px 4px; text-align: left; }
    .plan td { border-bottom: 1px dotted #999; padding: 2px 4px; }

    .notes td { border: 1px solid {{ $accent }}; padding: 5px; text-align: center; font-size: 0.85em; }
    .notes td .first { font-weight: bold; }
    .place { margin: 12px 0 6px; }
    .signs td { width: 50%; text-align: center; padding: 34px 10px 0; vertical-align: bottom; }
    .signs .line { border-top: 1px solid #000; margin: 0 auto 3px; width: 75%; }
    .signs img { max-height: 60px; max-width: 80%; }

    /* ── Recibo ── */
    .rc { {{ $size === 'ticket' ? '' : 'width: ' . ($size === 'half' ? '62%' : '70%') . '; margin: 0 auto; border: 1px solid #bbb; padding: 14px 18px;' }} }
    .rc .logo img { max-height: {{ $size === 'ticket' ? '38px' : '52px' }}; max-width: 60%; }
    .rc .company { font-size: 1.25em; font-weight: bold; }
    .rc .title { font-size: 1.1em; font-weight: bold; letter-spacing: 0.5px; margin: 6px 0 2px; }
    .rc hr { border: 0; border-top: 1px dashed #333; margin: 6px 0; }
    .rc td { padding: 1px 0; }
    .rc .total td { font-size: 1.3em; font-weight: bold; padding-top: 4px; }
    .rc .sign { margin: {{ $size === 'ticket' ? '26px' : '40px' }} auto 2px; border-top: 1px solid #333; width: 70%; padding-top: 2px; }

    /* ── Barra de herramientas (no se imprime) ── */
    .toolbar { font-family: Arial, sans-serif; background: #f3f4f6; border-bottom: 1px solid #ddd; padding: 8px 12px; margin: -1px 0 12px; }
    .toolbar a, .toolbar button { font-size: 13px; margin-right: 6px; padding: 5px 10px; border: 1px solid #ccc; border-radius: 6px; background: #fff; color: #111; text-decoration: none; cursor: pointer; }
    .toolbar .on { background: {{ $accent }}; color: #fff; border-color: {{ $accent }}; }
    @media print { .toolbar { display: none; } }
    @media screen { body { background: #e5e7eb; } .paper { background: #fff; margin: 0 auto 20px; padding: {{ $size === 'ticket' ? '4mm' : '10mm 12mm' }}; width: {{ $size === 'ticket' ? '80mm' : '215.9mm' }}; box-shadow: 0 1px 4px rgba(0,0,0,.2); } }
</style>
