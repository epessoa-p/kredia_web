<?php

namespace App\Services\Finance;

use App\Models\FinanceAccount;
use App\Models\FinanceMovement;
use Illuminate\Support\Facades\DB;

/**
 * ÚNICO punto que mueve dinero de una cuenta: actualiza el saldo y escribe el historial en la
 * misma transacción, con la fila de la cuenta bloqueada. Así saldo e historial no pueden descuadrar.
 * Nada se borra: anular escribe el movimiento contrario (origen "cancellation").
 */
class Treasury
{
    /**
     * Ingreso o egreso en una cuenta.
     *
     * @param array{origin?: string, occurred_on?: string, reference?: string|null, created_by?: int|null,
     *              transfer_movement_id?: int|null, cancels_movement_id?: int|null} $attrs
     */
    public function move(FinanceAccount $account, string $type, float $amount, string $concept, array $attrs = []): FinanceMovement
    {
        if (!in_array($type, ['income', 'expense'], true)) {
            throw new FinanceException('Tipo de movimiento no válido.', 'type');
        }
        $amount = round($amount, 2);
        if ($amount <= 0) {
            throw new FinanceException('El importe debe ser mayor a 0.', 'amount');
        }

        return DB::transaction(function () use ($account, $type, $amount, $concept, $attrs) {
            $locked = FinanceAccount::withoutGlobalScopes()->lockForUpdate()->findOrFail($account->id);
            if (!$locked->active || $locked->trashed()) {
                throw new FinanceException("La cuenta {$locked->name} no está activa.", 'finance_account_id');
            }

            $balance = (float) $locked->balance;
            if ($type === 'expense' && $amount > $balance + 0.0001) {
                throw new FinanceException(
                    "Saldo insuficiente en {$locked->name}: disponible " . \App\Support\Currency::format($balance) . '.',
                    'amount'
                );
            }
            $after = round($type === 'income' ? $balance + $amount : $balance - $amount, 2);
            $locked->forceFill(['balance' => $after])->save();
            $account->setRawAttributes($locked->getAttributes(), true);

            return FinanceMovement::withoutGlobalScopes()->create([
                'company_id' => $locked->company_id,
                'finance_account_id' => $locked->id,
                'type' => $type,
                'origin' => $attrs['origin'] ?? 'manual',
                'concept' => mb_substr(trim($concept) !== '' ? trim($concept) : 'Movimiento', 0, 255),
                'amount' => $amount,
                'balance_after' => $after,
                'occurred_on' => $attrs['occurred_on'] ?? now()->toDateString(),
                'reference' => $attrs['reference'] ?? null,
                'transfer_movement_id' => $attrs['transfer_movement_id'] ?? null,
                'cancels_movement_id' => $attrs['cancels_movement_id'] ?? null,
                'created_by' => $attrs['created_by'] ?? auth()->id(),
            ]);
        });
    }

    /**
     * Transferencia: egreso en el origen e ingreso en el destino, enlazados.
     *
     * @return array{0: FinanceMovement, 1: FinanceMovement} [salida, entrada]
     */
    public function transfer(FinanceAccount $from, FinanceAccount $to, float $amount, ?string $concept, array $attrs = []): array
    {
        if ($from->id === $to->id) {
            throw new FinanceException('Elige una cuenta de destino distinta.', 'to_account_id');
        }
        if ((int) $from->company_id !== (int) $to->company_id) {
            throw new FinanceException('La cuenta de destino no es válida.', 'to_account_id');
        }

        return DB::transaction(function () use ($from, $to, $amount, $concept, $attrs) {
            // Bloqueo en orden de id: dos transferencias cruzadas no se bloquean entre sí.
            FinanceAccount::withoutGlobalScopes()->whereIn('id', [$from->id, $to->id])->orderBy('id')->lockForUpdate()->get();

            $concept = trim((string) $concept) !== '' ? trim((string) $concept) : "Transferencia {$from->name} → {$to->name}";
            $attrs['origin'] = 'transfer';
            $out = $this->move($from, 'expense', $amount, $concept, $attrs);
            $in = $this->move($to, 'income', $amount, $concept, $attrs + ['transfer_movement_id' => $out->id]);
            $out->update(['transfer_movement_id' => $in->id]);

            return [$out, $in];
        });
    }

    /**
     * Anula un movimiento escribiendo el contrario. Una transferencia anula sus dos patas.
     * $fromDocument = true cuando lo anula su documento (un gasto): permite orígenes distintos de manual/transferencia.
     */
    public function cancel(FinanceMovement $movement, ?int $userId = null, bool $fromDocument = false): FinanceMovement
    {
        return DB::transaction(function () use ($movement, $userId, $fromDocument) {
            $movement = FinanceMovement::withoutGlobalScopes()->lockForUpdate()->findOrFail($movement->id);
            if ($movement->isCancelled()) {
                throw new FinanceException('Este movimiento ya fue anulado.');
            }
            if (!$fromDocument && !in_array($movement->origin, FinanceMovement::CANCELLABLE_ORIGINS, true)) {
                throw new FinanceException('Este movimiento se anula desde su documento (gasto o compra).');
            }

            $legs = [$movement];
            if ($movement->origin === 'transfer' && $movement->transfer_movement_id) {
                $pair = FinanceMovement::withoutGlobalScopes()->lockForUpdate()->find($movement->transfer_movement_id);
                if ($pair && !$pair->isCancelled()) {
                    // Primero se devuelve a la cuenta de origen (ingreso), luego se descuenta del destino.
                    $legs = $movement->type === 'income' ? [$pair, $movement] : [$movement, $pair];
                }
            }

            $contrary = null;
            foreach ($legs as $leg) {
                $account = FinanceAccount::withoutGlobalScopes()->withTrashed()->findOrFail($leg->finance_account_id);
                if (!$account->active || $account->trashed()) {
                    throw new FinanceException("La cuenta {$account->name} está inactiva; actívala para anular.");
                }
                $c = $this->move($account, $leg->type === 'income' ? 'expense' : 'income', (float) $leg->amount,
                    'Anulación: ' . $leg->concept, [
                        'origin' => 'cancellation',
                        'reference' => $leg->reference,
                        'cancels_movement_id' => $leg->id,
                        'created_by' => $userId ?? auth()->id(),
                    ]);
                $leg->update(['cancelled_at' => now(), 'cancelled_by' => $userId ?? auth()->id()]);
                if ($leg->id === $movement->id) {
                    $contrary = $c;
                }
            }

            return $contrary;
        });
    }

    /** Crea una cuenta; si trae saldo inicial lo registra como ingreso de origen "opening". */
    public function openAccount(array $data, float $openingBalance, ?int $userId = null): FinanceAccount
    {
        return DB::transaction(function () use ($data, $openingBalance, $userId) {
            $account = FinanceAccount::create($data + ['opening_balance' => round($openingBalance, 2), 'active' => true]);
            if ($openingBalance > 0) {
                $this->move($account, 'income', $openingBalance, 'Saldo inicial', [
                    'origin' => 'opening', 'created_by' => $userId ?? auth()->id(),
                ]);
            }

            return $account->refresh();
        });
    }
}
