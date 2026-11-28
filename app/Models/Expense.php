<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Gasto (G-000001 por sucursal). Sale de una CUENTA (source=account) o de la CAJA (source=cash).
 * No se edita: se anula (devuelve el dinero a donde salió) y se vuelve a registrar.
 */
class Expense extends Model
{
    use Concerns\BelongsToCompany;

    public const SOURCES = ['account' => 'Cuenta', 'cash' => 'Caja'];

    protected $fillable = [
        'company_id', 'branch_id', 'sequence', 'number', 'expense_type_id', 'supplier_id', 'personal_id',
        'description', 'amount', 'spent_on', 'reference', 'notes', 'source',
        'finance_account_id', 'finance_movement_id', 'cash_register_session_id', 'cash_movement_id',
        'status', 'cancelled_at', 'cancelled_by', 'cancel_reason', 'created_by',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'spent_on' => 'date',
        'cancelled_at' => 'datetime',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function expenseType(): BelongsTo
    {
        return $this->belongsTo(ExpenseType::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    public function personal(): BelongsTo
    {
        return $this->belongsTo(Personal::class)->withTrashed();
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(FinanceAccount::class, 'finance_account_id')->withTrashed();
    }

    public function financeMovement(): BelongsTo
    {
        return $this->belongsTo(FinanceMovement::class);
    }

    public function cashSession(): BelongsTo
    {
        return $this->belongsTo(CashRegisterSession::class, 'cash_register_session_id');
    }

    public function cashMovement(): BelongsTo
    {
        return $this->belongsTo(CashMovement::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function isCancelled(): bool
    {
        return $this->status === 'cancelled';
    }

    /** A quién se le pagó (proveedor o personal). */
    public function getPayeeNameAttribute(): ?string
    {
        return $this->supplier?->name ?? $this->personal?->full_name;
    }

    /** De dónde salió el dinero: "BANCO UNIÓN" o "Caja · CAJA PRINCIPAL #15". */
    public function getSourceLabelAttribute(): string
    {
        if ($this->source === 'account') {
            return $this->account?->name ?? 'Cuenta';
        }
        $register = $this->cashSession?->cashRegister?->name;

        return 'Caja' . ($register ? ' · ' . $register : '') . ($this->cash_register_session_id ? ' #' . $this->cash_register_session_id : '');
    }

    public function scopeRegistered($query)
    {
        return $query->where('status', 'registered');
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'description' => $this->description,
            'amount' => (float) $this->amount,
            'spent_on' => $this->spent_on?->toDateString(),
            'category_id' => $this->expense_type_id,
            'category' => $this->expenseType?->name,
            'group' => $this->expenseType?->group,
            'payee' => $this->payee_name,
            'supplier_id' => $this->supplier_id,
            'personal_id' => $this->personal_id,
            'branch' => $this->branch?->name,
            'source' => $this->source,
            'source_label' => $this->source_label,
            'reference' => $this->reference,
            'notes' => $this->notes,
            'status' => $this->status,
            'cancelled' => $this->isCancelled(),
            'cancel_reason' => $this->cancel_reason,
            'cancelled_at' => $this->cancelled_at?->toDateTimeString(),
            'created_by' => $this->creator?->name,
        ];
    }
}
