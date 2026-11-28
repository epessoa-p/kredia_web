<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tipos de gasto POR EMPRESA (Luz, Agua, Alquiler…). Cada tipo pertenece a un grupo
 * (service_expense / operating_expense) que se guarda como categoría del movimiento de caja.
 * "Pago a personal" sigue siendo fijo (necesita elegir al personal).
 * Producción: database/prod-scripts/004_expense_types.sql
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('expense_types')) {
            Schema::create('expense_types', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $table->string('name', 100);
                $table->enum('category', ['service_expense', 'operating_expense'])->default('service_expense');
                $table->string('icon', 50)->nullable();
                $table->boolean('active')->default(true);
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->timestamps();
                $table->unique(['company_id', 'name']);
            });
        }

        if (!Schema::hasColumn('cash_movements', 'expense_type_id')) {
            Schema::table('cash_movements', function (Blueprint $table) {
                $table->foreignId('expense_type_id')->nullable()->after('category')
                    ->constrained('expense_types')->nullOnDelete();
            });
        }

        // Tipos por defecto para las empresas que ya existen.
        foreach (DB::table('companies')->pluck('id') as $companyId) {
            \App\Support\CompanyDefaults::seedExpenseTypes((int) $companyId);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('cash_movements', 'expense_type_id')) {
            Schema::table('cash_movements', fn (Blueprint $t) => $t->dropConstrainedForeignId('expense_type_id'));
        }
        Schema::dropIfExists('expense_types');
    }
};
