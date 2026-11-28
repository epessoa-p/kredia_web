<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Multiempresa: se quitan los IDs fijos de la primera empresa.
 *  - credit_categories.form_type: qué formulario de prenda usa la categoría (vehículo, joya, garrafa, artículo).
 *    Antes se decidía por id (1, 2, 3), así que en otras empresas nunca salía el formulario correcto.
 *  - cargos.is_manager: el cargo "gerente" (antes solo el cargo con id 1).
 * Producción: database/prod-scripts/004_expense_types_form_type_manager.sql
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('credit_categories', 'form_type')) {
            Schema::table('credit_categories', function (Blueprint $table) {
                $table->enum('form_type', ['vehicle', 'jewelry', 'gas', 'article'])->default('article')->after('slug');
            });
            // Equivalencia de los ids que antes estaban fijos en el código.
            DB::table('credit_categories')->where('id', 1)->update(['form_type' => 'vehicle']);
            DB::table('credit_categories')->where('id', 2)->update(['form_type' => 'jewelry']);
            DB::table('credit_categories')->where('id', 3)->update(['form_type' => 'gas']);
        }

        if (!Schema::hasColumn('cargos', 'is_manager')) {
            Schema::table('cargos', function (Blueprint $table) {
                $table->boolean('is_manager')->default(false)->after('name');
            });
            DB::table('cargos')->where('id', 1)->update(['is_manager' => true]);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('credit_categories', 'form_type')) {
            Schema::table('credit_categories', fn (Blueprint $t) => $t->dropColumn('form_type'));
        }
        if (Schema::hasColumn('cargos', 'is_manager')) {
            Schema::table('cargos', fn (Blueprint $t) => $t->dropColumn('is_manager'));
        }
    }
};
