<?php

namespace Tests\Feature\Finance;

use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\CashRegisterSession;
use App\Models\Company;
use App\Models\Expense;
use App\Models\ExpenseType;
use App\Models\FinanceAccount;
use App\Models\FinanceMovement;
use App\Models\Personal;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Finance\BasicServicesMonth;
use App\Services\Finance\FinanceException;
use App\Services\Finance\Treasury;
use App\Support\CompanyDefaults;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class FinanceTest extends TestCase
{
    use RefreshDatabase, BuildsTenants;

    private const ALL = [
        'accounts.view', 'accounts.create', 'accounts.edit', 'accounts.delete',
        'account-movements.create', 'account-movements.delete',
        'expenses.view', 'expenses.create', 'expenses.delete',
        'expense-categories.view', 'expense-categories.create', 'expense-categories.edit', 'expense-categories.delete',
        'suppliers.view', 'suppliers.create', 'suppliers.edit', 'suppliers.delete',
        'cash-registers.edit',
    ];

    /** Empresa con plan Finanzas, admin, sucursal, caja ABIERTA con 500 de apertura y categorías por defecto. */
    private function setUpCompany(array $features = ['pawn', 'finance', 'mobile_app']): array
    {
        $company = $this->company($this->plan($features));
        $admin = $this->member($company, $this->role('fin-admin-' . $company->id, self::ALL));
        CompanyDefaults::seedExpenseTypes($company->id);

        $branch = Branch::withoutGlobalScopes()->create([
            'company_id' => $company->id, 'name' => 'MATRIZ',
            'warehouse_id' => \App\Models\Warehouse::withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => 'A', 'code' => 'A-' . $company->id])->id,
        ]);
        $cargo = \App\Models\Cargo::withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => 'CAJERO', 'role_id' => $admin->companies()->first()->pivot->role_id, 'active' => true]);
        $personal = Personal::withoutGlobalScopes()->create(['company_id' => $company->id, 'branch_id' => $branch->id, 'cargo_id' => $cargo->id, 'user_id' => $admin->id, 'full_name' => 'ANA CAJERA', 'active' => true]);
        $register = CashRegister::withoutGlobalScopes()->create(['company_id' => $company->id, 'branch_id' => $branch->id, 'name' => 'CAJA 1', 'assigned_personal_id' => $personal->id, 'active' => true]);
        $session = CashRegisterSession::create(['cash_register_id' => $register->id, 'opened_by' => $admin->id, 'opening_amount' => 500, 'opened_at' => now()]);

        return [$company, $admin, $branch, $personal, $session];
    }

    private function account(Company $company, string $name, float $opening): FinanceAccount
    {
        return app(Tenancy::class)->runAs($company->id, fn () => app(Treasury::class)->openAccount(
            ['company_id' => $company->id, 'name' => $name, 'type' => 'banco'], $opening, null));
    }

    private function assertLedgerMatches(FinanceAccount $account): void
    {
        $account->refresh();
        $sum = FinanceMovement::withoutGlobalScopes()->where('finance_account_id', $account->id)
            ->selectRaw("SUM(CASE WHEN type='income' THEN amount ELSE -amount END) as s")->value('s');
        $this->assertEqualsWithDelta((float) $sum, (float) $account->balance, 0.001, 'El saldo no cuadra con el historial');
        $last = FinanceMovement::withoutGlobalScopes()->where('finance_account_id', $account->id)->orderByDesc('id')->first();
        $this->assertEqualsWithDelta((float) $last->balance_after, (float) $account->balance, 0.001);
    }

    public function test_balance_matches_history_after_opening_transfer_and_cancel(): void
    {
        [$company, $admin] = $this->setUpCompany();
        $bank = $this->account($company, 'BANCO', 1000);
        $petty = $this->account($company, 'CAJA CHICA', 0);
        $this->assertSame('opening', FinanceMovement::withoutGlobalScopes()->where('finance_account_id', $bank->id)->value('origin'));

        $this->actingInCompany($admin, $company)
            ->post(route('finance.accounts.transfer', $bank), ['to_account_id' => $petty->id, 'amount' => 300, 'occurred_on' => today()->toDateString()])
            ->assertSessionHasNoErrors();
        $this->assertEquals(700, $bank->fresh()->balance);
        $this->assertEquals(300, $petty->fresh()->balance);

        $out = FinanceMovement::withoutGlobalScopes()->where('finance_account_id', $bank->id)->where('origin', 'transfer')->first();
        $this->assertNotNull($out->transfer_movement_id);

        // Anular la transferencia anula las dos patas.
        $this->actingInCompany($admin, $company)->patch(route('finance.movements.cancel', $out))->assertSessionHasNoErrors();
        $this->assertEquals(1000, $bank->fresh()->balance);
        $this->assertEquals(0, $petty->fresh()->balance);
        $this->assertSame(2, FinanceMovement::withoutGlobalScopes()->where('origin', 'transfer')->whereNotNull('cancelled_at')->count());

        $this->assertLedgerMatches($bank);
        $this->assertLedgerMatches($petty);
    }

    public function test_manual_expense_cannot_exceed_balance(): void
    {
        [$company, $admin] = $this->setUpCompany();
        $bank = $this->account($company, 'BANCO', 100);

        $this->actingInCompany($admin, $company)
            ->post(route('finance.accounts.movements.store', $bank), ['type' => 'expense', 'amount' => 150, 'concept' => 'Retiro', 'occurred_on' => today()->toDateString()])
            ->assertSessionHasErrors('amount');
        $this->assertEquals(100, $bank->fresh()->balance);
    }

    public function test_expense_from_account_and_cancel_returns_money(): void
    {
        [$company, $admin] = $this->setUpCompany();
        $bank = $this->account($company, 'BANCO', 1000);
        $luz = ExpenseType::forCompany($company->id)->where('name', 'LUZ')->first();

        $this->actingInCompany($admin, $company)->post(route('finance.expenses.store'), [
            'submission_token' => 't1', 'group' => 'service', 'expense_type_id' => $luz->id, 'amount' => 180,
            'spent_on' => today()->toDateString(), 'source' => 'account', 'finance_account_id' => $bank->id,
        ])->assertSessionHasNoErrors();

        $expense = Expense::withoutGlobalScopes()->first();
        $this->assertSame('G-000001', $expense->number);
        $this->assertStringStartsWith('LUZ · ', $expense->description);   // descripción automática
        $this->assertEquals(820, $bank->fresh()->balance);

        // El mismo formulario enviado dos veces no duplica.
        $this->actingInCompany($admin, $company)->post(route('finance.expenses.store'), [
            'submission_token' => 't1', 'group' => 'service', 'expense_type_id' => $luz->id, 'amount' => 180,
            'spent_on' => today()->toDateString(), 'source' => 'account', 'finance_account_id' => $bank->id,
        ]);
        $this->assertSame(1, Expense::withoutGlobalScopes()->count());

        $this->actingInCompany($admin, $company)->patch(route('finance.expenses.cancel', $expense), ['cancel_reason' => 'Error'])
            ->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $expense->fresh()->status);
        $this->assertEquals(1000, $bank->fresh()->balance);
        $this->assertLedgerMatches($bank);
    }

    public function test_expense_from_cash_creates_cash_movement_and_cancel_refunds(): void
    {
        [$company, $admin, , , $session] = $this->setUpCompany();
        $supplier = Supplier::withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => 'DISTRIBUIDORA SUR', 'active' => true]);

        $this->actingInCompany($admin, $company)->post(route('finance.expenses.store'), [
            'submission_token' => 't2', 'group' => 'supplier', 'supplier_id' => $supplier->id, 'amount' => 120,
            'spent_on' => today()->toDateString(), 'source' => 'cash', 'cash_register_session_id' => $session->id,
        ])->assertSessionHasNoErrors();

        $expense = Expense::withoutGlobalScopes()->first();
        $this->assertSame('Pago a DISTRIBUIDORA SUR', $expense->description);
        $this->assertSame('PAGO A PROVEEDORES', $expense->expenseType->name);   // categoría por defecto del grupo
        $this->assertEquals(380, $session->fresh()->currentBalance());

        // No se puede sacar más efectivo del que hay en el cajón.
        $this->actingInCompany($admin, $company)->post(route('finance.expenses.store'), [
            'submission_token' => 't3', 'group' => 'supplier', 'supplier_id' => $supplier->id, 'amount' => 1000,
            'spent_on' => today()->toDateString(), 'source' => 'cash', 'cash_register_session_id' => $session->id,
        ])->assertSessionHasErrors('amount');

        $this->actingInCompany($admin, $company)->patch(route('finance.expenses.cancel', $expense), ['cancel_reason' => 'Duplicado']);
        $this->assertEquals(500, $session->fresh()->currentBalance());
        $this->assertSame(1, CashMovement::withoutGlobalScopes()->where('category', 'expense_cancellation')->count());
    }

    public function test_future_date_and_missing_description_are_rejected(): void
    {
        [$company, $admin, , , $session] = $this->setUpCompany();
        $general = ExpenseType::forCompany($company->id)->where('name', 'LIMPIEZA')->first();

        $this->actingInCompany($admin, $company)->post(route('finance.expenses.store'), [
            'submission_token' => 't4', 'group' => 'general', 'expense_type_id' => $general->id, 'amount' => 10,
            'spent_on' => today()->addDay()->toDateString(), 'source' => 'cash', 'cash_register_session_id' => $session->id,
        ])->assertSessionHasErrors(['spent_on', 'description']);
        $this->assertSame(0, Expense::withoutGlobalScopes()->count());
    }

    public function test_each_group_returns_only_its_categories(): void
    {
        [$company, $admin] = $this->setUpCompany();
        $headers = $this->apiHeaders($admin, $company);

        $service = $this->getJson('/api/v1/finance/options?group=service', $headers)->assertOk()->json('categories');
        $this->assertNotEmpty($service);
        $this->assertSame(['service'], collect($service)->pluck('type')->unique()->values()->all());

        $staff = $this->getJson('/api/v1/finance/options?group=staff', $headers)->assertOk();
        $this->assertSame(['staff'], collect($staff->json('categories'))->pluck('type')->unique()->values()->all());
        $this->assertNotNull($staff->json('default_category_id'));
        $this->assertSame(['account', 'cash'], collect($staff->json('sources'))->pluck('key')->all());
    }

    public function test_api_expense_with_group_and_request_id_is_idempotent(): void
    {
        [$company, $admin, , $personal, $session] = $this->setUpCompany();
        $headers = $this->apiHeaders($admin, $company);
        $payload = ['request_id' => 'abc-1', 'group' => 'staff', 'personal_id' => $personal->id, 'amount' => 50,
            'source' => 'cash', 'cash_register_session_id' => $session->id];

        $this->postJson('/api/v1/finance/expenses', $payload, $headers)->assertCreated()
            ->assertJsonPath('data.description', 'Pago a ANA CAJERA');
        $this->postJson('/api/v1/finance/expenses', $payload, $headers)->assertStatus(409);
        $this->assertSame(1, Expense::withoutGlobalScopes()->count());

        $this->postJson('/api/v1/finance/expenses', ['group' => 'staff', 'amount' => 5, 'source' => 'cash', 'cash_register_session_id' => $session->id], $headers)
            ->assertStatus(422)->assertJsonValidationErrors('personal_id');
    }

    public function test_basic_services_month_monthly_and_yearly(): void
    {
        [$company, $admin, , , $session] = $this->setUpCompany();
        $bank = $this->account($company, 'BANCO', 5000);
        $luz = ExpenseType::forCompany($company->id)->where('name', 'LUZ')->first();
        $hosting = ExpenseType::withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => 'HOSTING']
            + ExpenseType::attributesForGroup('service', 'yearly'));

        $pay = fn (ExpenseType $t, float $amount, string $date) => $this->actingInCompany($admin, $company)->post(route('finance.expenses.store'), [
            'submission_token' => uniqid(), 'group' => 'service', 'expense_type_id' => $t->id, 'amount' => $amount,
            'spent_on' => $date, 'source' => 'account', 'finance_account_id' => $bank->id,
        ])->assertSessionHasNoErrors();

        $lastMonth = today()->subMonthNoOverflow()->startOfMonth();
        $pay($luz, 65, $lastMonth->toDateString());
        $pay($hosting, 300, $lastMonth->toDateString());

        $now = app(BasicServicesMonth::class)->for($company->id, today()->startOfMonth());
        $rows = collect($now['services'])->keyBy('name');
        $this->assertFalse($rows['LUZ']['paid']);                     // mensual: no pagado este mes
        $this->assertEquals(65, $rows['LUZ']['last_amount']);         // muestra el último importe
        $this->assertTrue($rows['HOSTING']['paid']);                  // anual: pagado dentro de los 12 meses
        $this->assertSame($lastMonth->copy()->addYear()->toDateString(), $rows['HOSTING']['returns_on']);

        $prev = app(BasicServicesMonth::class)->for($company->id, $lastMonth);
        $this->assertTrue(collect($prev['services'])->firstWhere('name', 'LUZ')['paid']);
        $this->assertSame(365.0, (float) $prev['paid_total']);
    }

    public function test_quick_cash_expense_from_modal_is_listed_in_expenses(): void
    {
        [$company, $admin, , $personal, $session] = $this->setUpCompany();

        $movement = app(\App\Services\CashSessionService::class)->registerExpense($session, $admin->id, 'staff_payment', $personal->id, 40, 'Adelanto');
        $this->assertSame('staff_payment', $movement->category);
        $expense = Expense::withoutGlobalScopes()->where('cash_movement_id', $movement->id)->first();
        $this->assertNotNull($expense);
        $this->assertSame('PAGO A PERSONAL', $expense->expenseType->name);
        $this->assertSame($personal->id, $expense->personal_id);
    }

    public function test_without_finance_plan_accounts_are_blocked_but_cash_expenses_work(): void
    {
        [$company, $admin, , , $session] = $this->setUpCompany(['pawn', 'mobile_app']);
        $this->actingInCompany($admin, $company)->get(route('finance.accounts.index'))->assertForbidden();
        $this->actingInCompany($admin, $company)->get(route('finance.expenses.index'))->assertOk()->assertDontSee('Proveedores');

        $headers = $this->apiHeaders($admin, $company);
        $this->assertSame(['cash'], collect($this->getJson('/api/v1/finance/options?group=general', $headers)->json('sources'))->pluck('key')->all());
    }

    public function test_companies_do_not_see_each_others_finance(): void
    {
        [$a, $adminA] = $this->setUpCompany();
        [$b] = $this->setUpCompany();
        $bankB = $this->account($b, 'BANCO B', 100);

        $this->actingInCompany($adminA, $a)->get(route('finance.accounts.show', $bankB))->assertNotFound();
        $this->getJson("/api/v1/finance/accounts/{$bankB->id}/movements", $this->apiHeaders($adminA, $a))->assertNotFound();
    }
}
