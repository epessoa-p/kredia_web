<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Cuenta de tesorería (capital, caja chica, banco, billetera…).
 * El saldo (balance) SOLO lo escribe App\Services\Finance\Treasury.
 */
class FinanceAccount extends Model
{
    use Concerns\BelongsToCompany;
    use SoftDeletes;

    public const TYPES = [
        'capital' => 'Capital',
        'caja_chica' => 'Caja chica',
        'banco' => 'Banco',
        'billetera' => 'Billetera digital',
        'otro' => 'Otro',
    ];

    public const ICONS = [
        'capital' => 'safe2',
        'caja_chica' => 'piggy-bank',
        'banco' => 'bank',
        'billetera' => 'phone',
        'otro' => 'wallet2',
    ];

    protected $fillable = [
        'company_id', 'branch_id', 'name', 'type', 'bank_name', 'account_number',
        'opening_balance', 'notes', 'active',
    ];

    protected $casts = [
        'opening_balance' => 'decimal:2',
        'balance' => 'decimal:2',
        'active' => 'boolean',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(FinanceMovement::class);
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type] ?? ucfirst((string) $this->type);
    }

    public function getIconAttribute(): string
    {
        return self::ICONS[$this->type] ?? 'wallet2';
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'type' => $this->type,
            'type_label' => $this->type_label,
            'branch_id' => $this->branch_id,
            'branch' => $this->branch?->name,
            'bank_name' => $this->bank_name,
            'account_number' => $this->account_number,
            'opening_balance' => (float) $this->opening_balance,
            'balance' => (float) $this->balance,
            'notes' => $this->notes,
            'active' => (bool) $this->active,
        ];
    }
}
