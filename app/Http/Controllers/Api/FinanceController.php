<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Expense;
use App\Models\ExpenseType;
use App\Models\FinanceAccount;
use App\Models\FinanceMovement;
use App\Models\Personal;
use App\Models\Supplier;
use App\Services\Finance\BasicServicesMonth;
use App\Services\Finance\ExpenseRegistrar;
use App\Services\Finance\FinanceException;
use App\Services\Finance\PaymentSource;
use App\Services\Finance\Treasury;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

/**
 * API de Finanzas para la app (mismas reglas que la web: Treasury, PaymentSource, ExpenseRegistrar).
 * Errores: 422 con errors{campo: [mensaje]}. Importes como número.
 */
class FinanceController extends Controller
{
    public function __construct(
        private Treasury $treasury,
        private PaymentSource $sources,
        private ExpenseRegistrar $registrar,
    ) {
    }

    // ── Opciones del formulario de gasto ─────────────────────────────

    /** GET /finance/options?group= */
    public function options(Request $request): JsonResponse
    {
        $company = $this->company($request);
        $group = isset(ExpenseType::GROUPS[$request->query('group')]) ? $request->query('group') : null;

        $categories = ExpenseType::forCompany($company->id)->where('active', true)
            ->when($group, fn ($q) => $q->ofGroup($group))
            ->orderBy('sort_order')->orderBy('name')->get();

        return response()->json([
            'groups' => collect(ExpenseType::GROUPS)
                ->when(!$company->planAllows('finance'), fn ($c) => $c->forget('supplier'))
                ->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values(),
            'categories' => $categories->map->toApi()->values(),
            'default_category_id' => in_array($group, ['supplier', 'staff'], true) ? $this->registrar->defaultCategory($company->id, $group)->id : null,
            'suppliers' => $company->planAllows('finance')
                ? Supplier::forCompany($company->id)->where('active', true)->orderBy('name')->get()->map->toApi()->values()
                : [],
            'personal' => Personal::forCompany($company->id)->where('active', true)->orderBy('full_name')->get(['id', 'full_name'])
                ->map(fn ($p) => ['id' => $p->id, 'name' => $p->full_name])->values(),
            'branches' => \App\Models\Branch::withoutGlobalScopes()->where('company_id', $company->id)->orderBy('name')->get(['id', 'name']),
        ] + $this->sources->options($company, $request->user()));
    }

    // ── Cuentas ───────────────────────────────────────────────────────

    public function accounts(Request $request): JsonResponse
    {
        $accounts = FinanceAccount::forCompany($this->company($request)->id)->with('branch')
            ->orderByDesc('active')->orderBy('name')->get();

        return response()->json([
            'total' => round((float) $accounts->where('active', true)->sum('balance'), 2),
            'types' => collect(FinanceAccount::TYPES)->map(fn ($l, $k) => ['key' => $k, 'label' => $l])->values(),
            'data' => $accounts->map->toApi()->values(),
        ]);
    }

    public function storeAccount(Request $request): JsonResponse
    {
        $company = $this->company($request);
        $data = $this->accountData($request, $company);
        $opening = (float) ($request->validate(['opening_balance' => ['nullable', 'numeric', 'min:0', 'max:999999999']])['opening_balance'] ?? 0);

        $account = $this->treasury->openAccount($data + ['company_id' => $company->id], $opening, $request->user()->id);

        return response()->json(['message' => 'Cuenta creada.', 'data' => $account->load('branch')->toApi()], 201);
    }

    public function updateAccount(Request $request, int $account): JsonResponse
    {
        $company = $this->company($request);
        $model = FinanceAccount::forCompany($company->id)->findOrFail($account);
        $model->update($this->accountData($request, $company, $model) + ['active' => $request->boolean('active', $model->active)]);

        return response()->json(['message' => 'Cuenta actualizada.', 'data' => $model->load('branch')->toApi()]);
    }

    /** GET /finance/accounts/{id}/movements — extracto paginado. */
    public function movements(Request $request, int $account): JsonResponse
    {
        $model = FinanceAccount::forCompany($this->company($request)->id)->findOrFail($account);
        $page = $model->movements()->orderByDesc('occurred_on')->orderByDesc('id')
            ->paginate(max(1, min(100, $request->integer('per_page', 30))));

        return response()->json([
            'account' => $model->load('branch')->toApi(),
            'data' => collect($page->items())->map->toApi()->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /** POST /finance/accounts/{id}/movements — ingreso / egreso manual. */
    public function storeMovement(Request $request, int $account): JsonResponse
    {
        $model = FinanceAccount::forCompany($this->company($request)->id)->findOrFail($account);
        $v = $request->validate([
            'type' => ['required', Rule::in(['income', 'expense'])],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999'],
            'concept' => ['required', 'string', 'max:255'],
            'occurred_on' => ['nullable', 'date', 'before_or_equal:today'],
            'reference' => ['nullable', 'string', 'max:100'],
        ], $this->messages());

        return $this->once($request, 'mv', fn () => $this->treasury->move($model, $v['type'], (float) $v['amount'], $v['concept'], [
            'origin' => 'manual', 'occurred_on' => $v['occurred_on'] ?? today()->toDateString(),
            'reference' => $v['reference'] ?? null, 'created_by' => $request->user()->id,
        ]), fn ($mv) => ['message' => $v['type'] === 'income' ? 'Ingreso registrado.' : 'Egreso registrado.', 'data' => $mv->toApi()]);
    }

    /** POST /finance/accounts/{id}/transfer */
    public function transfer(Request $request, int $account): JsonResponse
    {
        $company = $this->company($request);
        $from = FinanceAccount::forCompany($company->id)->findOrFail($account);
        $v = $request->validate([
            'to_account_id' => ['required', 'integer'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999'],
            'concept' => ['nullable', 'string', 'max:255'],
            'occurred_on' => ['nullable', 'date', 'before_or_equal:today'],
        ], $this->messages() + ['to_account_id.required' => 'Elige la cuenta de destino.']);
        $to = FinanceAccount::forCompany($company->id)->where('active', true)->find($v['to_account_id']);
        if (!$to) {
            return $this->error(new FinanceException('Elige una cuenta de destino válida.', 'to_account_id'));
        }

        return $this->once($request, 'tr', fn () => $this->treasury->transfer($from, $to, (float) $v['amount'], $v['concept'] ?? null, [
            'occurred_on' => $v['occurred_on'] ?? today()->toDateString(), 'created_by' => $request->user()->id,
        ]), fn ($legs) => ['message' => 'Transferencia registrada.', 'data' => $legs[0]->toApi()]);
    }

    /** PATCH /finance/movements/{id}/cancel */
    public function cancelMovement(Request $request, int $movement): JsonResponse
    {
        $model = FinanceMovement::forCompany($this->company($request)->id)->findOrFail($movement);
        try {
            $this->treasury->cancel($model, $request->user()->id);
        } catch (FinanceException $e) {
            return $this->error($e);
        }

        return response()->json(['message' => 'Movimiento anulado.']);
    }

    // ── Gastos ────────────────────────────────────────────────────────

    /** GET /finance/expenses?from&to&group&category&source — lista paginada + total (sin anulados). */
    public function expenses(Request $request): JsonResponse
    {
        $company = $this->company($request);
        try {
            $from = $request->filled('from') ? Carbon::parse($request->query('from'))->toDateString() : today()->startOfMonth()->toDateString();
            $to = $request->filled('to') ? Carbon::parse($request->query('to'))->toDateString() : today()->endOfMonth()->toDateString();
        } catch (\Throwable) {
            return $this->error(new FinanceException('Periodo no válido.', 'from'));
        }
        $group = isset(ExpenseType::GROUPS[$request->query('group')]) ? $request->query('group') : null;

        $query = Expense::forCompany($company->id)
            ->whereBetween('spent_on', [$from, $to])
            ->when($group, fn ($q) => $q->whereHas('expenseType', fn ($t) => $t->withoutGlobalScopes()->ofGroup($group)))
            ->when($request->filled('category'), fn ($q) => $q->where('expense_type_id', $request->integer('category')))
            ->when(in_array($request->query('source'), ['account', 'cash'], true), fn ($q) => $q->where('source', $request->query('source')));

        $page = (clone $query)->with(['expenseType', 'supplier', 'personal', 'account', 'cashSession.cashRegister', 'branch', 'creator'])
            ->orderByDesc('spent_on')->orderByDesc('id')
            ->paginate(max(1, min(100, $request->integer('per_page', 30))));

        return response()->json([
            'from' => $from,
            'to' => $to,
            'total' => round((float) (clone $query)->registered()->sum('amount'), 2),
            'count' => (clone $query)->registered()->count(),
            'data' => collect($page->items())->map->toApi()->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function showExpense(Request $request, int $expense): JsonResponse
    {
        $model = Expense::forCompany($this->company($request)->id)
            ->with(['expenseType', 'supplier', 'personal', 'account', 'cashSession.cashRegister', 'branch', 'creator'])->findOrFail($expense);

        return response()->json(['data' => $model->toApi()]);
    }

    /** POST /finance/expenses — "group" permite omitir la categoría (proveedor / personal). */
    public function storeExpense(Request $request): JsonResponse
    {
        $company = $this->company($request);

        return $this->once($request, 'exp',
            fn () => $this->registrar->register($request->all(), $company, $request->user()),
            fn ($e) => ['message' => "Gasto {$e->number} registrado.", 'data' => $e->toApi()]);
    }

    /** PATCH /finance/expenses/{id}/cancel */
    public function cancelExpense(Request $request, int $expense): JsonResponse
    {
        $model = Expense::forCompany($this->company($request)->id)->findOrFail($expense);
        try {
            $this->registrar->cancel($model, $request->input('cancel_reason'), $request->user());
        } catch (FinanceException $e) {
            return $this->error($e);
        }

        return response()->json(['message' => "Gasto {$model->number} anulado.", 'data' => $model->fresh(['expenseType'])->toApi()]);
    }

    /** GET /finance/basics?month=YYYY-MM */
    public function basics(Request $request): JsonResponse
    {
        try {
            $month = $request->filled('month') ? Carbon::createFromFormat('Y-m-d', $request->query('month') . '-01') : today();
        } catch (\Throwable) {
            $month = today();
        }

        return response()->json(app(BasicServicesMonth::class)->for($this->company($request)->id, $month->startOfMonth()));
    }

    // ── Categorías de gasto ──────────────────────────────────────────

    public function categories(Request $request): JsonResponse
    {
        $company = $this->company($request);
        $rows = ExpenseType::forCompany($company->id)->withCount('expenses')->orderBy('sort_order')->orderBy('name')->get();

        return response()->json([
            'types' => collect(ExpenseType::GROUPS)->map(fn ($l, $k) => ['key' => $k, 'label' => $l, 'title' => ExpenseType::GROUP_TITLES[$k]])->values(),
            'data' => $rows->map->toApi()->values(),
        ]);
    }

    public function storeCategory(Request $request): JsonResponse
    {
        $company = $this->company($request);
        $cat = ExpenseType::create(ExpenseType::validateForm($request->all(), $company->id) + [
            'company_id' => $company->id, 'active' => true,
            'sort_order' => (int) ExpenseType::forCompany($company->id)->max('sort_order') + 1,
        ]);

        return response()->json(['message' => 'Categoría creada.', 'data' => $cat->toApi()], 201);
    }

    public function updateCategory(Request $request, int $category): JsonResponse
    {
        $company = $this->company($request);
        $cat = ExpenseType::forCompany($company->id)->findOrFail($category);
        $cat->update(ExpenseType::validateForm($request->all(), $company->id, $cat));

        return response()->json(['message' => 'Categoría actualizada.', 'data' => $cat->toApi()]);
    }

    // ── Proveedores ──────────────────────────────────────────────────

    public function suppliers(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('q'));
        $rows = Supplier::forCompany($this->company($request)->id)
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%{$search}%")->orWhere('tax_id', 'like', "%{$search}%")))
            ->orderByDesc('active')->orderBy('name')->limit(200)->get();

        return response()->json(['data' => $rows->map->toApi()->values()]);
    }

    public function storeSupplier(Request $request): JsonResponse
    {
        $company = $this->company($request);
        $s = Supplier::create(Supplier::validateForm($request->all(), $company->id) + ['company_id' => $company->id]);

        return response()->json(['message' => 'Proveedor creado.', 'data' => $s->toApi()], 201);
    }

    public function updateSupplier(Request $request, int $supplier): JsonResponse
    {
        $company = $this->company($request);
        $s = Supplier::forCompany($company->id)->findOrFail($supplier);
        $s->update(Supplier::validateForm($request->all(), $company->id, $s));

        return response()->json(['message' => 'Proveedor actualizado.', 'data' => $s->toApi()]);
    }

    // ── Helpers ──────────────────────────────────────────────────────

    private function company(Request $request): Company
    {
        $company = $request->attributes->get('apiCompany');
        abort_unless($company, 403, 'Selecciona una empresa.');

        return $company;
    }

    private function accountData(Request $request, Company $company, ?FinanceAccount $account = null): array
    {
        $v = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'type' => ['required', Rule::in(array_keys(FinanceAccount::TYPES))],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('company_id', $company->id)],
            'bank_name' => ['nullable', 'string', 'max:100'],
            'account_number' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], ['name.required' => 'Ingresa el nombre de la cuenta.']);
        $v['name'] = mb_strtoupper(trim($v['name']));
        if (FinanceAccount::forCompany($company->id)->where('name', $v['name'])->when($account, fn ($q) => $q->where('id', '!=', $account->id))->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['name' => 'Ya existe una cuenta con ese nombre.']);
        }

        return $v;
    }

    /**
     * Ejecuta una escritura una sola vez por request_id (reintentos de la app no duplican).
     * Un reintento de algo ya hecho responde 409 duplicate_request.
     */
    private function once(Request $request, string $scope, callable $fn, callable $present): JsonResponse
    {
        $requestId = trim((string) $request->input('request_id', ''));
        $key = $requestId !== '' ? "api-finance:{$scope}:{$request->user()->id}:{$requestId}" : null;
        if ($key && !Cache::add($key, true, now()->addDay())) {
            return response()->json(['message' => 'Esta operación ya fue registrada.', 'code' => 'duplicate_request'], 409);
        }

        try {
            $result = $fn();
        } catch (FinanceException $e) {
            $key && Cache::forget($key);

            return $this->error($e);
        } catch (\Throwable $e) {
            $key && Cache::forget($key);
            throw $e;
        }

        return response()->json($present($result), 201);
    }

    private function error(FinanceException $e): JsonResponse
    {
        return response()->json(['message' => $e->getMessage(), 'errors' => $e->errors()], 422);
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
