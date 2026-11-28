<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\Rule;

/**
 * CATEGORÍA DE GASTO de la empresa (Luz, Agua, Alquiler, Pago a proveedores…).
 *
 * El "tipo" que ve el usuario se guarda como payee + recurring (+ frequency):
 *   general  → payee none,     recurring 0   (pestaña Generales)
 *   service  → payee none,     recurring 1   (pestaña Servicios básicos; mensual o anual)
 *   supplier → payee supplier, recurring 0   (pestaña Proveedores)
 *   staff    → payee staff,    recurring 0   (pestaña Personal)
 * Regla de grupo: recurring manda, luego payee.
 *
 * "category" es la categoría que llevan sus movimientos de caja (service_expense, operating_expense, staff_payment).
 */
class ExpenseType extends Model
{
    use Concerns\BelongsToCompany;

    public const GROUPS = [
        'general' => 'Gasto general',
        'service' => 'Servicio básico',
        'supplier' => 'Pago a proveedor',
        'staff' => 'Pago a personal',
    ];

    /** Título de cada grupo en listas. */
    public const GROUP_TITLES = [
        'general' => 'Gastos generales',
        'service' => 'Servicios básicos',
        'supplier' => 'Pagos a proveedores',
        'staff' => 'Pagos a personal',
    ];

    public const FREQUENCIES = ['monthly' => 'Mensual', 'yearly' => 'Anual'];

    /** Categoría por defecto de los grupos con destinatario. */
    public const DEFAULT_NAMES = ['supplier' => 'PAGO A PROVEEDORES', 'staff' => 'PAGO A PERSONAL'];

    /** Compatibilidad: grupos antiguos de "tipos de gasto". */
    public const CATEGORIES = [
        'service_expense' => 'Servicio',
        'operating_expense' => 'Gasto operativo',
        'staff_payment' => 'Pago a personal',
    ];

    protected $fillable = ['company_id', 'name', 'category', 'payee', 'recurring', 'frequency', 'icon', 'active', 'sort_order'];

    protected $casts = ['active' => 'boolean', 'recurring' => 'boolean'];

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    /** Clave que viaja en el formulario rápido de gasto de caja y en la API antigua. */
    public function getOptionKeyAttribute(): string
    {
        return 'type:' . $this->id;
    }

    public function getGroupAttribute(): string
    {
        if ($this->recurring) {
            return 'service';
        }

        return match ($this->payee) {
            'supplier' => 'supplier',
            'staff' => 'staff',
            default => 'general',
        };
    }

    public function getGroupLabelAttribute(): string
    {
        return self::GROUPS[$this->group];
    }

    public function getFrequencyLabelAttribute(): ?string
    {
        return $this->recurring ? (self::FREQUENCIES[$this->frequency ?? 'monthly'] ?? 'Mensual') : null;
    }

    /** Nombre con "(anual)" para los servicios que se pagan una vez al año. */
    public function getDisplayNameAttribute(): string
    {
        return $this->name . ($this->recurring && $this->frequency === 'yearly' ? ' (anual)' : '');
    }

    public function scopeOfGroup(Builder $query, string $group): Builder
    {
        return match ($group) {
            'service' => $query->where('recurring', true),
            'supplier' => $query->where('recurring', false)->where('payee', 'supplier'),
            'staff' => $query->where('recurring', false)->where('payee', 'staff'),
            default => $query->where('recurring', false)->where('payee', 'none'),
        };
    }

    /** Columnas que corresponden a un grupo (tipo de UI). */
    public static function attributesForGroup(string $group, ?string $frequency = null): array
    {
        return match ($group) {
            'service' => ['payee' => 'none', 'recurring' => true, 'frequency' => $frequency === 'yearly' ? 'yearly' : 'monthly', 'category' => 'service_expense'],
            'supplier' => ['payee' => 'supplier', 'recurring' => false, 'frequency' => null, 'category' => 'operating_expense'],
            'staff' => ['payee' => 'staff', 'recurring' => false, 'frequency' => null, 'category' => 'staff_payment'],
            default => ['payee' => 'none', 'recurring' => false, 'frequency' => null, 'category' => 'operating_expense'],
        };
    }

    /**
     * Validación ÚNICA (web y API) del alta/edición de una categoría.
     * Acepta "type" (general|service|supplier|staff) + "frequency", o el formato viejo payee + recurring.
     */
    public static function validateForm(array $input, int $companyId, ?self $type = null): array
    {
        if (!isset($input['type']) && isset($input['payee'])) {
            $input['type'] = !empty($input['recurring']) ? 'service'
                : (['proveedor' => 'supplier', 'supplier' => 'supplier', 'personal' => 'staff', 'staff' => 'staff'][$input['payee']] ?? 'general');
        }
        if (isset($input['frequency'])) {
            $input['frequency'] = ['mensual' => 'monthly', 'anual' => 'yearly'][$input['frequency']] ?? $input['frequency'];
        }
        $input['name'] = mb_strtoupper(trim((string) ($input['name'] ?? '')));

        $v = validator($input, [
            'name' => ['required', 'string', 'max:100',
                Rule::unique('expense_types', 'name')->where('company_id', $companyId)->ignore($type?->id)],
            'type' => ['required', Rule::in(array_keys(self::GROUPS))],
            'frequency' => ['nullable', Rule::in(array_keys(self::FREQUENCIES))],
        ], [
            'name.required' => 'Ingresa el nombre de la categoría.',
            'name.unique' => 'Ya existe una categoría con ese nombre.',
            'type.required' => 'Elige el tipo de la categoría.',
            'type.in' => 'Elige un tipo válido.',
        ])->validate();

        $data = ['name' => $v['name']] + self::attributesForGroup($v['type'], $v['frequency'] ?? null);
        if (array_key_exists('active', $input)) {
            $data['active'] = filter_var($input['active'], FILTER_VALIDATE_BOOLEAN);
        }

        return $data;
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'display_name' => $this->display_name,
            'type' => $this->group,
            'type_label' => $this->group_label,
            'payee' => $this->payee,
            'recurring' => (bool) $this->recurring,
            'frequency' => $this->recurring ? ($this->frequency ?? 'monthly') : null,
            'frequency_label' => $this->frequency_label,
            'active' => (bool) $this->active,
            'expenses_count' => $this->expenses_count ?? null,
        ];
    }
}
