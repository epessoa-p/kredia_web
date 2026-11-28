<?php

namespace App\Services\Finance;

use App\Models\Company;
use App\Models\Expense;
use App\Models\ExpenseType;
use App\Models\Personal;
use App\Models\Supplier;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Alta y anulación de GASTOS. Validación en un solo lugar (web y API usan esto).
 *  - register(): valida la entrada del formulario y llama a record().
 *  - record():   crea el gasto (G-000001 por sucursal) y saca el dinero (PaymentSource), en una transacción.
 *  - cancel():   anula y devuelve el dinero a donde salió.
 */
class ExpenseRegistrar
{
    public const MONTHS = [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto',
        'septiembre', 'octubre', 'noviembre', 'diciembre'];

    public function __construct(private PaymentSource $sources)
    {
    }

    /**
     * Categoría por defecto de un grupo con destinatario: "PAGO A PROVEEDORES" / "PAGO A PERSONAL";
     * si la renombraron, la primera activa del grupo; si no hay ninguna, se crea.
     */
    public function defaultCategory(int $companyId, string $group): ExpenseType
    {
        $query = fn () => ExpenseType::forCompany($companyId)->ofGroup($group)->where('active', true);
        $name = ExpenseType::DEFAULT_NAMES[$group] ?? 'OTROS GASTOS';

        return $query()->where('name', $name)->first()
            ?? $query()->orderBy('sort_order')->orderBy('name')->first()
            ?? ExpenseType::withoutGlobalScopes()->updateOrCreate(
                ['company_id' => $companyId, 'name' => $name],
                ExpenseType::attributesForGroup($group) + ['active' => true, 'sort_order' => 99],
            );
    }

    /** Valida el formulario (web o API) y registra el gasto. */
    public function register(array $input, Company $company, User $user): Expense
    {
        $group = $input['group'] ?? null;
        if ($group !== null && !isset(ExpenseType::GROUPS[$group])) {
            $group = null;
        }

        $errors = [];
        $type = null;
        if (!empty($input['expense_type_id'])) {
            $type = ExpenseType::forCompany($company->id)->where('active', true)->find((int) $input['expense_type_id']);
            if (!$type || ($group && $type->group !== $group)) {
                $errors['expense_type_id'] = 'Elige una categoría válida.';
            }
        } elseif (in_array($group, ['supplier', 'staff'], true)) {
            $type = $this->defaultCategory($company->id, $group);
        } else {
            $errors['expense_type_id'] = $group === 'service' ? 'Elige el servicio que pagas.' : 'Elige la categoría del gasto.';
        }

        $supplier = $personal = null;
        if ($type?->payee === 'supplier') {
            $supplier = Supplier::forCompany($company->id)->where('active', true)->find((int) ($input['supplier_id'] ?? 0));
            if (!$supplier) {
                $errors['supplier_id'] = 'Elige el proveedor al que pagas.';
            }
        }
        if ($type?->payee === 'staff') {
            $personal = Personal::forCompany($company->id)->find((int) ($input['personal_id'] ?? 0));
            if (!$personal) {
                $errors['personal_id'] = 'Elige a la persona a la que pagas.';
            }
        }

        $amount = is_numeric($input['amount'] ?? null) ? round((float) $input['amount'], 2) : 0;
        if ($amount <= 0) {
            $errors['amount'] = 'Ingresa un importe mayor a 0.';
        } elseif ($amount > 999999999) {
            $errors['amount'] = 'El importe es demasiado grande.';
        }

        $spentOn = null;
        try {
            $spentOn = Carbon::parse((string) ($input['spent_on'] ?? now()->toDateString()))->startOfDay();
            if ($spentOn->isAfter(today())) {
                $errors['spent_on'] = 'La fecha del gasto no puede ser futura.';
            }
        } catch (\Throwable) {
            $errors['spent_on'] = 'Ingresa una fecha válida.';
        }

        $description = trim((string) ($input['description'] ?? ''));
        if ($description === '' && $type && $spentOn) {
            $description = (string) $this->autoDescription($type, $supplier, $personal, $spentOn);
            if ($description === '') {
                $errors['description'] = 'Describe el gasto.';
            }
        }

        foreach (['reference' => 100, 'notes' => 500, 'description' => 255] as $field => $max) {
            if (mb_strlen((string) ($field === 'description' ? $description : ($input[$field] ?? ''))) > $max) {
                $errors[$field] = "Máximo {$max} caracteres.";
            }
        }

        try {
            [$source, $account, $session] = $this->sources->validate($input, $company, $user);
        } catch (FinanceException $e) {
            $errors[$e->field ?? 'source'] = $e->getMessage();
        }

        if ($errors) {
            throw \Illuminate\Validation\ValidationException::withMessages($errors);
        }

        $branchId = $session?->cashRegister?->branch_id ?? $account?->branch_id;
        if (!$branchId && !empty($input['branch_id'])) {
            $branchId = \App\Models\Branch::withoutGlobalScopes()->where('company_id', $company->id)->find((int) $input['branch_id'])?->id;
        }
        $branchId ??= Personal::forCompany($company->id)->where('user_id', $user->id)->value('branch_id');

        return $this->record([
            'company_id' => $company->id,
            'branch_id' => $branchId,
            'expense_type_id' => $type->id,
            'supplier_id' => $supplier?->id,
            'personal_id' => $personal?->id,
            'description' => $description,
            'amount' => $amount,
            'spent_on' => $spentOn->toDateString(),
            'reference' => trim((string) ($input['reference'] ?? '')) ?: null,
            'notes' => trim((string) ($input['notes'] ?? '')) ?: null,
            'source' => $source,
        ], $account, $session, $user->id);
    }

    /** Crea el gasto y saca el dinero, todo o nada. */
    public function record(array $data, $account, $session, int $userId): Expense
    {
        return DB::transaction(function () use ($data, $account, $session, $userId) {
            $seq = (int) Expense::withoutGlobalScopes()
                ->where('company_id', $data['company_id'])
                ->where(fn ($q) => $data['branch_id'] ? $q->where('branch_id', $data['branch_id']) : $q->whereNull('branch_id'))
                ->lockForUpdate()->max('sequence') + 1;

            $expense = Expense::withoutGlobalScopes()->create($data + [
                'sequence' => $seq,
                'number' => 'G-' . str_pad((string) $seq, 6, '0', STR_PAD_LEFT),
                'status' => 'registered',
                'created_by' => $userId,
            ]);
            $expense->setRelation('expenseType', ExpenseType::withoutGlobalScopes()->find($data['expense_type_id']));

            $expense->update($this->sources->charge($expense, $account, $session, $userId));

            return $expense->fresh(['expenseType', 'supplier', 'personal', 'account', 'cashSession.cashRegister']);
        });
    }

    /** Anula un gasto y devuelve el dinero a donde salió. */
    public function cancel(Expense $expense, ?string $reason, User $user): Expense
    {
        $reason = trim((string) $reason);
        if ($reason === '') {
            throw \Illuminate\Validation\ValidationException::withMessages(['cancel_reason' => 'Indica el motivo de la anulación.']);
        }

        return DB::transaction(function () use ($expense, $reason, $user) {
            $expense = Expense::withoutGlobalScopes()->lockForUpdate()->findOrFail($expense->id);
            if ($expense->isCancelled()) {
                throw new FinanceException('Este gasto ya fue anulado.');
            }

            $this->sources->refund($expense, $user->id);
            $expense->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'cancelled_by' => $user->id,
                'cancel_reason' => mb_substr($reason, 0, 255),
            ]);

            return $expense;
        });
    }

    /**
     * Descripción automática: «Pago a DISTRIBUIDORA SUR», «LUZ · noviembre 2026», «HOSTING · 2026».
     * Gasto general: null (exige descripción).
     */
    public function autoDescription(ExpenseType $type, ?Supplier $supplier, ?Personal $personal, Carbon $date): ?string
    {
        if ($supplier) {
            return 'Pago a ' . $supplier->name;
        }
        if ($personal) {
            return 'Pago a ' . $personal->full_name;
        }
        if ($type->recurring) {
            return $type->name . ' · ' . ($type->frequency === 'yearly'
                ? $date->year
                : self::MONTHS[$date->month] . ' ' . $date->year);
        }

        return null;
    }
}
