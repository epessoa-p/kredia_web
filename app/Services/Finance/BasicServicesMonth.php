<?php

namespace App\Services\Finance;

use App\Models\Expense;
use App\Models\ExpenseType;
use Carbon\Carbon;

/**
 * Control del mes de los SERVICIOS BÁSICOS (luz, agua, alquiler…):
 *  - Mensual: pagado si hubo un gasto (no anulado) dentro del mes.
 *  - Anual:   pagado si hubo uno en los 12 meses que terminan ese mes; "vuelve el {último + 1 año}".
 */
class BasicServicesMonth
{
    public function for(int $companyId, Carbon $month): array
    {
        $start = $month->copy()->startOfMonth();
        $end = $month->copy()->endOfMonth();

        $services = ExpenseType::forCompany($companyId)->where('recurring', true)->where('active', true)
            ->orderBy('sort_order')->orderBy('name')->get();

        $rows = $services->map(function (ExpenseType $s) use ($companyId, $start, $end) {
            $base = fn () => Expense::forCompany($companyId)->registered()->where('expense_type_id', $s->id);
            $yearly = $s->frequency === 'yearly';
            $from = $yearly ? $start->copy()->subMonths(11) : $start;

            $paidAmount = (float) $base()->whereBetween('spent_on', [$from->toDateString(), $end->toDateString()])->sum('amount');
            $lastInWindow = $base()->whereBetween('spent_on', [$from->toDateString(), $end->toDateString()])->orderByDesc('spent_on')->first();
            $last = $base()->where('spent_on', '<=', $end->toDateString())->orderByDesc('spent_on')->orderByDesc('id')->first();

            return [
                'id' => $s->id,
                'name' => $s->name,
                'frequency' => $s->frequency ?? 'monthly',
                'frequency_label' => $s->frequency_label,
                'paid' => (bool) $lastInWindow,
                'paid_amount' => round($paidAmount, 2),
                'last_amount' => $last ? (float) $last->amount : null,
                'last_paid_on' => $last?->spent_on?->toDateString(),
                'returns_on' => $yearly && $lastInWindow ? $lastInWindow->spent_on->copy()->addYear()->toDateString() : null,
            ];
        })->values();

        return [
            'month' => $start->format('Y-m'),
            'label' => ucfirst(ExpenseRegistrar::MONTHS[$start->month]) . ' ' . $start->year,
            'prev' => $start->copy()->subMonth()->format('Y-m'),
            'next' => $start->copy()->addMonth()->format('Y-m'),
            'is_current' => $start->isSameMonth(today()),
            'paid_count' => $rows->where('paid', true)->count(),
            'pending_count' => $rows->where('paid', false)->count(),
            'paid_total' => round($rows->sum('paid_amount'), 2),
            'services' => $rows->all(),
        ];
    }
}
