<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Línea del extracto de una cuenta. Nunca se borra: se anula con un movimiento contrario. */
class FinanceMovement extends Model
{
    use Concerns\BelongsToCompany;

    public const ORIGINS = [
        'manual' => 'Manual',
        'opening' => 'Saldo inicial',
        'transfer' => 'Transferencia',
        'expense' => 'Gasto',
        'purchase' => 'Compra',
        'cancellation' => 'Anulación',
    ];

    /** Orígenes que se anulan desde la propia cuenta (los gastos se anulan desde su ficha). */
    public const CANCELLABLE_ORIGINS = ['manual', 'transfer'];

    protected $fillable = [
        'company_id', 'finance_account_id', 'type', 'origin', 'concept', 'amount', 'balance_after',
        'occurred_on', 'reference', 'transfer_movement_id', 'cancels_movement_id', 'created_by',
        'cancelled_at', 'cancelled_by',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'balance_after' => 'decimal:2',
        'occurred_on' => 'date',
        'cancelled_at' => 'datetime',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(FinanceAccount::class, 'finance_account_id')->withTrashed();
    }

    public function transferPair(): BelongsTo
    {
        return $this->belongsTo(self::class, 'transfer_movement_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getOriginLabelAttribute(): string
    {
        return self::ORIGINS[$this->origin] ?? ucfirst((string) $this->origin);
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    public function canBeCancelled(): bool
    {
        return !$this->isCancelled() && in_array($this->origin, self::CANCELLABLE_ORIGINS, true);
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'origin' => $this->origin,
            'origin_label' => $this->origin_label,
            'concept' => $this->concept,
            'amount' => (float) $this->amount,
            'balance_after' => (float) $this->balance_after,
            'occurred_on' => $this->occurred_on?->toDateString(),
            'reference' => $this->reference,
            'cancelled' => $this->isCancelled(),
            'can_cancel' => $this->canBeCancelled(),
        ];
    }
}
