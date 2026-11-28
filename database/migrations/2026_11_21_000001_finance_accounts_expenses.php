<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Módulo FINANZAS: cuentas (tesorería), su historial, proveedores y gastos.
 *  - finance_accounts / finance_movements: saldo + extracto (solo los escribe App\Services\Finance\Treasury).
 *  - expense_types pasa a ser la "categoría de gasto": a quién se paga (payee) y si es servicio básico (recurring).
 *  - suppliers: proveedores.
 *  - expenses: cada gasto (G-000001 por sucursal), sale de una CUENTA o de la CAJA.
 *  - Los gastos de caja que ya existían se copian a expenses (historial completo).
 *  - Permisos accounts.*, account-movements.*, expenses.*, expense-categories.*, suppliers.* y módulo de plan "finance".
 * Producción: database/prod-scripts/006_finance_accounts_expenses.sql
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('finance_accounts')) {
            Schema::create('finance_accounts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->string('name', 100);
                $table->string('type', 20)->default('banco');          // capital, caja_chica, banco, billetera, otro
                $table->string('bank_name', 100)->nullable();
                $table->string('account_number', 60)->nullable();
                $table->decimal('opening_balance', 15, 2)->default(0);
                $table->decimal('balance', 15, 2)->default(0);
                $table->string('notes', 500)->nullable();
                $table->boolean('active')->default(true);
                $table->timestamps();
                $table->softDeletes();
                $table->index(['company_id', 'active']);
            });
        }

        if (!Schema::hasTable('finance_movements')) {
            Schema::create('finance_movements', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $table->foreignId('finance_account_id')->constrained('finance_accounts')->cascadeOnDelete();
                $table->enum('type', ['income', 'expense']);
                $table->string('origin', 20)->default('manual');        // manual, opening, transfer, expense, cancellation
                $table->string('concept', 255);
                $table->decimal('amount', 15, 2);
                $table->decimal('balance_after', 15, 2);
                $table->date('occurred_on');
                $table->string('reference', 100)->nullable();
                $table->unsignedBigInteger('transfer_movement_id')->nullable();   // la otra pata de una transferencia
                $table->unsignedBigInteger('cancels_movement_id')->nullable();    // el movimiento que este anula
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('cancelled_at')->nullable();
                $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['finance_account_id', 'occurred_on']);
            });
        }

        // Categoría de gasto: a quién se paga y si es servicio básico (mensual / anual).
        DB::statement("ALTER TABLE expense_types MODIFY category VARCHAR(30) NOT NULL DEFAULT 'operating_expense'");
        Schema::table('expense_types', function (Blueprint $table) {
            if (!Schema::hasColumn('expense_types', 'payee')) {
                $table->string('payee', 10)->default('none')->after('category');      // none, supplier, staff
            }
            if (!Schema::hasColumn('expense_types', 'recurring')) {
                $table->boolean('recurring')->default(false)->after('payee');
            }
            if (!Schema::hasColumn('expense_types', 'frequency')) {
                $table->string('frequency', 10)->nullable()->after('recurring');        // monthly, yearly
            }
        });
        DB::table('expense_types')->where('category', 'service_expense')->where('recurring', false)
            ->update(['recurring' => true, 'frequency' => 'monthly']);

        if (!Schema::hasTable('suppliers')) {
            Schema::create('suppliers', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $table->string('name', 150);
                $table->string('tax_id', 30)->nullable();
                $table->string('contact_name', 100)->nullable();
                $table->string('phone', 30)->nullable();
                $table->string('email', 150)->nullable();
                $table->string('address', 255)->nullable();
                $table->string('notes', 500)->nullable();
                $table->boolean('active')->default(true);
                $table->timestamps();
                $table->softDeletes();
                $table->index(['company_id', 'name']);
            });
        }

        if (!Schema::hasTable('expenses')) {
            Schema::create('expenses', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->unsignedInteger('sequence');
                $table->string('number', 20);                                    // G-000001 (por sucursal)
                $table->foreignId('expense_type_id')->constrained('expense_types')->restrictOnDelete();
                $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
                $table->foreignId('personal_id')->nullable()->constrained('personals')->nullOnDelete();
                $table->string('description', 255);
                $table->decimal('amount', 15, 2);
                $table->date('spent_on');
                $table->string('reference', 100)->nullable();
                $table->string('notes', 500)->nullable();
                $table->enum('source', ['account', 'cash']);
                $table->foreignId('finance_account_id')->nullable()->constrained('finance_accounts')->nullOnDelete();
                $table->foreignId('finance_movement_id')->nullable()->constrained('finance_movements')->nullOnDelete();
                $table->foreignId('cash_register_session_id')->nullable()->constrained('cash_register_sessions')->nullOnDelete();
                $table->foreignId('cash_movement_id')->nullable()->constrained('cash_movements')->nullOnDelete();
                $table->enum('status', ['registered', 'cancelled'])->default('registered');
                $table->timestamp('cancelled_at')->nullable();
                $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('cancel_reason', 255)->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['company_id', 'spent_on']);
                $table->index(['company_id', 'branch_id', 'sequence']);
            });
        }

        // Categorías nuevas (Pago a proveedores / Pago a personal) y servicios básicos marcados.
        foreach (DB::table('companies')->pluck('id') as $companyId) {
            \App\Support\CompanyDefaults::seedExpenseTypes((int) $companyId);
        }

        $this->backfillCashExpenses();
        $this->permissionsAndPlans();
    }

    /** Copia a "expenses" los gastos de caja registrados antes de este módulo. */
    private function backfillCashExpenses(): void
    {
        $rows = DB::table('cash_movements as m')
            ->join('cash_registers as r', 'r.id', '=', 'm.cash_register_id')
            ->leftJoin('expenses as e', 'e.cash_movement_id', '=', 'm.id')
            ->whereNull('e.id')
            ->where('m.type', 'expense')
            ->whereIn('m.category', ['service_expense', 'staff_payment', 'operating_expense'])
            ->orderBy('m.movement_date')->orderBy('m.id')
            ->get(['m.*', 'r.branch_id']);

        $next = [];
        foreach ($rows as $m) {
            $typeId = $m->expense_type_id ?: DB::table('expense_types')->where('company_id', $m->company_id)
                ->where('name', $m->category === 'staff_payment' ? 'PAGO A PERSONAL' : 'OTROS GASTOS')->value('id');
            if (!$typeId) {
                continue;
            }
            $key = $m->company_id . ':' . ($m->branch_id ?? 0);
            $next[$key] ??= (int) DB::table('expenses')->where('company_id', $m->company_id)
                ->where('branch_id', $m->branch_id)->max('sequence');
            $seq = ++$next[$key];

            DB::table('expenses')->insert([
                'company_id' => $m->company_id,
                'branch_id' => $m->branch_id,
                'sequence' => $seq,
                'number' => 'G-' . str_pad((string) $seq, 6, '0', STR_PAD_LEFT),
                'expense_type_id' => $typeId,
                'personal_id' => $m->reference_type === 'App\\Models\\Personal' ? $m->reference_id : null,
                'description' => mb_substr((string) ($m->description ?: 'Gasto de caja'), 0, 255),
                'amount' => $m->amount,
                'spent_on' => substr((string) $m->movement_date, 0, 10),
                'source' => 'cash',
                'cash_register_session_id' => $m->cash_register_session_id,
                'cash_movement_id' => $m->id,
                'status' => 'registered',
                'created_by' => $m->user_id,
                'created_at' => $m->created_at,
                'updated_at' => $m->updated_at,
            ]);
        }
    }

    private function permissionsAndPlans(): void
    {
        $now = now();
        $permissions = [
            'accounts.view' => 'Ver cuentas', 'accounts.create' => 'Crear cuentas',
            'accounts.edit' => 'Editar cuentas', 'accounts.delete' => 'Eliminar cuentas',
            'account-movements.create' => 'Registrar ingresos, egresos y transferencias en cuentas',
            'account-movements.delete' => 'Anular movimientos de cuentas',
            'expenses.view' => 'Ver gastos', 'expenses.create' => 'Registrar gastos', 'expenses.delete' => 'Anular gastos',
            'expense-categories.view' => 'Ver categorías de gasto', 'expense-categories.create' => 'Crear categorías de gasto',
            'expense-categories.edit' => 'Editar categorías de gasto', 'expense-categories.delete' => 'Eliminar categorías de gasto',
            'suppliers.view' => 'Ver proveedores', 'suppliers.create' => 'Crear proveedores',
            'suppliers.edit' => 'Editar proveedores', 'suppliers.delete' => 'Eliminar proveedores',
        ];
        foreach ($permissions as $slug => $name) {
            if (!DB::table('permissions')->where('slug', $slug)->exists()) {
                DB::table('permissions')->insert([
                    'slug' => $slug, 'name' => $name, 'module' => strtok($slug, '.'),
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }

        // Quien administra cajas recibe todo Finanzas; quien registra gastos de caja, ver y registrar gastos.
        $grant = function (string $fromSlug, array $slugs) {
            DB::statement("
                INSERT IGNORE INTO role_permission (role_id, permission_id)
                SELECT rp.role_id, np.id
                FROM role_permission rp
                JOIN permissions p ON p.id = rp.permission_id AND p.slug = ?
                JOIN permissions np ON np.slug IN (" . implode(',', array_fill(0, count($slugs), '?')) . ')
            ', array_merge([$fromSlug], $slugs));
        };
        $grant('cash-registers.edit', array_keys($permissions));
        $grant('cash-registers.expense', ['expenses.view', 'expenses.create']);

        // Módulo de plan "finance" (cuentas y proveedores) en Pro y Empresa.
        foreach (DB::table('plans')->whereIn('slug', ['pro', 'empresa'])->get() as $plan) {
            $features = json_decode($plan->features ?? '[]', true) ?: [];
            if (!in_array('finance', $features, true)) {
                $features[] = 'finance';
                DB::table('plans')->where('id', $plan->id)->update(['features' => json_encode($features), 'updated_at' => $now]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('suppliers');
        Schema::dropIfExists('finance_movements');
        Schema::dropIfExists('finance_accounts');
        Schema::table('expense_types', function (Blueprint $table) {
            foreach (['payee', 'recurring', 'frequency'] as $col) {
                if (Schema::hasColumn('expense_types', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
        DB::table('permissions')->whereIn('module', ['accounts', 'account-movements', 'expenses', 'expense-categories', 'suppliers'])->delete();
    }
};
