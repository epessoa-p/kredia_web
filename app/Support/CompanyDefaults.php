<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\Cargo;
use App\Models\CashRegister;
use App\Models\ClientTag;
use App\Models\Company;
use App\Models\CreditCategory;
use App\Models\CreditCategoryRule;
use App\Models\ExpenseType;
use App\Models\Personal;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Datos iniciales de una empresa nueva, para que pueda operar desde el primer día:
 * almacén, sucursal, cargo "Administrador" (gerente), su personal y su caja,
 * tipos de gasto, categorías de crédito de ejemplo (según los módulos del plan) y etiquetas de cliente.
 *
 * Todo es idempotente: si ya existe, no se duplica. Se puede editar o borrar después.
 */
final class CompanyDefaults
{
    /**
     * Categorías de gasto por defecto: nombre => [grupo del movimiento de caja, ícono, a quién se paga, periodicidad].
     * payee: none | supplier | staff. Periodicidad (monthly | yearly) = servicio básico; null = gasto general.
     */
    public const EXPENSE_TYPES = [
        'LUZ' => ['service_expense', 'bi-lightning-charge', 'none', 'monthly'],
        'AGUA' => ['service_expense', 'bi-droplet', 'none', 'monthly'],
        'ALQUILER' => ['service_expense', 'bi-house', 'none', 'monthly'],
        'INTERNET' => ['service_expense', 'bi-wifi', 'none', 'monthly'],
        'TELÉFONO / CRÉDITO CELULAR' => ['service_expense', 'bi-phone', 'none', 'monthly'],
        'GAS' => ['service_expense', 'bi-fire', 'none', 'monthly'],
        'LIMPIEZA' => ['operating_expense', 'bi-stars', 'none', null],
        'MATERIAL DE ESCRITORIO' => ['operating_expense', 'bi-pencil', 'none', null],
        'TRANSPORTE / COMBUSTIBLE' => ['operating_expense', 'bi-fuel-pump', 'none', null],
        'IMPUESTOS Y PATENTES' => ['operating_expense', 'bi-bank', 'none', null],
        'MANTENIMIENTO Y REPARACIONES' => ['operating_expense', 'bi-tools', 'none', null],
        'PUBLICIDAD' => ['operating_expense', 'bi-megaphone', 'none', null],
        'OTROS GASTOS' => ['operating_expense', 'bi-three-dots', 'none', null],
        'PAGO A PROVEEDORES' => ['operating_expense', 'bi-truck', 'supplier', null],
        'PAGO A PERSONAL' => ['staff_payment', 'bi-person-badge', 'staff', null],
    ];

    /** Categorías de EMPEÑO de ejemplo: nombre => [form_type, ícono, color, interés % mensual, plazo meses, gracia días, multa %]. */
    public const PAWN_CATEGORIES = [
        'JOYAS' => ['jewelry', 'bi-gem', '#d9b646', 10, 3, 10, 10],
        'VEHÍCULOS' => ['vehicle', 'bi-truck', '#4f46e5', 8, 6, 10, 10],
        'CELULARES' => ['article', 'bi-phone', '#0891b2', 15, 2, 5, 10],
        'ELECTRODOMÉSTICOS' => ['article', 'bi-plug', '#ea580c', 12, 3, 5, 10],
        'COMPUTADORAS' => ['article', 'bi-laptop', '#3b82f6', 12, 3, 5, 10],
        'HERRAMIENTAS' => ['article', 'bi-tools', '#475569', 12, 3, 5, 10],
    ];

    /** Productos en CUOTAS de ejemplo: nombre => [frecuencia, cálculo, interés % mensual, plazo meses, color]. */
    public const INSTALLMENT_CATEGORIES = [
        'PRÉSTAMO DIARIO' => ['daily', 'flat', 20, 1, '#db2777'],
        'PRÉSTAMO SEMANAL' => ['weekly', 'flat', 15, 3, '#7c3aed'],
        'PRÉSTAMO MENSUAL' => ['monthly', 'french', 5, 12, '#059669'],
    ];

    public const CLIENT_TAGS = [
        'PUNTUAL' => '#16a34a',
        'NUEVO' => '#2563eb',
        'RIESGOSO' => '#dc2626',
    ];

    /**
     * Prepara una empresa recién creada. $admin es su usuario administrador (puede ser null).
     */
    public static function provision(Company $company, ?User $admin = null): void
    {
        app(Tenancy::class)->runAs($company->id, function () use ($company, $admin) {
            DB::transaction(function () use ($company, $admin) {
                $warehouse = Warehouse::withoutGlobalScopes()->firstOrCreate(
                    ['company_id' => $company->id, 'name' => 'ALMACÉN PRINCIPAL'],
                    ['code' => 'ALM-' . $company->id . '-' . Str::upper(Str::random(4)), 'active' => true],
                );

                $branch = Branch::withoutGlobalScopes()->firstOrCreate(
                    ['company_id' => $company->id, 'name' => 'CASA MATRIZ'],
                    ['warehouse_id' => $warehouse->id, 'active' => true, 'color' => '#2563eb'],
                );

                if ($admin) {
                    self::provisionAdmin($company, $admin, $branch);
                }

                self::seedExpenseTypes($company->id);
                self::seedCreditCategories($company);

                foreach (self::CLIENT_TAGS as $name => $color) {
                    ClientTag::withoutGlobalScopes()->firstOrCreate(['company_id' => $company->id, 'name' => $name], ['color' => $color]);
                }
            });
        });
    }

    /** Cargo "ADMINISTRADOR" (gerente), personal del administrador y su caja principal. */
    private static function provisionAdmin(Company $company, User $admin, Branch $branch): void
    {
        $adminRole = Role::whereNull('company_id')->where('slug', 'admin')->first();
        if (!$adminRole) {
            return;
        }

        $cargo = Cargo::withoutGlobalScopes()->firstOrCreate(
            ['company_id' => $company->id, 'name' => 'ADMINISTRADOR'],
            ['role_id' => $adminRole->id, 'is_manager' => true, 'active' => true,
                'description' => 'Administra la empresa: todas las sucursales y cajas.'],
        );

        // personals.user_id es único: si el usuario ya tiene personal (en otra empresa), no se crea otro.
        $personal = Personal::withoutGlobalScopes()->where('user_id', $admin->id)->first()
            ?? Personal::withoutGlobalScopes()->create([
                'company_id' => $company->id,
                'branch_id' => $branch->id,
                'cargo_id' => $cargo->id,
                'user_id' => $admin->id,
                'full_name' => mb_strtoupper($admin->name),
                'email' => $admin->email,
                'active' => true,
            ]);

        if ((int) $personal->company_id === (int) $company->id) {
            CashRegister::withoutGlobalScopes()->firstOrCreate(
                ['company_id' => $company->id, 'name' => 'CAJA PRINCIPAL'],
                ['branch_id' => $branch->id, 'assigned_personal_id' => $personal->id, 'active' => true],
            );
        }
    }

    /** Categorías de gasto por defecto (Luz, Agua, Alquiler, Pago a personal…). Idempotente. */
    public static function seedExpenseTypes(int $companyId): void
    {
        // Antes de la migración de Finanzas la tabla aún no tiene payee / recurring / frequency.
        $extended = \Illuminate\Support\Facades\Schema::hasColumn('expense_types', 'payee');
        $order = 0;
        foreach (self::EXPENSE_TYPES as $name => [$category, $icon, $payee, $frequency]) {
            ++$order;
            if (!$extended && $payee !== 'none') {
                continue;
            }
            $values = ['category' => $category, 'icon' => $icon, 'active' => true, 'sort_order' => $order];
            if ($extended) {
                $values += ['payee' => $payee, 'recurring' => $frequency !== null, 'frequency' => $frequency];
            }
            ExpenseType::withoutGlobalScopes()->firstOrCreate(['company_id' => $companyId, 'name' => $name], $values);
        }
    }

    /** Categorías de ejemplo según los módulos del plan (empeño y/o cuotas). */
    private static function seedCreditCategories(Company $company): void
    {
        $company->loadMissing('subscription.plan');

        if ($company->planAllows('pawn')) {
            foreach (self::PAWN_CATEGORIES as $name => [$form, $icon, $color, $rate, $months, $grace, $penalty]) {
                $category = self::category($company, $name, $form, $icon, $color, $grace, $penalty);
                self::rule($company, $category, [
                    'loan_kind' => 'pawn',
                    'interest_rate' => $rate,
                    'interest_period' => 'monthly',
                    'term_months_limit' => $months,
                ]);
            }
        }

        if ($company->planAllows('installments')) {
            foreach (self::INSTALLMENT_CATEGORIES as $name => [$frequency, $method, $rate, $months, $color]) {
                $category = self::category($company, $name, 'article', 'bi-calendar2-week', $color, 1, 5);
                self::rule($company, $category, [
                    'loan_kind' => 'installment',
                    'payment_frequency' => $frequency,
                    'installment_method' => $method,
                    'skip_sundays' => $frequency === 'daily',
                    'interest_rate' => $rate,
                    'interest_period' => 'monthly',
                    'term_months_limit' => $months,
                ]);
            }
        }
    }

    private static function category(Company $company, string $name, string $form, string $icon, string $color, int $grace, float $penaltyRate): CreditCategory
    {
        return CreditCategory::withoutGlobalScopes()->firstOrCreate(
            ['company_id' => $company->id, 'slug' => Str::slug($name)],
            ['name' => $name, 'form_type' => $form, 'icon' => $icon, 'color' => $color, 'active' => true,
                'penalty_grace_days' => $grace, 'penalty_rate' => $penaltyRate, 'penalty_fixed_amount' => 0],
        );
    }

    private static function rule(Company $company, CreditCategory $category, array $data): void
    {
        if (CreditCategoryRule::withoutGlobalScopes()->where('credit_category_id', $category->id)->exists()) {
            return;
        }

        CreditCategoryRule::withoutGlobalScopes()->create($data + [
            'company_id' => $company->id,
            'credit_category_id' => $category->id,
            'name' => \App\Http\Controllers\Admin\CreditCategoryController::ruleName($data['interest_rate'], 'monthly', $data['term_months_limit']),
            'active' => true,
        ]);
    }
}
