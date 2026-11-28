<?php

namespace Tests\Feature\Settings;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class MyCompanyTest extends TestCase
{
    use RefreshDatabase, BuildsTenants;

    public function test_admin_sees_plan_and_updates_company_data(): void
    {
        Storage::fake('public');
        $company = $this->company($this->plan(['pawn', 'finance']));
        $admin = $this->member($company, $this->role('mc-admin', ['my-company.edit']));

        $this->actingInCompany($admin, $company)->get(route('my-company.edit', ['tab' => 'plan']))
            ->assertOk()->assertSee('Mi plan')->assertSee('Uso y límites');

        $this->actingInCompany($admin, $company)->put(route('my-company.update'), [
            'name' => 'CASA DE EMPEÑO SOL', 'ruc' => '1234567', 'currency_symbol' => 'Bs',
            'max_interest_rate' => 12.5, 'interest_next_day' => 1,
            'logo' => UploadedFile::fake()->image('logo.png', 200, 200),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $company->refresh();
        $this->assertSame('CASA DE EMPEÑO SOL', $company->name);
        $this->assertEquals(12.5, $company->max_interest_rate);
        $this->assertTrue($company->interest_next_day);
        Storage::disk('public')->assertExists($company->logo);

        // Quitar el logo: vuelve el de Kredia.
        $old = $company->logo;
        $this->actingInCompany($admin, $company)->put(route('my-company.update'), [
            'name' => 'CASA DE EMPEÑO SOL', 'currency_symbol' => 'Bs', 'remove_logo' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertNull($company->fresh()->logo);
        Storage::disk('public')->assertMissing($old);
    }

    public function test_user_without_permission_cannot_edit_company(): void
    {
        $company = $this->company();
        $cashier = $this->member($company, $this->role('mc-cashier', ['clients.view']));

        $this->actingInCompany($cashier, $company)->get(route('my-company.edit'))->assertForbidden();
        $this->actingInCompany($cashier, $company)->put(route('my-company.update'), ['name' => 'X', 'currency_symbol' => 'Bs'])->assertForbidden();
    }

    public function test_capital_module_is_gone(): void
    {
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('capital.index'));
        $this->assertArrayNotHasKey('capital', \App\Models\Plan::MODULES);
    }
}
