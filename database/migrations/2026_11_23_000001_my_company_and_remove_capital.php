<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * - Permiso "my-company.edit" (menú Mi empresa) para quien administra usuarios.
 * - Se elimina el módulo CAPITAL (lo reemplaza Finanzas › Cuentas): los aportes y retiros
 *   existentes pasan a una cuenta "CAPITAL" (tipo capital) como movimientos, con su saldo;
 *   luego se borran la tabla company_capital_entries, los permisos capital.* y el módulo de los planes.
 * Producción: database/prod-scripts/007_my_company_remove_capital.sql
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        // ── Mi empresa ───────────────────────────────────────────────
        if (!DB::table('permissions')->where('slug', 'my-company.edit')->exists()) {
            DB::table('permissions')->insert([
                'slug' => 'my-company.edit', 'name' => 'Editar los datos y la configuración de mi empresa',
                'module' => 'my-company', 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
        DB::statement("
            INSERT IGNORE INTO role_permission (role_id, permission_id)
            SELECT rp.role_id, (SELECT id FROM permissions WHERE slug = 'my-company.edit')
            FROM role_permission rp JOIN permissions p ON p.id = rp.permission_id WHERE p.slug = 'users.edit'
        ");

        // ── Capital → cuenta CAPITAL ─────────────────────────────────
        if (Schema::hasTable('company_capital_entries')) {
            $entries = DB::table('company_capital_entries')->orderBy('company_id')->orderBy('entry_date')->orderBy('id')->get();

            foreach ($entries->groupBy('company_id') as $companyId => $rows) {
                $account = DB::table('finance_accounts')->where('company_id', $companyId)
                    ->where('name', 'CAPITAL')->whereNull('deleted_at')->first();
                $accountId = $account?->id ?? DB::table('finance_accounts')->insertGetId([
                    'company_id' => $companyId, 'name' => 'CAPITAL', 'type' => 'capital',
                    'opening_balance' => 0, 'balance' => 0, 'active' => true,
                    'notes' => 'Aportes y retiros del antiguo módulo Capital.',
                    'created_at' => $now, 'updated_at' => $now,
                ]);
                $balance = (float) ($account?->balance ?? 0);

                foreach ($rows as $e) {
                    $income = $e->type === 'input';
                    $balance = round($balance + ($income ? 1 : -1) * (float) $e->amount, 2);
                    DB::table('finance_movements')->insert([
                        'company_id' => $companyId,
                        'finance_account_id' => $accountId,
                        'type' => $income ? 'income' : 'expense',
                        'origin' => 'manual',
                        'concept' => mb_substr(($income ? 'Aporte de capital' : 'Retiro de capital') . ($e->description ? ' · ' . $e->description : ''), 0, 255),
                        'amount' => $e->amount,
                        'balance_after' => $balance,
                        'occurred_on' => $e->entry_date,
                        'created_by' => DB::table('users')->where('id', $e->user_id)->exists() ? $e->user_id : null,
                        'created_at' => $e->created_at ?? $now,
                        'updated_at' => $e->updated_at ?? $now,
                    ]);
                }
                DB::table('finance_accounts')->where('id', $accountId)->update(['balance' => $balance, 'updated_at' => $now]);
            }

            Schema::drop('company_capital_entries');
        }

        // Permisos capital.* (role_permission y user_permission se borran en cascada).
        DB::table('permissions')->where('module', 'capital')->delete();

        // Módulo "capital" fuera de los planes y de las suscripciones personalizadas (Finanzas lo reemplaza).
        foreach (DB::table('plans')->get() as $plan) {
            $features = json_decode($plan->features ?? '[]', true) ?: [];
            if (in_array('capital', $features, true)) {
                $features = array_values(array_unique(array_merge(array_diff($features, ['capital']), ['finance'])));
                DB::table('plans')->where('id', $plan->id)->update(['features' => json_encode($features), 'updated_at' => $now]);
            }
        }
        foreach (DB::table('subscriptions')->whereNotNull('features_override')->get() as $sub) {
            $features = json_decode($sub->features_override, true) ?: [];
            if (in_array('capital', $features, true)) {
                $features = array_values(array_unique(array_merge(array_diff($features, ['capital']), ['finance'])));
                DB::table('subscriptions')->where('id', $sub->id)->update(['features_override' => json_encode($features), 'updated_at' => $now]);
            }
        }
    }

    public function down(): void
    {
        DB::table('permissions')->where('slug', 'my-company.edit')->delete();
        // El módulo Capital no se restaura: su historial quedó en la cuenta CAPITAL.
    }
};
