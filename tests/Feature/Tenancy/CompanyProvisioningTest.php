<?php

namespace Tests\Feature\Tenancy;

use App\Models\Branch;
use App\Models\Cargo;
use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\CashRegisterSession;
use App\Models\Company;
use App\Models\CreditCategory;
use App\Models\ExpenseType;
use App\Models\Personal;
use App\Models\User;
use App\Services\CashSessionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class CompanyProvisioningTest extends TestCase
{
    use RefreshDatabase, BuildsTenants;

    private function createCompanyAsSuperAdmin(array $features = ['pawn', 'installments', 'mobile_app']): Company
    {
        $this->role('admin', ['users.view']);
        $plan = $this->plan($features);

        $this->actingAs($this->superAdmin())->post(route('companies.store'), [
            'name' => 'Casa de Empeño Demo',
            'currency_symbol' => 'Bs',
            'plan_id' => $plan->id,
            'subscription_status' => 'trial',
            'admin_name' => 'admindemo',
            'admin_email' => 'admin@demo.test',
            'admin_password' => 'secret-123',
        ])->assertRedirect();

        return Company::where('name', 'Casa de Empeño Demo')->firstOrFail();
    }

    public function test_new_company_gets_branch_cash_register_and_admin_personal(): void
    {
        $company = $this->createCompanyAsSuperAdmin();
        $admin = User::where('name', 'admindemo')->firstOrFail();

        $branch = Branch::forCompany($company->id)->first();
        $this->assertNotNull($branch);
        $cargo = Cargo::forCompany($company->id)->where('name', 'ADMINISTRADOR')->first();
        $this->assertTrue($cargo->is_manager);

        $personal = Personal::forCompany($company->id)->where('user_id', $admin->id)->first();
        $this->assertNotNull($personal);
        $this->assertTrue($personal->isManager());
        $this->assertTrue(CashRegister::forCompany($company->id)->where('assigned_personal_id', $personal->id)->exists());
    }

    public function test_new_company_gets_expense_types_and_example_categories(): void
    {
        $company = $this->createCompanyAsSuperAdmin();

        $names = ExpenseType::forCompany($company->id)->pluck('name');
        foreach (['LUZ', 'AGUA', 'ALQUILER'] as $expected) {
            $this->assertContains($expected, $names);
        }

        $jewelry = CreditCategory::forCompany($company->id)->where('slug', 'joyas')->first();
        $this->assertSame(CreditCategory::CATEGORIA_JOYAS, CreditCategory::layoutFor($jewelry->id));
        $this->assertTrue($jewelry->rules()->exists());

        $daily = CreditCategory::forCompany($company->id)->where('slug', 'prestamo-diario')->first();
        $this->assertSame('installment', $daily->rules()->first()->loan_kind);
    }

    public function test_plan_without_installments_does_not_seed_installment_products(): void
    {
        $company = $this->createCompanyAsSuperAdmin(['pawn', 'mobile_app']);

        $this->assertFalse(CreditCategory::forCompany($company->id)->where('slug', 'prestamo-diario')->exists());
        $this->assertTrue(CreditCategory::forCompany($company->id)->where('slug', 'joyas')->exists());
    }

    public function test_expense_with_company_type_records_its_name_and_group(): void
    {
        $company = $this->createCompanyAsSuperAdmin();
        $admin = User::where('name', 'admindemo')->firstOrFail();
        $register = CashRegister::forCompany($company->id)->first();
        $session = CashRegisterSession::create([
            'cash_register_id' => $register->id, 'opened_by' => $admin->id, 'opening_amount' => 500, 'opened_at' => now(),
        ]);
        $luz = ExpenseType::forCompany($company->id)->where('name', 'LUZ')->first();

        $service = app(CashSessionService::class);
        $this->assertContains('type:' . $luz->id, $service->expenseOptions($company->id)->pluck('key'));

        $movement = $service->registerExpense($session, $admin->id, 'type:' . $luz->id, null, 120, 'Factura de octubre');

        $this->assertSame('service_expense', $movement->category);
        $this->assertSame($luz->id, (int) $movement->expense_type_id);
        $this->assertStringStartsWith('LUZ', $movement->description);
        $this->assertSame(1, CashMovement::forCompany($company->id)->where('type', 'expense')->count());
    }
}
