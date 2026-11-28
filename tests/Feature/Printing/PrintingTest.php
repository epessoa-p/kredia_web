<?php

namespace Tests\Feature\Printing;

use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\CashRegisterSession;
use App\Models\Client;
use App\Models\Company;
use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\SaleInstallment;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\Printing\NumberToWords;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class PrintingTest extends TestCase
{
    use RefreshDatabase, BuildsTenants;

    private const PERMS = ['loans.view', 'payments.view', 'purchases.view', 'sales.view', 'document-templates.view', 'document-templates.edit'];

    private Company $company;
    private User $admin;
    private Branch $branch;
    private Client $client;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->company = $this->company($this->plan(['pawn', 'installments', 'sales', 'purchases', 'mobile_app']));
        $this->admin = $this->member($this->company, $this->role('print-admin-' . $this->company->id, self::PERMS));
        $warehouse = Warehouse::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'name' => 'A', 'code' => 'W-' . $this->company->id]);
        $this->branch = Branch::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'name' => 'CENTRAL', 'warehouse_id' => $warehouse->id, 'phone' => '7000000']);
        $this->client = Client::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'name' => 'Ana <script>alert(1)</script>', 'id_number' => '123456', 'phone' => '7777']);
        $this->product = Product::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'name' => 'CELULAR X', 'brand' => 'ACME', 'serial_number' => 'SN1']);
    }

    private function loan(string $kind = 'pawn'): Loan
    {
        $loan = Loan::withoutGlobalScopes()->create([
            'company_id' => $this->company->id, 'branch_id' => $this->branch->id, 'client_id' => $this->client->id,
            'product_id' => $this->product->id, 'created_by' => $this->admin->id, 'loan_kind' => $kind,
            'amount' => 1250.5, 'current_capital' => 1250.5, 'interest_rate' => 10, 'term_months' => 1,
            'status' => Loan::STATUS_ACTIVE, 'start_date' => '2026-11-10', 'end_date' => '2026-12-10',
            'installments_count' => $kind === 'installment' ? 2 : null, 'payment_frequency' => $kind === 'installment' ? 'weekly' : null,
        ]);
        if ($kind === 'installment') {
            $loan->installments()->create(['number' => 1, 'due_date' => '2026-11-17', 'capital' => 625, 'interest' => 62, 'amount' => 687]);
            $loan->installments()->create(['number' => 2, 'due_date' => '2026-11-24', 'capital' => 625.5, 'interest' => 63, 'amount' => 688.5]);
        }

        return $loan;
    }

    private function openCash(): CashRegisterSession
    {
        $register = CashRegister::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'branch_id' => $this->branch->id, 'name' => 'CAJA', 'active' => true]);

        return CashRegisterSession::create(['cash_register_id' => $register->id, 'opened_by' => $this->admin->id, 'opening_amount' => 100, 'opened_at' => now()]);
    }

    private function creditSale(): Sale
    {
        $sale = Sale::withoutGlobalScopes()->create([
            'company_id' => $this->company->id, 'branch_id' => $this->branch->id, 'client_id' => $this->client->id,
            'product_id' => $this->product->id, 'warehouse_id' => $this->branch->warehouse_id, 'created_by' => $this->admin->id, 'amount' => 900, 'payment_type' => Sale::PAYMENT_CREDIT,
            'credit_additional_amount' => 100, 'down_payment' => 200, 'status' => Sale::STATUS_COMPLETED, 'sale_date' => '2026-11-20',
        ]);
        $sale->installments()->create(['installment_no' => 1, 'percentage' => 50, 'due_date' => '2026-12-20', 'amount' => 400, 'status' => SaleInstallment::STATUS_PAGADA, 'paid_at' => now()]);
        $sale->installments()->create(['installment_no' => 2, 'percentage' => 50, 'due_date' => '2027-01-20', 'amount' => 400, 'status' => SaleInstallment::STATUS_PENDIENTE]);

        return $sale;
    }

    public function test_number_to_words(): void
    {
        $this->assertSame('MIL DOSCIENTOS CINCUENTA 50/100 BOLIVIANOS', NumberToWords::money(1250.5));
        $this->assertSame('VEINTIÚN MIL CIEN 00/100 DÓLARES', NumberToWords::money(21100, 'Dólares'));
        $this->assertSame('UN MILLÓN DOSCIENTOS MIL 00/100 BOLIVIANOS', NumberToWords::money(1200000));
    }

    public function test_loan_contract_prints_in_all_sizes_without_other_company_data(): void
    {
        $pawn = $this->loan();
        foreach (['ticket', 'half', 'letter'] as $size) {
            $html = $this->actingInCompany($this->admin, $this->company)
                ->get(route('print.loan-contract', ['loan' => $pawn, 'size' => $size]))->assertOk()->getContent();
            $this->assertStringContainsString('DE LA PRENDA', $html);                     // bloque [si:empeno]
            $this->assertStringNotContainsString('DEL PLAN DE PAGOS', $html);
            $this->assertStringContainsString('CELULAR X', $html);
            $this->assertStringNotContainsString('Santa Cruz', $html);
            $this->assertStringNotContainsString('SANTA ANA', $html);
            // El nombre del cliente con <script> se imprime escapado.
            $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
            $this->assertStringContainsString('&lt;script&gt;', $html);
        }

        $installment = $this->loan('installment');
        $this->actingInCompany($this->admin, $this->company)->get(route('print.loan-contract', $installment))
            ->assertOk()->assertSee('DEL PRÉSTAMO')->assertSee('24/11/2026')->assertDontSee('DE LA PRENDA');
    }

    public function test_company_settings_and_reset(): void
    {
        $loan = $this->loan();
        $this->actingInCompany($this->admin, $this->company)->put(route('print-settings.update', 'loan_contract'), [
            'title' => 'MI CONTRATO', 'city' => 'Cochabamba', 'currency_words' => 'bolivianos', 'term_days' => 45,
            'accent_color' => '#112233', 'default_size' => 'half', 'notes' => ['AVISO', ''], 'signature_client' => 'DEUDOR',
            'signature_company' => '{{empresa_nombre}}', 'body' => '<p>Plazo {{plazo_dias}} días para {{cliente_cedula}}</p><script>x()</script>',
            'show_logo' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $html = $this->actingInCompany($this->admin, $this->company)->get(route('print.loan-contract', $loan))->assertOk()->getContent();
        $this->assertStringContainsString('MI CONTRATO', $html);
        $this->assertStringContainsString('Cochabamba', $html);
        $this->assertStringContainsString('Plazo 45 días para 123456', $html);
        $this->assertStringNotContainsString('x()', $html);                               // el cuerpo se sanea
        $this->assertStringContainsString('215.9mm 139.7mm', $html);                      // tamaño por defecto: media carta

        $this->actingInCompany($this->admin, $this->company)->delete(route('print-settings.reset', 'loan_contract'))->assertRedirect();
        $this->actingInCompany($this->admin, $this->company)->get(route('print.loan-contract', $loan))
            ->assertOk()->assertDontSee('Cochabamba')->assertSee('DOCUMENTO PRIVADO DE PRÉSTAMO');
    }

    public function test_receipts_for_every_type(): void
    {
        $loan = $this->loan();
        $payment = LoanPayment::create(['loan_id' => $loan->id, 'registered_by' => $this->admin->id, 'amount' => 125, 'payment_type' => 'interest',
            'capital' => 0, 'interest' => 125, 'payment_date' => now()->toDateString(), 'payment_method' => 'efectivo']);
        $sale = $this->creditSale();
        $session = $this->openCash();
        CashMovement::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'cash_register_id' => $session->cash_register_id,
            'cash_register_session_id' => $session->id, 'user_id' => $this->admin->id, 'type' => 'income', 'category' => 'sale_liquidation',
            'amount' => 400, 'reference_type' => Sale::class, 'reference_id' => $sale->id, 'movement_date' => now()]);
        $purchase = Purchase::withoutGlobalScopes()->create(['company_id' => $this->company->id, 'branch_id' => $this->branch->id, 'client_id' => $this->client->id,
            'product_id' => $this->product->id, 'created_by' => $this->admin->id, 'amount' => 300, 'status' => 'completed', 'purchase_date' => '2026-11-21']);

        $cases = [
            ['loan-payment', $payment->id, 'RECIBO DE PAGO DE INTERÉS'],
            ['sale', $sale->id, 'RECIBO DE VENTA'],
            ['sale-installment', $sale->installments->first()->id, 'RECIBO DE CUOTA DE VENTA'],
            ['sale-liquidation', $sale->id, 'RECIBO DE LIQUIDACIÓN DE VENTA'],
            ['purchase', $purchase->id, 'COMPROBANTE DE COMPRA'],
        ];
        foreach ($cases as [$type, $id, $title]) {
            foreach (['ticket', 'half', 'letter'] as $size) {
                $this->actingInCompany($this->admin, $this->company)
                    ->get(route('print.receipt', [$type, $id, 'size' => $size]))->assertOk()->assertSee($title);
            }
        }

        // Contratos de compra y de venta a crédito (con su plan de cuotas).
        $this->actingInCompany($this->admin, $this->company)->get(route('print.purchase-contract', $purchase))->assertOk()->assertSee('TRESCIENTOS 00/100');
        $this->actingInCompany($this->admin, $this->company)->get(route('print.sale-contract', $sale))
            ->assertOk()->assertSee('CONTRATO DE VENTA A CRÉDITO')->assertSee('20/01/2027')->assertSee('MIL 00/100');

        // Devolución: solo si la venta fue devuelta.
        $this->actingInCompany($this->admin, $this->company)->get(route('print.receipt', ['sale-return', $sale->id]))->assertNotFound();
    }

    public function test_pdf_and_api_receipt(): void
    {
        $loan = $this->loan();
        $payment = LoanPayment::create(['loan_id' => $loan->id, 'registered_by' => $this->admin->id, 'amount' => 50, 'payment_type' => 'capital',
            'capital' => 50, 'interest' => 0, 'payment_date' => now()->toDateString(), 'payment_method' => 'efectivo']);

        $this->actingInCompany($this->admin, $this->company)->get(route('print.receipt', ['loan-payment', $payment->id, 'format' => 'pdf']))
            ->assertOk()->assertHeader('content-type', 'application/pdf');

        $headers = $this->apiHeaders($this->admin, $this->company);
        $this->get("/api/v1/payments/{$payment->id}/receipt?size=half", $headers)->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get("/api/v1/print/loans/{$loan->id}/contract?size=letter", $headers)->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_other_company_cannot_print(): void
    {
        $loan = $this->loan();
        $other = $this->company($this->plan(['pawn', 'sales', 'purchases']));
        $otherAdmin = $this->member($other, $this->role('print-other', self::PERMS));
        $payment = LoanPayment::create(['loan_id' => $loan->id, 'registered_by' => $this->admin->id, 'amount' => 10, 'payment_type' => 'interest',
            'capital' => 0, 'interest' => 10, 'payment_date' => now()->toDateString(), 'payment_method' => 'efectivo']);

        $this->actingInCompany($otherAdmin, $other)->get(route('print.loan-contract', $loan))->assertNotFound();
        $this->actingInCompany($otherAdmin, $other)->get(route('print.receipt', ['loan-payment', $payment->id]))->assertNotFound();

        $noPerm = $this->member($this->company, $this->role('print-none', ['clients.view']));
        $this->actingInCompany($noPerm, $this->company)->get(route('print.receipt', ['loan-payment', $payment->id]))->assertForbidden();
    }

    public function test_settings_screen_and_preview(): void
    {
        $this->loan();
        $this->actingInCompany($this->admin, $this->company)->get(route('print-settings.edit'))
            ->assertOk()->assertSee('Contrato de préstamo')->assertSee('Contrato de venta a crédito')->assertSee('Recibos');

        $this->actingInCompany($this->admin, $this->company)->post(route('print-settings.preview', 'loan_contract'), [
            'title' => 'VISTA', 'currency_words' => 'BOLIVIANOS', 'accent_color' => '#000000', 'default_size' => 'letter',
            'body' => '<p>Hola {{cliente_cedula}}</p>', 'size' => 'ticket',
        ])->assertOk()->assertSee('Hola 123456');
    }
}
