<?php

namespace App\Support\Printing;

use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\Client;
use App\Models\Company;
use App\Models\CreditCategory;
use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\SaleInstallment;
use App\Services\Installments\ScheduleCalculator;
use App\Support\Currency;
use Carbon\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Datos de cada documento impreso. Los contratos devuelven:
 *   vars (texto, se escapa), blocks (tablas HTML del sistema), conditions ([si:clave]), header y firmas.
 * Los recibos devuelven una estructura fija (título, líneas, total…) que pinta printing/receipt.
 */
final class DocumentData
{
    public const MONTHS = [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto',
        'septiembre', 'octubre', 'noviembre', 'diciembre'];

    // ─────────────────────────── CONTRATOS ───────────────────────────

    public static function loanContract(Loan $loan, array $settings): array
    {
        $loan->loadMissing(['client', 'company', 'branch', 'product.creditCategory', 'creditCategory', 'contract', 'installments', 'guarantors']);
        $company = $loan->company;
        $money = fn ($v) => Currency::format((float) $v, $company);
        $installment = $loan->isInstallment();
        $capital = $loan->getCurrentCapital();
        $unpaid = $loan->getUnpaidInterestTotal();
        $guarantor = $loan->guarantors->first();
        $words = $settings['currency_words'] ?? 'BOLIVIANOS';

        $period = $installment
            ? (ScheduleCalculator::FREQUENCIES[$loan->payment_frequency] ?? 'Mensual')
            : match ((string) ($loan->interest_period ?: 'monthly')) {
                'daily' => 'Diario', 'weekly' => 'Semanal', 'biweekly' => 'Quincenal',
                'quarterly' => 'Trimestral', 'semiannual' => 'Semestral', 'annual' => 'Anual',
                default => 'Mensual',
            };

        $vars = self::common($company, $loan->branch, $loan->client, $settings, $loan->start_date) + [
            'prestamo_numero' => self::code('PR-', $loan->numero),
            'prestamo_monto' => $money($loan->amount),
            'prestamo_monto_letras' => NumberToWords::money((float) $loan->amount, $words),
            'prestamo_tasa' => rtrim(rtrim(number_format((float) $loan->interest_rate, 2), '0'), '.') . ' % ' . mb_strtolower($period),
            'prestamo_periodo' => $period,
            'prestamo_plazo' => $loan->term_months ? $loan->term_months . ' ' . ((int) $loan->term_months === 1 ? 'mes' : 'meses') : '',
            'prestamo_cuotas' => (string) ($loan->installments_count ?: $loan->installments->count() ?: ''),
            'prestamo_cuota' => $money($loan->installment_amount ?: $loan->monthly_payment),
            'prestamo_total' => $money($loan->total_to_pay),
            'fecha_inicio' => $loan->start_date?->format('d/m/Y') ?? '',
            'fecha_fin' => $loan->end_date?->format('d/m/Y') ?? '',
            'capital_vigente' => $money($capital),
            'interes_pendiente' => $money($unpaid),
            'recojo_monto' => $money($capital + $unpaid),
            'recojo_monto_letras' => NumberToWords::money($capital + $unpaid, $words),
            'garante_nombre' => $guarantor?->name ?? '',
            'garante_cedula' => $guarantor?->id_number ?? '',
            'garante_telefono' => $guarantor?->phone ?? '',
        ] + self::productVars($loan->product, $loan->credit_category_id);

        $schedule = $loan->installments->sortBy('number')->map(fn ($i) => [
            $i->number, $i->due_date?->format('d/m/Y'), $money($i->capital), $money($i->interest), $money($i->amount),
        ])->values()->all();

        return [
            'number' => str_pad((string) $loan->numero, 6, '0', STR_PAD_LEFT),
            'vars' => $vars,
            'blocks' => [
                'tabla_prenda' => self::productTable($loan->product, $loan->credit_category_id, 'DESCRIPCIÓN DE LA PRENDA'),
                'plan_de_pagos' => $schedule
                    ? view('printing._table', ['head' => ['N.º', 'Vence', 'Capital', 'Interés', 'Cuota'], 'rows' => $schedule])->render()
                    : '',
            ],
            'conditions' => [
                'empeno' => !$installment,
                'cuotas' => $installment,
                'garante' => (bool) $guarantor,
            ],
            'signatures' => [
                'client' => self::signatureImg($loan->contract?->client_signature_path),
                'company' => self::signatureImg($loan->contract?->lender_signature_path),
            ],
            'date' => $loan->start_date ?? now(),
        ];
    }

    public static function purchaseContract(Purchase $purchase, array $settings): array
    {
        $purchase->loadMissing(['client', 'company', 'branch', 'product', 'creditCategory']);
        $company = $purchase->company;
        $date = $purchase->purchase_date ? Carbon::parse($purchase->purchase_date) : ($purchase->created_at ?? now());

        $vars = self::common($company, $purchase->branch, $purchase->client, $settings, $date) + [
            'compra_numero' => self::code('CO-', $purchase->numero),
            'compra_monto' => Currency::format((float) $purchase->amount, $company),
            'compra_monto_letras' => NumberToWords::money((float) $purchase->amount, $settings['currency_words'] ?? 'BOLIVIANOS'),
            'compra_fecha' => $date->format('d/m/Y'),
        ] + self::productVars($purchase->product, $purchase->credit_category_id);

        return [
            'number' => str_pad((string) $purchase->numero, 6, '0', STR_PAD_LEFT),
            'vars' => $vars,
            'blocks' => ['tabla_producto' => self::productTable($purchase->product, $purchase->credit_category_id, 'DESCRIPCIÓN DEL BIEN')],
            'conditions' => [],
            'signatures' => ['client' => null, 'company' => null],
            'date' => $date,
        ];
    }

    public static function saleContract(Sale $sale, array $settings): array
    {
        $sale->loadMissing(['client', 'company', 'branch', 'product', 'installments']);
        $company = $sale->company;
        $money = fn ($v) => Currency::format((float) $v, $company);
        $total = self::saleTotal($sale);
        $down = (float) ($sale->down_payment ?? 0);
        $date = $sale->sale_date ? Carbon::parse($sale->sale_date) : ($sale->created_at ?? now());

        $vars = self::common($company, $sale->branch, $sale->client, $settings, $date) + [
            'venta_numero' => self::code('VE-', $sale->numero),
            'venta_precio' => $money($sale->amount),
            'venta_recargo' => $money($sale->credit_additional_amount ?? 0),
            'venta_total' => $money($total),
            'venta_total_letras' => NumberToWords::money($total, $settings['currency_words'] ?? 'BOLIVIANOS'),
            'venta_cuota_inicial' => $money($down),
            'venta_saldo' => $money(max(0, $total - $down)),
            'venta_cuotas' => (string) $sale->installments->count(),
            'venta_fecha' => $date->format('d/m/Y'),
        ] + self::productVars($sale->product, $sale->credit_category_id);

        $rows = $sale->installments->sortBy('installment_no')->map(fn ($i) => [
            $i->installment_no, $i->due_date?->format('d/m/Y'), $money($i->amount),
        ])->values()->all();

        return [
            'number' => str_pad((string) $sale->numero, 6, '0', STR_PAD_LEFT),
            'vars' => $vars,
            'blocks' => [
                'tabla_producto' => self::productTable($sale->product, $sale->credit_category_id, 'DESCRIPCIÓN DEL PRODUCTO'),
                'plan_de_cuotas' => $rows ? view('printing._table', ['head' => ['N.º', 'Vence', 'Monto'], 'rows' => $rows])->render() : '',
            ],
            'conditions' => [],
            'signatures' => ['client' => null, 'company' => null],
            'date' => $date,
        ];
    }

    // ─────────────────────────── RECIBOS ───────────────────────────

    /**
     * Estructura de un recibo:
     * company, branch, title, number, date, reference, client{name,id,phone}, info[[label,value]],
     * lines[[label,amount]], total, balance{label,amount}|null, method, cashier, notes.
     */
    public static function receipt(string $type, int $id, Company $company): array
    {
        return match ($type) {
            'loan-payment' => self::loanPaymentReceipt($id, $company),
            'sale' => self::saleReceipt($id, $company),
            'sale-installment' => self::saleInstallmentReceipt($id, $company),
            'sale-liquidation' => self::saleLiquidationReceipt($id, $company),
            'sale-return' => self::saleReturnReceipt($id, $company),
            'purchase' => self::purchaseReceipt($id, $company),
            default => abort(404),
        };
    }

    public const RECEIPT_TYPES = ['loan-payment', 'sale', 'sale-installment', 'sale-liquidation', 'sale-return', 'purchase'];

    private static function loanPaymentReceipt(int $id, Company $company): array
    {
        $payment = LoanPayment::with(['loan.client', 'loan.product', 'loan.branch', 'registeredBy.personal', 'cashRegister'])->findOrFail($id);
        $loan = $payment->loan;
        abort_unless($loan && (int) $loan->company_id === (int) $company->id, 404);

        $titles = [
            'interest' => 'RECIBO DE PAGO DE INTERÉS', 'penalty' => 'RECIBO DE PAGO DE MULTA',
            'capital' => 'RECIBO DE AMORTIZACIÓN', 'mixed' => 'RECIBO DE LIQUIDACIÓN',
            'installment' => 'RECIBO DE PAGO DE CUOTA', 'refinance' => 'RECIBO DE REFINANCIAMIENTO',
        ];
        $lines = array_values(array_filter([
            (float) $payment->capital > 0 ? ['Capital', (float) $payment->capital] : null,
            (float) $payment->interest > 0 ? ['Interés', (float) $payment->interest] : null,
            (float) $payment->penalty > 0 ? ['Multa', (float) $payment->penalty] : null,
        ]));

        $balance = $loan->isInstallment() || !in_array($loan->status, Loan::OPEN_STATUSES, true)
            ? ['label' => 'Saldo del préstamo', 'amount' => \App\Services\Reports\ReportService::loanPending($loan)]
            : ['label' => 'Capital vigente', 'amount' => $loan->getCurrentCapital()];

        return self::receiptBase($company, $loan->branch) + [
            'title' => $titles[$payment->payment_type] ?? 'RECIBO DE PAGO',
            'number' => str_pad((string) $payment->id, 6, '0', STR_PAD_LEFT),
            'date' => ($payment->payment_date ?? $payment->created_at)?->format('d/m/Y') . ' ' . $payment->created_at?->format('H:i'),
            'reference' => self::code('PR-', $loan->numero),
            'client' => self::clientInfo($loan->client),
            'info' => array_values(array_filter([
                $loan->product ? ['Prenda', $loan->product->name] : null,
                $payment->reference ? ['Referencia', $payment->reference] : null,
                $payment->voided_at ? ['ESTADO', 'ANULADO'] : null,
            ])),
            'lines' => count($lines) > 1 ? $lines : [],
            'concept' => LoanPayment::typeLabel($payment->payment_type),
            'total' => (float) $payment->amount,
            'balance' => $balance,
            'method' => LoanPayment::methodLabel($payment->payment_method),
            'cashier' => self::personName($payment->registeredBy),
            'register' => $payment->cashRegister?->name,
            'notes' => null,
        ];
    }

    private static function saleReceipt(int $id, Company $company): array
    {
        $sale = self::sale($id, $company);
        $total = self::saleTotal($sale);
        $credit = $sale->isCredit();
        $down = (float) ($sale->down_payment ?? 0);
        $pending = $sale->installments->whereIn('status', [SaleInstallment::STATUS_PENDIENTE, SaleInstallment::STATUS_VENCIDA]);

        $info = [['Producto', self::productLabel($sale->product)], ['Forma de pago', $sale->paymentLabel()]];
        if ($credit && $sale->installments->isNotEmpty()) {
            $first = $sale->installments->sortBy('installment_no')->first();
            $info[] = ['Plan', $sale->installments->count() . ' cuotas · 1.ª vence ' . ($first->due_date?->format('d/m/Y') ?? '-')];
        }

        return self::receiptBase($company, $sale->branch) + [
            'title' => 'RECIBO DE VENTA',
            'number' => self::code('VE-', $sale->numero),
            'date' => ($sale->sale_date ? Carbon::parse($sale->sale_date)->format('d/m/Y') : $sale->created_at?->format('d/m/Y')) . ' ' . $sale->created_at?->format('H:i'),
            'reference' => null,
            'client' => self::clientInfo($sale->client),
            'info' => $info,
            'lines' => $credit ? array_values(array_filter([
                ['Precio', (float) $sale->amount],
                (float) $sale->credit_additional_amount > 0 ? ['Recargo crédito', (float) $sale->credit_additional_amount] : null,
                ['Total a crédito', $total],
            ])) : [],
            'concept' => $credit ? 'Cuota inicial' : 'Venta al contado',
            'total' => $credit ? $down : (float) $sale->amount,
            'balance' => $credit ? ['label' => 'Saldo en cuotas', 'amount' => (float) $pending->sum('amount')] : null,
            'method' => 'Efectivo',
            'cashier' => self::personName($sale->createdBy),
            'register' => null,
            'notes' => $sale->notes,
        ];
    }

    private static function saleInstallmentReceipt(int $id, Company $company): array
    {
        $installment = SaleInstallment::findOrFail($id);
        $sale = self::sale($installment->sale_id, $company);
        $pending = $sale->installments->whereIn('status', [SaleInstallment::STATUS_PENDIENTE, SaleInstallment::STATUS_VENCIDA]);

        return self::receiptBase($company, $sale->branch) + [
            'title' => 'RECIBO DE CUOTA DE VENTA',
            'number' => self::code('VE-', $sale->numero) . '-' . $installment->installment_no,
            'date' => ($installment->paid_at ?? now())->format('d/m/Y H:i'),
            'reference' => self::code('VE-', $sale->numero),
            'client' => self::clientInfo($sale->client),
            'info' => array_values(array_filter([
                ['Producto', self::productLabel($sale->product)],
                ['Cuota', $installment->installment_no . ' de ' . $sale->installments->count()],
                ['Vencía', $installment->due_date?->format('d/m/Y') ?? '-'],
                $installment->status !== SaleInstallment::STATUS_PAGADA ? ['ESTADO', mb_strtoupper($installment->statusLabel())] : null,
            ])),
            'lines' => [],
            'concept' => 'Pago de cuota',
            'total' => (float) $installment->amount,
            'balance' => ['label' => 'Saldo pendiente', 'amount' => (float) $pending->sum('amount')],
            'method' => 'Efectivo',
            'cashier' => null,
            'register' => null,
            'notes' => $installment->payment_notes,
        ];
    }

    private static function saleLiquidationReceipt(int $id, Company $company): array
    {
        $sale = self::sale($id, $company);
        $movement = self::saleMovement($sale, 'sale_liquidation')->latest('movement_date')->first();
        abort_unless($movement, 404, 'Esta venta no tiene liquidación registrada.');
        $paidThen = $sale->installments->filter(fn ($i) => $i->paid_at && abs($i->paid_at->diffInSeconds($movement->movement_date)) <= 120);

        return self::receiptBase($company, $sale->branch) + [
            'title' => 'RECIBO DE LIQUIDACIÓN DE VENTA',
            'number' => self::code('VE-', $sale->numero) . '-L',
            'date' => $movement->movement_date->format('d/m/Y H:i'),
            'reference' => self::code('VE-', $sale->numero),
            'client' => self::clientInfo($sale->client),
            'info' => [['Producto', self::productLabel($sale->product)], ['Cuotas canceladas', (string) $paidThen->count()]],
            'lines' => [],
            'concept' => 'Liquidación de cuotas pendientes',
            'total' => (float) $movement->amount,
            'balance' => ['label' => 'Saldo pendiente', 'amount' => 0.0],
            'method' => 'Efectivo',
            'cashier' => self::personName($movement->user),
            'register' => $movement->cashRegister?->name,
            'notes' => null,
        ];
    }

    private static function saleReturnReceipt(int $id, Company $company): array
    {
        $sale = self::sale($id, $company);
        abort_unless($sale->isReturned(), 404, 'Esta venta no fue devuelta.');
        $movements = self::saleMovement($sale, 'sale_return')->get();

        return self::receiptBase($company, $sale->branch) + [
            'title' => 'CONSTANCIA DE DEVOLUCIÓN',
            'number' => self::code('VE-', $sale->numero) . '-D',
            'date' => ($sale->returned_at ?? now())->format('d/m/Y H:i'),
            'reference' => self::code('VE-', $sale->numero),
            'client' => self::clientInfo($sale->client),
            'info' => array_values(array_filter([
                ['Producto', self::productLabel($sale->product)],
                $sale->return_reason ? ['Motivo', $sale->return_reason] : null,
            ])),
            'lines' => $movements->count() > 1 ? $movements->map(fn ($m) => [$m->description, (float) $m->amount])->all() : [],
            'concept' => 'Dinero devuelto al cliente',
            'total' => (float) $movements->sum('amount'),
            'balance' => null,
            'method' => 'Efectivo',
            'cashier' => self::personName($sale->returnedBy),
            'register' => null,
            'notes' => $sale->return_notes,
        ];
    }

    private static function purchaseReceipt(int $id, Company $company): array
    {
        $purchase = Purchase::with(['client', 'product', 'branch', 'createdBy.personal', 'cashRegister'])->findOrFail($id);
        abort_unless((int) $purchase->company_id === (int) $company->id, 404);
        $date = $purchase->purchase_date ? Carbon::parse($purchase->purchase_date) : $purchase->created_at;

        return self::receiptBase($company, $purchase->branch) + [
            'title' => 'COMPROBANTE DE COMPRA',
            'number' => self::code('CO-', $purchase->numero),
            'date' => $date?->format('d/m/Y') . ' ' . $purchase->created_at?->format('H:i'),
            'reference' => null,
            'client' => self::clientInfo($purchase->client),
            'info' => [['Bien comprado', self::productLabel($purchase->product)]],
            'lines' => [],
            'concept' => 'Pago al vendedor',
            'total' => (float) $purchase->amount,
            'balance' => null,
            'method' => 'Efectivo',
            'cashier' => self::personName($purchase->createdBy),
            'register' => $purchase->cashRegister?->name,
            'notes' => $purchase->notes,
        ];
    }

    // ─────────────────────────── AUXILIARES ───────────────────────────

    public static function common(?Company $company, ?Branch $branch, ?Client $client, array $settings, $date = null): array
    {
        $date = $date ? Carbon::parse($date) : now();

        return [
            'empresa_nombre' => $company?->name ?? '',
            'empresa_nit' => $company?->ruc ?? '',
            'empresa_direccion' => $company?->address ?? '',
            'empresa_telefono' => $company?->phone ?? '',
            'sucursal_nombre' => $branch?->name ?? '',
            'sucursal_direccion' => $branch?->address ?? '',
            'sucursal_telefono' => $branch?->phone ?? '',
            'ciudad' => (string) ($settings['city'] ?? ''),
            'cliente_nombre' => $client?->name ?? '',
            'cliente_cedula' => $client?->id_number ?? '',
            'cliente_telefono' => $client?->phone ?? '',
            'cliente_direccion' => $client?->address ?? '',
            'cliente_email' => $client?->email ?? '',
            'fecha_documento' => self::longDate($date),
            'fecha_actual' => now()->format('d/m/Y'),
            'plazo_dias' => (string) ($settings['term_days'] ?? ''),
        ];
    }

    public static function longDate($date): string
    {
        $d = Carbon::parse($date);

        return $d->day . ' de ' . self::MONTHS[$d->month] . ' de ' . $d->year;
    }

    /** Campos del bien según el tipo de formulario de su categoría (vehículo, joya, garrafa, artículo). */
    public static function productFields(?Product $product, $categoryId): array
    {
        if (!$product) {
            return [];
        }
        $layout = CreditCategory::layoutFor($categoryId ?? $product->credit_category_id);
        $model = $layout === CreditCategory::CATEGORIA_ARTICULOS ? $product->item_model : ($product->model_year ?: $product->item_model);

        $fields = match ($layout) {
            CreditCategory::CATEGORIA_VEHICULO => ['NOMBRE' => $product->name, 'MARCA' => $product->brand, 'MODELO' => $model,
                'PLACA' => $product->plate, 'CHASIS' => $product->chassis, 'DETALLES' => $product->description],
            CreditCategory::CATEGORIA_JOYAS => ['NOMBRE' => $product->name, 'TIPO' => $product->item_type, 'KILATAJE' => $product->karat,
                'MATERIAL' => $product->material_type, 'DETALLES' => $product->description],
            CreditCategory::CATEGORIA_GARRAFAS => ['NOMBRE' => $product->name, 'DETALLES' => $product->description],
            default => ['NOMBRE' => $product->name, 'MARCA' => $product->brand, 'MODELO' => $model,
                'SERIE' => $product->serial_number, 'DETALLES' => $product->description],
        };

        return array_map(fn ($v) => trim((string) $v) !== '' ? (string) $v : '-', $fields);
    }

    private static function productVars(?Product $product, $categoryId): array
    {
        $category = $product?->creditCategory?->name ?? CreditCategory::withoutGlobalScopes()->find($categoryId)?->name;

        return [
            'producto_nombre' => $product?->name ?? '',
            'producto_categoria' => $category ?? '',
            'producto_marca' => $product?->brand ?? '',
            'producto_modelo' => (string) ($product?->model_year ?: $product?->item_model ?: ''),
            'producto_serie' => $product?->serial_number ?? '',
            'producto_placa' => $product?->plate ?? '',
            'producto_chasis' => $product?->chassis ?? '',
            'producto_kilataje' => $product?->karat ?? '',
            'producto_material' => $product?->material_type ?? '',
            'producto_tipo' => $product?->item_type ?? '',
            'producto_descripcion' => $product?->description ?? '',
        ];
    }

    private static function productTable(?Product $product, $categoryId, string $title): string
    {
        $fields = self::productFields($product, $categoryId);

        return $fields ? view('printing._product-table', ['title' => $title, 'fields' => $fields])->render() : '';
    }

    private static function productLabel(?Product $product): string
    {
        if (!$product) {
            return '-';
        }

        return trim($product->name . ($product->brand ? ' · ' . $product->brand : '') . ($product->serial_number ? ' · S/N ' . $product->serial_number : ''));
    }

    public static function saleTotal(Sale $sale): float
    {
        return round((float) $sale->amount + (float) ($sale->credit_additional_amount ?? 0), 2);
    }

    private static function sale(int $id, Company $company): Sale
    {
        $sale = Sale::with(['client', 'product', 'branch', 'installments', 'createdBy.personal', 'returnedBy.personal'])->findOrFail($id);
        abort_unless((int) $sale->company_id === (int) $company->id, 404);

        return $sale;
    }

    private static function saleMovement(Sale $sale, string $category)
    {
        return CashMovement::forCompany($sale->company_id)->with(['user.personal', 'cashRegister'])
            ->where('reference_type', Sale::class)->where('reference_id', $sale->id)->where('category', $category);
    }

    private static function receiptBase(Company $company, ?Branch $branch): array
    {
        return ['company' => $company, 'branch' => $branch];
    }

    private static function clientInfo(?Client $client): array
    {
        return ['name' => $client?->name ?? 'Sin cliente', 'id' => $client?->id_number, 'phone' => $client?->phone];
    }

    private static function personName($user): ?string
    {
        return $user ? ($user->personal?->full_name ?: $user->name) : null;
    }

    private static function code(string $prefix, $numero): string
    {
        return $prefix . str_pad((string) $numero, 5, '0', STR_PAD_LEFT);
    }

    /** Firma guardada como imagen embebida (sirve en navegador y en PDF). */
    private static function signatureImg(?string $path): ?string
    {
        if (!$path || !Storage::disk('public')->exists($path)) {
            return null;
        }
        $mime = Storage::disk('public')->mimeType($path) ?: 'image/png';

        return 'data:' . $mime . ';base64,' . base64_encode(Storage::disk('public')->get($path));
    }
}
