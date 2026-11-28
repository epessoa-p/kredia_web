<?php

namespace App\Services\Finance;

use App\Models\CashMovement;
use App\Models\CashRegisterSession;
use App\Models\Company;
use App\Models\Expense;
use App\Models\FinanceAccount;
use App\Models\FinanceMovement;
use App\Models\Personal;
use App\Models\User;
use App\Services\CashSessionService;
use Illuminate\Support\Collection;

/**
 * ¿De dónde sale el dinero? Una CUENTA (tesorería, módulo de plan "finance") o la CAJA abierta.
 * Lo usan los gastos (y cualquier pago futuro) para cobrar y para devolver al anular.
 * Solo el efectivo está en el cajón: lo que sale de la caja es efectivo y descuenta del arqueo.
 */
class PaymentSource
{
    public const LABELS = ['account' => 'Cuenta', 'cash' => 'Caja'];

    public function __construct(private Treasury $treasury)
    {
    }

    /** Orígenes que permite el plan: la caja siempre; las cuentas con el módulo "finance". */
    public function available(Company $company): array
    {
        $company->loadMissing('subscription.plan');

        return $company->planAllows('finance') ? ['account', 'cash'] : ['cash'];
    }

    /** Cuentas activas para pagar. */
    public function accounts(int $companyId): Collection
    {
        return FinanceAccount::forCompany($companyId)->where('active', true)->orderBy('name')->get();
    }

    /**
     * Turnos de caja abiertos que el usuario puede usar: el suyo; quien administra cajas, todos los de la empresa.
     */
    public function openSessions(Company $company, User $user): Collection
    {
        $all = $user->hasPermissionInCompany('cash-registers.edit', $company);
        $personal = Personal::forCompany($company->id)->where('user_id', $user->id)->first();

        return CashRegisterSession::query()
            ->whereNull('closed_at')
            ->whereHas('cashRegister', function ($q) use ($company, $all, $personal) {
                $q->withoutGlobalScopes()->where('company_id', $company->id)
                    ->when(!$all, fn ($w) => $w->where('assigned_personal_id', $personal?->id ?? 0));
            })
            ->with(['cashRegister' => fn ($q) => $q->withoutGlobalScopes()->with('branch')])
            ->orderBy('id')
            ->get();
    }

    /** Turno propio del usuario (el que se propone por defecto). */
    public function preferredSessionId(Company $company, User $user): ?int
    {
        $personal = Personal::forCompany($company->id)->where('user_id', $user->id)->first();

        return $personal ? app(CashSessionService::class)->openSessionFor($personal, $company->id)?->id : null;
    }

    /** Datos del selector "¿De dónde sale el dinero?" (web y API). */
    public function options(Company $company, User $user): array
    {
        $cash = app(CashSessionService::class);

        return [
            'sources' => collect($this->available($company))->map(fn ($s) => ['key' => $s, 'label' => self::LABELS[$s]])->values()->all(),
            'accounts' => in_array('account', $this->available($company), true)
                ? $this->accounts($company->id)->map(fn ($a) => [
                    'id' => $a->id, 'name' => $a->name, 'type_label' => $a->type_label,
                    'balance' => (float) $a->balance, 'branch_id' => $a->branch_id,
                ])->values()->all()
                : [],
            'open_sessions' => $this->openSessions($company, $user)->map(fn ($s) => [
                'id' => $s->id,
                'label' => ($s->cashRegister?->name ?? 'Caja') . ' #' . $s->id,
                'register' => $s->cashRegister?->name,
                'branch_id' => $s->cashRegister?->branch_id,
                'branch' => $s->cashRegister?->branch?->name,
                'expected' => $cash->summary($s)['expected'],
            ])->values()->all(),
            'preferred_session_id' => $this->preferredSessionId($company, $user),
        ];
    }

    /**
     * Valida el origen elegido.
     *
     * @return array{0: string, 1: FinanceAccount|null, 2: CashRegisterSession|null}
     */
    public function validate(array $input, Company $company, User $user): array
    {
        $source = $input['source'] ?? null;
        if (!in_array($source, $this->available($company), true)) {
            throw new FinanceException('Elige de dónde sale el dinero.', 'source');
        }

        if ($source === 'account') {
            $account = FinanceAccount::forCompany($company->id)->where('active', true)->find((int) ($input['finance_account_id'] ?? 0));
            if (!$account) {
                throw new FinanceException('Elige la cuenta de la que sale el dinero.', 'finance_account_id');
            }

            return ['account', $account, null];
        }

        $session = $this->openSessions($company, $user)->firstWhere('id', (int) ($input['cash_register_session_id'] ?? 0));
        if (!$session) {
            throw new FinanceException('Elige una caja abierta. Si no hay ninguna, abre caja primero.', 'cash_register_session_id');
        }

        return ['cash', null, $session];
    }

    /**
     * Saca el dinero para un gasto ya creado y devuelve los ids a guardar en él.
     * Caja: no se puede sacar más del efectivo esperado en el cajón.
     */
    public function charge(Expense $expense, ?FinanceAccount $account, ?CashRegisterSession $session, int $userId): array
    {
        $concept = $expense->number . ' · ' . $expense->description;

        if ($expense->source === 'account') {
            $movement = $this->treasury->move($account, 'expense', (float) $expense->amount, $concept, [
                'origin' => 'expense',
                'occurred_on' => $expense->spent_on->toDateString(),
                'reference' => $expense->number,
                'created_by' => $userId,
            ]);

            return ['finance_account_id' => $account->id, 'finance_movement_id' => $movement->id];
        }

        $session = CashRegisterSession::with(['cashRegister' => fn ($q) => $q->withoutGlobalScopes()])->lockForUpdate()->findOrFail($session->id);
        if ($session->closed_at) {
            throw new FinanceException('La caja ya está cerrada.', 'cash_register_session_id');
        }
        $available = $session->currentBalance();
        if ((float) $expense->amount > $available + 0.0001) {
            throw new FinanceException('No hay suficiente efectivo en la caja; disponible ' . \App\Support\Currency::format($available) . '.', 'amount');
        }

        $movement = CashMovement::withoutGlobalScopes()->create([
            'company_id' => $expense->company_id,
            'cash_register_id' => $session->cash_register_id,
            'cash_register_session_id' => $session->id,
            'user_id' => $userId,
            'type' => 'expense',
            'category' => $expense->expenseType->category ?: 'operating_expense',
            'expense_type_id' => $expense->expense_type_id,
            'amount' => $expense->amount,
            'reference_type' => Expense::class,
            'reference_id' => $expense->id,
            'description' => mb_substr($expense->expenseType->name . ' — ' . $expense->description
                . ($expense->payee_name && !str_contains($expense->description, $expense->payee_name) ? ' — ' . $expense->payee_name : ''), 0, 500),
            'movement_date' => now(),
        ]);

        return ['cash_register_session_id' => $session->id, 'cash_movement_id' => $movement->id];
    }

    /**
     * Devuelve el dinero de un gasto anulado: a su cuenta, o como ingreso en su turno de caja
     * (si ya se cerró, en otro turno abierto de la misma sucursal).
     */
    public function refund(Expense $expense, int $userId): void
    {
        if ($expense->source === 'account') {
            $movement = FinanceMovement::withoutGlobalScopes()->find($expense->finance_movement_id);
            if (!$movement) {
                throw new FinanceException('No se encontró el movimiento de la cuenta de este gasto.');
            }
            $this->treasury->cancel($movement, $userId, true);

            return;
        }

        $original = CashRegisterSession::with(['cashRegister' => fn ($q) => $q->withoutGlobalScopes()])->find($expense->cash_register_session_id);
        $session = $original && !$original->closed_at ? $original : null;
        if (!$session) {
            $branchId = $original?->cashRegister?->branch_id ?? $expense->branch_id;
            $session = CashRegisterSession::whereNull('closed_at')
                ->whereHas('cashRegister', fn ($q) => $q->withoutGlobalScopes()
                    ->where('company_id', $expense->company_id)
                    ->when($branchId, fn ($w) => $w->where('branch_id', $branchId)))
                ->orderBy('id')->first();
        }
        if (!$session) {
            throw new FinanceException('La caja de este gasto ya se cerró. Abre una caja de la sucursal para devolver el efectivo.');
        }

        CashMovement::withoutGlobalScopes()->create([
            'company_id' => $expense->company_id,
            'cash_register_id' => $session->cash_register_id,
            'cash_register_session_id' => $session->id,
            'user_id' => $userId,
            'type' => 'income',
            'category' => 'expense_cancellation',
            'expense_type_id' => $expense->expense_type_id,
            'amount' => $expense->amount,
            'reference_type' => Expense::class,
            'reference_id' => $expense->id,
            'description' => mb_substr('Anulación ' . $expense->number . ' — ' . $expense->description, 0, 500),
            'movement_date' => now(),
        ]);
    }
}
