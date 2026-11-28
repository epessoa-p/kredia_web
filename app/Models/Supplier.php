<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\Rule;

/** Proveedor de la empresa (a quien se le pagan gastos). */
class Supplier extends Model
{
    use Concerns\BelongsToCompany;
    use SoftDeletes;

    protected $fillable = ['company_id', 'name', 'tax_id', 'contact_name', 'phone', 'email', 'address', 'notes', 'active'];

    protected $casts = ['active' => 'boolean'];

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    /** Validación única (web y API). */
    public static function validateForm(array $input, int $companyId, ?self $supplier = null): array
    {
        $input['name'] = mb_strtoupper(trim((string) ($input['name'] ?? '')));

        $v = validator($input, [
            'name' => ['required', 'string', 'max:150',
                Rule::unique('suppliers', 'name')->where('company_id', $companyId)->whereNull('deleted_at')->ignore($supplier?->id)],
            'tax_id' => ['nullable', 'string', 'max:30'],
            'contact_name' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'name.required' => 'Ingresa el nombre del proveedor.',
            'name.unique' => 'Ya existe un proveedor con ese nombre.',
            'email.email' => 'El email no es válido.',
        ])->validate();

        $v['active'] = array_key_exists('active', $input) ? filter_var($input['active'], FILTER_VALIDATE_BOOLEAN) : true;

        return $v;
    }

    public function toApi(): array
    {
        return $this->only(['id', 'name', 'tax_id', 'contact_name', 'phone', 'email', 'address', 'notes']) + ['active' => (bool) $this->active];
    }
}
