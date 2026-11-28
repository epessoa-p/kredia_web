<?php

/*
|--------------------------------------------------------------------------
| Impresiones (contratos y recibos): valores POR DEFECTO
|--------------------------------------------------------------------------
| El diseño de cada documento está en resources/views/printing/*. Aquí van los textos y opciones
| genéricos (sin datos de ninguna empresa). Cada empresa los cambia en
| Configuración › Plantillas de impresión; lo que guarda va a la tabla print_settings.
|
| En los textos se usan variables {{nombre}} (ver App\Support\Printing\PrintVariables) y bloques
| condicionales [si:clave] … [/si] (por ejemplo [si:empeno], [si:cuotas], [si:garante]).
*/

$noteRecuerde = "NOTA - RECUERDE\nSe le ruega tomar en cuenta la fecha de vencimiento.\nNo se aceptan reclamos posteriores.";
$noteRecojo = "SEÑOR CLIENTE\nEl recojo es personal\ncon carnet de identidad.";

return [

    'sizes' => [
        'ticket' => 'Ticket 80 mm',
        'half' => 'Media carta',
        'letter' => 'Carta',
    ],

    'documents' => [

        // ── Contrato de préstamo (empeño y cuotas) ─────────────────────────
        'loan_contract' => [
            'label' => 'Contrato de préstamo',
            'features' => ['pawn', 'installments'],
            'settings' => [
                'title' => 'DOCUMENTO PRIVADO DE PRÉSTAMO',
                'city' => '',
                'currency_words' => 'BOLIVIANOS',
                'term_days' => 30,
                'accent_color' => '#0B2E59',
                'show_logo' => true,
                'show_number' => true,
                'default_size' => 'letter',
                'notes' => [$noteRecuerde, $noteRecojo],
                'signature_client' => 'PROPIETARIO / PRESTATARIO',
                'signature_company' => '{{empresa_nombre}}',
            ],
            'body' => <<<'HTML'
<p>Conste por el presente Documento Privado, que al solo reconocimiento de firmas y rúbricas podrá ser elevado a instrumento público, suscrito al tenor de las siguientes cláusulas:</p>
<p><strong>PRIMERA.- (DE LAS PARTES)</strong> Yo, <strong>{{cliente_nombre}}</strong>, con C.I. {{cliente_cedula}}, con domicilio en {{cliente_direccion}}, teléfono {{cliente_telefono}}, en adelante el CLIENTE, y <strong>{{empresa_nombre}}</strong>, en adelante la EMPRESA.</p>
[si:empeno]<p><strong>SEGUNDA.- (DE LA PRENDA)</strong> En la fecha, declaro ser único y legítimo propietario del bien que describo a continuación y que entrego como garantía:</p>
{{tabla_prenda}}
<p><strong>TERCERA.- (DEL PRECIO Y EL RESCATE)</strong> Transfiero el bien descrito bajo la modalidad de venta con pacto de rescate por el precio libremente convenido de <strong>{{recojo_monto}}</strong> ({{recojo_monto_letras}}). El cliente puede recuperar el derecho propietario del bien en el término máximo de <strong>{{plazo_dias}} días</strong> a partir de la suscripción del presente documento; vencido el plazo, la venta queda formalizada sin reclamo posterior.</p>[/si]
[si:cuotas]<p><strong>SEGUNDA.- (DEL PRÉSTAMO)</strong> La EMPRESA entrega al CLIENTE la suma de <strong>{{prestamo_monto}}</strong> ({{prestamo_monto_letras}}), que el CLIENTE se obliga a devolver con un interés de {{prestamo_tasa}} en {{prestamo_cuotas}} cuotas, según el siguiente plan de pagos:</p>
{{plan_de_pagos}}
<p><strong>TERCERA.- (DE LA MORA)</strong> El atraso en el pago de cualquier cuota genera la multa establecida por la EMPRESA y faculta a ésta a exigir el pago total del saldo.</p>[/si]
[si:garante]<p><strong>GARANTÍA PERSONAL.-</strong> {{garante_nombre}}, con C.I. {{garante_cedula}}, se constituye en garante solidario de todas las obligaciones del CLIENTE.</p>[/si]
<p><strong>CUARTA.- (CONFORMIDAD)</strong> Nosotros, <strong>{{empresa_nombre}}</strong> y <strong>{{cliente_nombre}}</strong>, damos nuestra conformidad con todas y cada una de las cláusulas que anteceden.</p>
HTML,
        ],

        // ── Contrato de compra (la empresa compra un bien al cliente) ──────
        'purchase_contract' => [
            'label' => 'Contrato de compra',
            'features' => ['purchases'],
            'settings' => [
                'title' => 'DOCUMENTO PRIVADO DE COMPRA VENTA',
                'city' => '',
                'currency_words' => 'BOLIVIANOS',
                'term_days' => 30,
                'accent_color' => '#0B2E59',
                'show_logo' => true,
                'show_number' => true,
                'default_size' => 'letter',
                'notes' => [],
                'signature_client' => 'PROPIETARIO / VENDEDOR',
                'signature_company' => '{{empresa_nombre}} · COMPRADOR',
            ],
            'body' => <<<'HTML'
<p>Conste por el presente documento privado de compra venta, que a solo reconocimiento de sus firmas y rúbricas surtirá los efectos de documento público, bajo el tenor de las siguientes cláusulas:</p>
<p><strong>PRIMERA.- (DE LAS PARTES)</strong> Yo, <strong>{{cliente_nombre}}</strong>, con C.I. {{cliente_cedula}}, con domicilio en {{cliente_direccion}}, teléfono {{cliente_telefono}}, en plena capacidad de ejercicio de mis derechos civiles, declaro ser propietario legítimo del siguiente bien:</p>
{{tabla_producto}}
<p>y por así convenir a mis intereses lo doy en calidad de venta real y enajenación perpetua a <strong>{{empresa_nombre}}</strong>.</p>
<p><strong>SEGUNDA.- (DEL PRECIO)</strong> El precio libremente convenido es de <strong>{{compra_monto}}</strong> ({{compra_monto_letras}}), monto que se entrega al vendedor al momento de suscribir el presente documento.</p>
<p><strong>TERCERA.- (DE LA EVICCIÓN Y SANEAMIENTO)</strong> El bien no reconoce gravamen alguno, siendo libre y sin que medie violencia, error ni dolo que pueda invalidar el consentimiento. El vendedor puede recuperar el derecho propietario del bien en el término máximo de {{plazo_dias}} días a partir de la suscripción del presente documento.</p>
<p><strong>CUARTA.- (CONFORMIDAD)</strong> Nosotros, <strong>{{empresa_nombre}}</strong> en calidad de comprador y <strong>{{cliente_nombre}}</strong> en calidad de vendedor, damos nuestra total conformidad con todas y cada una de las cláusulas que anteceden.</p>
HTML,
        ],

        // ── Contrato de venta a crédito ────────────────────────────────────
        'sale_contract' => [
            'label' => 'Contrato de venta a crédito',
            'features' => ['sales'],
            'settings' => [
                'title' => 'CONTRATO DE VENTA A CRÉDITO',
                'city' => '',
                'currency_words' => 'BOLIVIANOS',
                'term_days' => 0,
                'accent_color' => '#0B2E59',
                'show_logo' => true,
                'show_number' => true,
                'default_size' => 'letter',
                'notes' => [],
                'signature_client' => 'COMPRADOR',
                'signature_company' => '{{empresa_nombre}} · VENDEDOR',
            ],
            'body' => <<<'HTML'
<p>Conste por el presente contrato privado de venta a crédito, suscrito al tenor de las siguientes cláusulas:</p>
<p><strong>PRIMERA.- (DE LAS PARTES)</strong> <strong>{{empresa_nombre}}</strong>, en adelante el VENDEDOR, y <strong>{{cliente_nombre}}</strong>, con C.I. {{cliente_cedula}}, con domicilio en {{cliente_direccion}}, teléfono {{cliente_telefono}}, en adelante el COMPRADOR.</p>
<p><strong>SEGUNDA.- (DEL OBJETO)</strong> El VENDEDOR vende al COMPRADOR el siguiente bien:</p>
{{tabla_producto}}
<p><strong>TERCERA.- (DEL PRECIO Y FORMA DE PAGO)</strong> El precio total es de <strong>{{venta_total}}</strong> ({{venta_total_letras}}). El COMPRADOR paga una cuota inicial de {{venta_cuota_inicial}} y el saldo en {{venta_cuotas}} cuotas, según el siguiente plan:</p>
{{plan_de_cuotas}}
<p><strong>CUARTA.- (RESERVA DE PROPIEDAD)</strong> El bien sigue siendo propiedad del VENDEDOR hasta el pago total del precio. El COMPRADOR no podrá venderlo, empeñarlo ni transferirlo antes de cancelar todas las cuotas.</p>
<p><strong>QUINTA.- (DE LA MORA)</strong> El atraso en el pago de dos o más cuotas faculta al VENDEDOR a exigir el pago del saldo o a recuperar el bien; los pagos realizados quedarán como compensación por el uso y el desgaste.</p>
<p><strong>SEXTA.- (CONFORMIDAD)</strong> Ambas partes dan su conformidad con todas y cada una de las cláusulas que anteceden.</p>
HTML,
        ],

        // ── Recibo único (todos los pagos, ventas y compras) ───────────────
        'receipt' => [
            'label' => 'Recibos',
            'features' => [],
            'settings' => [
                'default_size' => 'ticket',
                'show_logo' => true,
                'show_signature' => true,
                'show_balance' => true,
                'footer' => 'Gracias por su preferencia. Conserve este comprobante.',
                'header_note' => '',
            ],
            'body' => null,
        ],
    ],
];
