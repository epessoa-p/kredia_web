<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Recordatorios de pago por WhatsApp (módulo de plan "notifications").
 *  - companies.whatsapp_settings: configuración de WhatsApp Cloud API de la empresa (CIFRADA).
 *  - notification_logs: cada recordatorio enviado (evita repetir el mismo aviso el mismo día).
 *  - permiso notifications.manage para configurarlo.
 * Producción: database/prod-scripts/005_whatsapp_notifications.sql
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('companies', 'whatsapp_settings')) {
            Schema::table('companies', function (Blueprint $table) {
                $table->text('whatsapp_settings')->nullable()->after('max_interest_rate');
            });
        }

        if (!Schema::hasTable('notification_logs')) {
            Schema::create('notification_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $table->foreignId('client_id')->nullable()->constrained('clients')->nullOnDelete();
                $table->foreignId('loan_id')->nullable()->constrained('loans')->nullOnDelete();
                $table->string('channel', 20)->default('whatsapp');
                $table->string('type', 30);                    // due_tomorrow, due_today, overdue, test
                $table->string('reference', 60)->nullable();   // installment:ID / interest:ID
                $table->string('phone', 30)->nullable();
                $table->text('message')->nullable();
                $table->enum('status', ['sent', 'failed', 'skipped'])->default('sent');
                $table->string('provider_id', 120)->nullable();
                $table->string('error', 500)->nullable();
                $table->date('sent_on');
                $table->timestamps();
                $table->unique(['company_id', 'channel', 'type', 'reference', 'sent_on'], 'notification_logs_once_per_day');
                $table->index(['company_id', 'sent_on']);
            });
        }

        $now = now();
        if (!DB::table('permissions')->where('slug', 'notifications.manage')->exists()) {
            DB::table('permissions')->insert([
                'slug' => 'notifications.manage', 'name' => 'Configurar recordatorios por WhatsApp',
                'module' => 'notifications', 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
        DB::statement("
            INSERT IGNORE INTO role_permission (role_id, permission_id)
            SELECT rp.role_id, (SELECT id FROM permissions WHERE slug = 'notifications.manage')
            FROM role_permission rp JOIN permissions p ON p.id = rp.permission_id WHERE p.slug = 'users.edit'
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_logs');
        if (Schema::hasColumn('companies', 'whatsapp_settings')) {
            Schema::table('companies', fn (Blueprint $t) => $t->dropColumn('whatsapp_settings'));
        }
    }
};
