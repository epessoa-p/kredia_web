<?php

namespace App\Support\Printing;

/**
 * Catálogo ÚNICO de variables de impresión. Lo usan el editor (botones), el reemplazo
 * (DocumentData llena exactamente estas claves) y la vista previa.
 *
 * Las variables "bloque" (tablas) se insertan como HTML generado por el sistema.
 */
final class PrintVariables
{
    private const COMMON = [
        'Empresa' => [
            'empresa_nombre' => 'Nombre de la empresa',
            'empresa_nit' => 'NIT / RUC',
            'empresa_direccion' => 'Dirección de la empresa',
            'empresa_telefono' => 'Teléfono de la empresa',
            'sucursal_nombre' => 'Sucursal',
            'sucursal_direccion' => 'Dirección de la sucursal',
            'sucursal_telefono' => 'Teléfono de la sucursal',
            'ciudad' => 'Ciudad (lugar de firma)',
        ],
        'Cliente' => [
            'cliente_nombre' => 'Nombre del cliente',
            'cliente_cedula' => 'C.I. del cliente',
            'cliente_telefono' => 'Teléfono del cliente',
            'cliente_direccion' => 'Dirección del cliente',
            'cliente_email' => 'Email del cliente',
        ],
        'Fechas' => [
            'fecha_documento' => 'Fecha del documento',
            'fecha_actual' => 'Fecha de hoy',
            'plazo_dias' => 'Plazo en días (configuración)',
        ],
    ];

    private const PRODUCT = [
        'Bien / prenda' => [
            'producto_nombre' => 'Nombre',
            'producto_categoria' => 'Categoría',
            'producto_marca' => 'Marca',
            'producto_modelo' => 'Modelo / año',
            'producto_serie' => 'Serie',
            'producto_placa' => 'Placa',
            'producto_chasis' => 'Chasis',
            'producto_kilataje' => 'Kilataje',
            'producto_material' => 'Material',
            'producto_tipo' => 'Tipo',
            'producto_descripcion' => 'Descripción / detalles',
        ],
    ];

    private const BY_DOCUMENT = [
        'loan_contract' => [
            'Préstamo' => [
                'prestamo_numero' => 'Número (PR-00001)',
                'prestamo_monto' => 'Monto prestado',
                'prestamo_monto_letras' => 'Monto prestado en letras',
                'prestamo_tasa' => 'Tasa de interés',
                'prestamo_periodo' => 'Periodo del interés',
                'prestamo_plazo' => 'Plazo',
                'prestamo_cuotas' => 'Número de cuotas',
                'prestamo_cuota' => 'Monto de la cuota',
                'prestamo_total' => 'Total a pagar',
                'fecha_inicio' => 'Fecha de inicio',
                'fecha_fin' => 'Fecha de vencimiento',
                'capital_vigente' => 'Capital vigente',
                'interes_pendiente' => 'Interés pendiente',
                'recojo_monto' => 'Monto para recoger la prenda',
                'recojo_monto_letras' => 'Monto para recoger en letras',
            ],
            'Garante' => [
                'garante_nombre' => 'Nombre del garante',
                'garante_cedula' => 'C.I. del garante',
                'garante_telefono' => 'Teléfono del garante',
            ],
        ],
        'purchase_contract' => [
            'Compra' => [
                'compra_numero' => 'Número (CO-00001)',
                'compra_monto' => 'Monto de la compra',
                'compra_monto_letras' => 'Monto en letras',
                'compra_fecha' => 'Fecha de la compra',
            ],
        ],
        'sale_contract' => [
            'Venta' => [
                'venta_numero' => 'Número (VE-00001)',
                'venta_precio' => 'Precio de contado',
                'venta_recargo' => 'Recargo por crédito',
                'venta_total' => 'Total a pagar',
                'venta_total_letras' => 'Total en letras',
                'venta_cuota_inicial' => 'Cuota inicial',
                'venta_saldo' => 'Saldo financiado',
                'venta_cuotas' => 'Número de cuotas',
                'venta_fecha' => 'Fecha de la venta',
            ],
        ],
    ];

    /** Tablas generadas por el sistema, por documento. */
    public const BLOCKS = [
        'loan_contract' => ['tabla_prenda' => 'Tabla de la prenda', 'plan_de_pagos' => 'Plan de pagos (cuotas)'],
        'purchase_contract' => ['tabla_producto' => 'Tabla del bien'],
        'sale_contract' => ['tabla_producto' => 'Tabla del producto', 'plan_de_cuotas' => 'Plan de cuotas'],
        'receipt' => [],
    ];

    /** Bloques condicionales [si:clave] … [/si]. */
    public const CONDITIONS = [
        'loan_contract' => ['empeno' => 'Solo si es empeño', 'cuotas' => 'Solo si es en cuotas', 'garante' => 'Solo si tiene garante'],
        'purchase_contract' => [],
        'sale_contract' => [],
        'receipt' => [],
    ];

    /** Grupos de variables de texto para el editor: [grupo => [clave => etiqueta]]. */
    public static function groups(string $document): array
    {
        $groups = self::COMMON;
        foreach (self::BY_DOCUMENT[$document] ?? [] as $title => $vars) {
            $groups[$title] = $vars;
        }
        if ($document !== 'receipt') {
            $groups += self::PRODUCT;
        }

        return $groups;
    }

    /** Todas las claves de texto del documento. */
    public static function keys(string $document): array
    {
        return array_keys(array_merge(...array_values(self::groups($document))));
    }
}
