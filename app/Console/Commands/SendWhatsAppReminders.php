<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Services\Notifications\PaymentReminderService;
use App\Services\Notifications\WhatsAppService;
use Illuminate\Console\Command;

/**
 * Recordatorios de pago por WhatsApp a los CLIENTES de cada empresa que:
 * tenga el módulo "notifications" en su plan, la suscripción vigente y WhatsApp configurado.
 */
class SendWhatsAppReminders extends Command
{
    protected $signature = 'reminders:whatsapp {--dry-run : Solo contar, sin enviar}';

    protected $description = 'Envía recordatorios de pago por WhatsApp (vence mañana, vence hoy, atrasado).';

    public function handle(PaymentReminderService $reminders, WhatsAppService $whatsapp): int
    {
        $totalSent = $totalFailed = 0;

        $companies = Company::where('active', true)->with('subscription.plan')->get()
            ->filter(fn (Company $c) => $c->subscriptionAllowsWrite() && $c->planAllows('notifications'));

        foreach ($companies as $company) {
            if (!$whatsapp->isConfigured($company)) {
                if ($this->option('dry-run')) {
                    $this->line("  {$company->name}: WhatsApp sin configurar (pendientes: " . $reminders->pending($company)->count() . ')');
                }
                continue;
            }

            [$sent, $failed] = $reminders->send($company, (bool) $this->option('dry-run'));
            $totalSent += $sent;
            $totalFailed += $failed;
            $this->line("  {$company->name}: enviados {$sent}, fallidos {$failed}");
        }

        $this->info("WhatsApp · enviados: {$totalSent} · fallidos: {$totalFailed}");

        return self::SUCCESS;
    }
}
