<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\FinanceAccount;
use App\Models\FinanceMovement;
use App\Services\Finance\FinanceException;
use App\Services\Finance\Treasury;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Cuentas de tesorería: lista, alta/edición, extracto, ingreso/egreso, transferencia y anulación. */
class AccountController extends Controller
{
    public function __construct(private Treasury $treasury)
    {
    }

    public function index()
    {
        $accounts = FinanceAccount::with('branch')->orderByDesc('active')->orderBy('name')->get();

        return view('finance.accounts.index', [
            'accounts' => $accounts,
            'total' => (float) $accounts->where('active', true)->sum('balance'),
        ]);
    }

    public function create()
    {
        return view('finance.accounts.form', ['account' => new FinanceAccount(['type' => 'banco', 'active' => true]), 'branches' => Branch::orderBy('name')->get()]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $opening = (float) ($request->validate(['opening_balance' => ['nullable', 'numeric', 'min:0', 'max:999999999']])['opening_balance'] ?? 0);

        $account = $this->treasury->openAccount($data, $opening, auth()->id());

        return redirect()->route('finance.accounts.show', $account)->with('success', 'Cuenta creada.');
    }

    public function show(Request $request, FinanceAccount $account)
    {
        $movements = $account->movements()->with('creator')
            ->orderByDesc('occurred_on')->orderByDesc('id')
            ->paginate(30)->withQueryString();

        return view('finance.accounts.show', [
            'account' => $account->load('branch'),
            'movements' => $movements,
            'others' => FinanceAccount::where('active', true)->where('id', '!=', $account->id)->orderBy('name')->get(),
        ]);
    }

    public function edit(FinanceAccount $account)
    {
        return view('finance.accounts.form', ['account' => $account, 'branches' => Branch::orderBy('name')->get()]);
    }

    public function update(Request $request, FinanceAccount $account)
    {
        $account->update($this->validated($request, $account) + ['active' => $request->boolean('active')]);

        return redirect()->route('finance.accounts.show', $account)->with('success', 'Cuenta actualizada.');
    }

    /** Solo se elimina con saldo 0 (primero se transfiere); el historial se conserva. */
    public function destroy(FinanceAccount $account)
    {
        if (abs((float) $account->balance) > 0.004) {
            return back()->withErrors(['general' => 'La cuenta todavía tiene saldo. Transfiérelo a otra cuenta antes de eliminarla.']);
        }
        $account->update(['active' => false]);
        $account->delete();

        return redirect()->route('finance.accounts.index')->with('success', 'Cuenta eliminada.');
    }

    /** Ingreso o egreso manual. */
    public function storeMovement(Request $request, FinanceAccount $account)
    {
        $v = $request->validate([
            'type' => ['required', Rule::in(['income', 'expense'])],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999'],
            'concept' => ['required', 'string', 'max:255'],
            'occurred_on' => ['required', 'date', 'before_or_equal:today'],
            'reference' => ['nullable', 'string', 'max:100'],
        ], $this->messages());

        return $this->attempt(fn () => $this->treasury->move($account, $v['type'], (float) $v['amount'], $v['concept'], [
            'origin' => 'manual', 'occurred_on' => $v['occurred_on'], 'reference' => $v['reference'] ?? null, 'created_by' => auth()->id(),
        ]), $v['type'] === 'income' ? 'Ingreso registrado.' : 'Egreso registrado.');
    }

    public function transfer(Request $request, FinanceAccount $account)
    {
        $v = $request->validate([
            'to_account_id' => ['required', 'integer'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999'],
            'concept' => ['nullable', 'string', 'max:255'],
            'occurred_on' => ['required', 'date', 'before_or_equal:today'],
        ], $this->messages() + ['to_account_id.required' => 'Elige la cuenta de destino.']);

        $to = FinanceAccount::where('active', true)->find($v['to_account_id']);
        if (!$to) {
            return back()->withErrors(['to_account_id' => 'Elige una cuenta de destino válida.'])->withInput();
        }

        return $this->attempt(fn () => $this->treasury->transfer($account, $to, (float) $v['amount'], $v['concept'] ?? null, [
            'occurred_on' => $v['occurred_on'], 'created_by' => auth()->id(),
        ]), 'Transferencia registrada.');
    }

    public function cancelMovement(FinanceMovement $movement)
    {
        return $this->attempt(fn () => $this->treasury->cancel($movement, auth()->id()), 'Movimiento anulado.');
    }

    private function attempt(callable $fn, string $ok)
    {
        try {
            $fn();
        } catch (FinanceException $e) {
            return back()->withErrors($e->errors())->withInput();
        }

        return back()->with('success', $ok);
    }

    private function validated(Request $request, ?FinanceAccount $account = null): array
    {
        $v = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'type' => ['required', Rule::in(array_keys(FinanceAccount::TYPES))],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('company_id', $this->companyId())],
            'bank_name' => ['nullable', 'string', 'max:100'],
            'account_number' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], ['name.required' => 'Ingresa el nombre de la cuenta.']);
        $v['name'] = mb_strtoupper(trim($v['name']));

        $exists = FinanceAccount::where('name', $v['name'])->when($account, fn ($q) => $q->where('id', '!=', $account->id))->exists();
        if ($exists) {
            throw \Illuminate\Validation\ValidationException::withMessages(['name' => 'Ya existe una cuenta con ese nombre.']);
        }

        return $v;
    }

    private function companyId(): ?int
    {
        return auth()->user()->getCurrentCompany()?->id;
    }

    private function messages(): array
    {
        return [
            'amount.required' => 'Ingresa el importe.',
            'amount.min' => 'El importe debe ser mayor a 0.',
            'concept.required' => 'Ingresa el concepto.',
            'occurred_on.before_or_equal' => 'La fecha no puede ser futura.',
        ];
    }
}
