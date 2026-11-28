<?php

namespace App\Services\Notifications;

use App\Models\Company;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\NotificationLog;
use App\Support\Currency;
use App\Support\Tenancy;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Recordatorios de pago a los CLIENTES por WhatsApp.
 *  - due_tomorrow: la cuota (o el interés del empeño) vence mañana.
 *  - due_today:    vence hoy.
 *  - overdue:      está atrasado (se repite cada N días, no todos los días).
 * Un aviso por préstamo y tipo por día (notification_logs evita duplicados).
 */
class PaymentReminderService
{
    public function __construct(private WhatsAppService $whatsapp, private Tenancy $tenancy)
    {
    }

    /**
     * Recordatorios pendientes de la empresa (sin enviar).
     *
     * @return Collection<int, array{type: string, loan: Loan, amount: float, date: Carbon, reference: string}>
     */
    public function pending(Company $company): Collection
    {
        $s = $this->whatsapp->settings($company);
        $today = today();
        $tomorrow = today()->addDay();

        return $this->tenancy->runAs($company->id, function () use ($s, $today, $tomorrow) {
            $loans = Loan::whereIn('status', Loan::OPEN_STATUSES)
                ->whereHas('client', fn ($q) => $q->whereNotNull('phone')->where('phone', '!=', ''))
                ->with(['client:id,name,phone', 'installments', 'interestPayments'])
                ->get();

            $items = collect();
            foreach ($loans as $loan) {
                [$tomorrowAmount, $todayAmount, $overdueAmount, $oldestOverdue] = $this->amounts($loan, $today, $tomorrow);

                if ($s['remind_due_tomorrow'] && $tomorrowAmount > 0) {
                    $items->push(['type' => 'due_tomorrow', 'loan' => $loan, 'amount' => $tomorrowAmount, 'date' => $tomorrow]);
                }
                if ($s['remind_due_today'] && $todayAmount > 0) {
                    $items->push(['type' => 'due_today', 'loan' => $loan, 'amount' => $todayAmount, 'date' => $today]);
                }
                if ($s['remind_overdue'] && $overdueAmount > 0) {
                    $items->push(['type' => 'overdue', 'loan' => $loan, 'amount' => $overdueAmount, 'date' => $oldestOverdue]);
                }
            }

            return $items->map(fn ($i) => $i + ['reference' => 'loan:' . $i['loan']->id])
                ->reject(fn ($i) => $this->alreadySent($i, (int) $s['overdue_every_days']))
                ->values();
        });
    }

    /**
     * Envía los recordatorios pendientes. Devuelve [enviados, fallidos].
     *
     * @return array{0: int, 1: int}
     */
    public function send(Company $company, bool $dryRun = false): array
    {
        if (!$this->whatsapp->isConfigured($company)) {
            return [0, 0];
        }

        $s = $this->whatsapp->settings($company);
        $sent = $failed = 0;

        foreach ($this->pending($company) as $item) {
            $loan = $item['loan'];
            $params = [
                $loan->client->name,
                Currency::format($item['amount'], $company),
                $item['date']->format('d/m/Y'),
                $company->name,
            ];
            $template = $item['type'] === 'overdue' ? $s['template_overdue'] : $s['template_due'];

            if ($dryRun) {
                $sent++;
                continue;
            }

            $result = $this->whatsapp->sendTemplate($company, (string) $loan->client->phone, $template, $params);
            $result['ok'] ? $sent++ : $failed++;

            NotificationLog::forCompany($company->id)->updateOrCreate(
                ['company_id' => $company->id, 'channel' => 'whatsapp', 'type' => $item['type'],
                    'reference' => $item['reference'], 'sent_on' => today()->toDateString()],
                [
                    'client_id' => $loan->client_id,
                    'loan_id' => $loan->id,
                    'phone' => $this->whatsapp->normalizePhone($loan->client->phone, (string) $s['country_code']),
                    'message' => $this->preview($item['type'], $params),
                    'status' => $result['ok'] ? 'sent' : 'failed',
                    'provider_id' => $result['id'],
                    'error' => $result['error'],
                ],
            );
        }

        return [$sent, $failed];
    }

    /** Texto del mensaje (igual a la plantilla sugerida) para el registro y el botón manual. */
    public function preview(string $type, array $params): string
    {
        [$client, $amount, $date, $company] = $params + ['', '', '', ''];

        return match ($type) {
            'overdue' => "Hola {$client}, tu pago de {$amount} con {$company} está atrasado desde el {$date}. Ponte al día para evitar más recargos. ¡Gracias!",
            default => "Hola {$client}, te recordamos que tu pago de {$amount} con {$company} vence el {$date}. ¡Gracias por tu puntualidad!",
        };
    }

    /** Mensaje listo para el botón "Enviar por WhatsApp" (wa.me) de un préstamo. */
    public function manualMessage(Loan $loan, Company $company): ?string
    {
        [$tomorrow, $today, $overdue, $oldest] = $this->amounts($loan, today(), today()->addDay());
        $params = fn ($amount, Carbon $date) => [$loan->client?->name ?? '', Currency::format($amount, $company), $date->format('d/m/Y'), $company->name];

        return match (true) {
            $overdue > 0 => $this->preview('overdue', $params($overdue, $oldest)),
            $today > 0 => $this->preview('due_today', $params($today, today())),
            $tomorrow > 0 => $this->preview('due_tomorrow', $params($tomorrow, today()->addDay())),
            default => null,
        };
    }

    /** @return array{0: float, 1: float, 2: float, 3: Carbon} mañana, hoy, atrasado, fecha más antigua atrasada */
    private function amounts(Loan $loan, Carbon $today, Carbon $tomorrow): array
    {
        $tomorrowAmount = $todayAmount = $overdueAmount = 0.0;
        $oldest = $today->copy();

        if ($loan->isInstallment()) {
            foreach ($loan->installments->where('status', '!=', LoanInstallment::STATUS_PAID) as $i) {
                $due = $i->due_date;
                if ($due->isSameDay($tomorrow)) {
                    $tomorrowAmount += $i->pendingTotal();
                } elseif ($due->isSameDay($today)) {
                    $todayAmount += $i->pendingTotal();
                } elseif ($due->lt($today)) {
                    $overdueAmount += $i->pendingTotal();
                    $oldest = $due->lt($oldest) ? $due->copy() : $oldest;
                }
            }
        } else {
            // Empeño: el interés del periodo vence al terminar el periodo.
            foreach ($loan->interestPayments->where('status', '!=', 'paid') as $p) {
                if (!$p->period_end) {
                    continue;
                }
                $due = Carbon::parse($p->period_end);
                $pending = max(0, (float) $p->interest_amount - (float) $p->paid_amount);
                if ($due->isSameDay($tomorrow)) {
                    $tomorrowAmount += $pending;
                } elseif ($due->isSameDay($today)) {
                    $todayAmount += $pending;
                } elseif ($due->lt($today)) {
                    $overdueAmount += $pending;
                    $oldest = $due->lt($oldest) ? $due->copy() : $oldest;
                }
            }
        }

        return [round($tomorrowAmount, 2), round($todayAmount, 2), round($overdueAmount, 2), $oldest];
    }

    private function alreadySent(array $item, int $overdueEveryDays): bool
    {
        $since = $item['type'] === 'overdue' ? today()->subDays(max(1, $overdueEveryDays) - 1) : today();

        return NotificationLog::where('type', $item['type'])
            ->where('reference', $item['reference'])
            ->where('status', 'sent')
            ->whereDate('sent_on', '>=', $since)
            ->exists();
    }
}
