<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Expense;
use App\Models\ExpenseType;
use App\Models\Personal;
use App\Models\Supplier;
use App\Services\Finance\BasicServicesMonth;
use App\Services\Finance\ExpenseRegistrar;
use App\Services\Finance\FinanceException;
use App\Services\Finance\PaymentSource;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Gastos: pestañas Generales · Proveedores · Personal · Servicios básicos · Todos (cada tipo en la suya).
 */
class ExpenseController extends Controller
{
    public const TABS = [
        'general' => ['label' => 'Generales', 'icon' => 'receipt', 'new' => 'Nuevo gasto'],
        'supplier' => ['label' => 'Proveedores', 'icon' => 'truck', 'new' => 'Pago a proveedor'],
        'staff' => ['label' => 'Personal', 'icon' => 'person-badge', 'new' => 'Pago a personal'],
        'service' => ['label' => 'Servicios básicos', 'icon' => 'lightning-charge', 'new' => 'Pago de servicio'],
        'all' => ['label' => 'Todos', 'icon' => 'list-ul', 'new' => null],
    ];

    public function __construct(private ExpenseRegistrar $registrar, private PaymentSource $sources)
    {
    }

    public function index(Request $request)
    {
        $company = $this->company();
        $tabs = $this->tabs($company);
        $tab = array_key_exists($request->query('tab'), $tabs) ? $request->query('tab') : 'general';

        [$from, $to] = $this->period($request);
        $query = $this->filtered($request, $tab, $from, $to);

        $expenses = (clone $query)->with(['expenseType', 'supplier', 'personal', 'account', 'cashSession.cashRegister', 'branch'])
            ->orderByDesc('spent_on')->orderByDesc('id')
            ->paginate(25)->withQueryString();

        $staffSummary = $tab === 'staff'
            ? (clone $query)->registered()->whereNotNull('personal_id')->with('personal')
                ->selectRaw('personal_id, COUNT(*) as payments, SUM(amount) as total')->groupBy('personal_id')->get()
            : collect();

        return view('finance.expenses.index', [
            'tab' => $tab,
            'tabs' => $tabs,
            'from' => $from,
            'to' => $to,
            'expenses' => $expenses,
            'total' => (float) (clone $query)->registered()->sum('amount'),
            'count' => (clone $query)->registered()->count(),
            'categories' => ExpenseType::when($tab !== 'all', fn ($q) => $q->ofGroup($tab))->orderBy('name')->get(),
            'sources' => $this->sources->available($company),
            'basics' => $tab === 'service' ? app(BasicServicesMonth::class)->for($company->id, $this->month($request)) : null,
            'staffSummary' => $staffSummary,
        ]);
    }

    public function create(Request $request)
    {
        $company = $this->company();
        $tabs = $this->tabs($company);
        $group = array_key_exists($request->query('group'), $tabs) && $request->query('group') !== 'all' ? $request->query('group') : 'general';

        return view('finance.expenses.create', [
            'group' => $group,
            'tab' => $tabs[$group],
            'categories' => ExpenseType::ofGroup($group)->where('active', true)->orderBy('sort_order')->orderBy('name')->get(),
            'defaultCategory' => in_array($group, ['supplier', 'staff'], true) ? $this->registrar->defaultCategory($company->id, $group) : null,
            'suppliers' => Supplier::where('active', true)->orderBy('name')->get(),
            'personals' => Personal::where('active', true)->orderBy('full_name')->get(),
            'branches' => Branch::orderBy('name')->get(),
            'options' => $this->sources->options($company, auth()->user()),
            'prefill' => $request->only(['expense_type_id', 'amount', 'supplier_id', 'personal_id']),
            'canCreateSupplier' => auth()->user()->hasPermissionInCompany('suppliers.create', $company),
        ]);
    }

    public function store(Request $request)
    {
        $company = $this->company();
        $request->validate(['submission_token' => ['required', 'string', 'max:64']]);

        // Doble clic / reenvío: el mismo formulario solo registra un gasto.
        if (!Cache::add('expense-token:' . $company->id . ':' . $request->input('submission_token'), true, now()->addMinutes(30))) {
            return redirect()->route('finance.expenses.index', ['tab' => $request->input('group', 'general')])
                ->with('success', 'Este gasto ya fue registrado.');
        }

        try {
            $expense = $this->registrar->register($request->all(), $company, auth()->user());
        } catch (\Throwable $e) {
            Cache::forget('expense-token:' . $company->id . ':' . $request->input('submission_token'));
            if ($e instanceof FinanceException) {
                return back()->withErrors($e->errors())->withInput();
            }
            throw $e;
        }

        return redirect()->route('finance.expenses.index', ['tab' => $expense->expenseType->group])
            ->with('success', "Gasto {$expense->number} registrado.");
    }

    public function show(Expense $expense)
    {
        return view('finance.expenses.show', [
            'expense' => $expense->load(['expenseType', 'supplier', 'personal', 'account', 'cashSession.cashRegister', 'branch', 'creator', 'canceller']),
        ]);
    }

    public function cancel(Request $request, Expense $expense)
    {
        try {
            $this->registrar->cancel($expense, $request->input('cancel_reason'), auth()->user());
        } catch (FinanceException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('finance.expenses.show', $expense)->with('success', "Gasto {$expense->number} anulado; el dinero volvió a su origen.");
    }

    /** Pestañas visibles: "Proveedores" solo con el módulo Finanzas del plan. */
    private function tabs(Company $company): array
    {
        $tabs = self::TABS;
        if (!$company->planAllows('finance')) {
            unset($tabs['supplier']);
        }

        return $tabs;
    }

    private function filtered(Request $request, string $tab, Carbon $from, Carbon $to): Builder
    {
        return Expense::query()
            ->whereBetween('spent_on', [$from->toDateString(), $to->toDateString()])
            ->when($tab !== 'all', fn ($q) => $q->whereHas('expenseType', fn ($t) => $t->ofGroup($tab)))
            ->when($request->filled('category'), fn ($q) => $q->where('expense_type_id', (int) $request->query('category')))
            ->when(in_array($request->query('source'), ['account', 'cash'], true), fn ($q) => $q->where('source', $request->query('source')))
            ->when($request->query('status') === 'cancelled', fn ($q) => $q->where('status', 'cancelled'));
    }

    /** Periodo del filtro; por defecto el mes en curso. */
    private function period(Request $request): array
    {
        try {
            $from = $request->filled('from') ? Carbon::parse($request->query('from'))->startOfDay() : today()->startOfMonth();
            $to = $request->filled('to') ? Carbon::parse($request->query('to'))->startOfDay() : today()->endOfMonth()->startOfDay();
        } catch (\Throwable) {
            [$from, $to] = [today()->startOfMonth(), today()->endOfMonth()->startOfDay()];
        }

        return $from->gt($to) ? [$to, $from] : [$from, $to];
    }

    private function month(Request $request): Carbon
    {
        try {
            return $request->filled('month') ? Carbon::createFromFormat('Y-m-d', $request->query('month') . '-01')->startOfMonth() : today()->startOfMonth();
        } catch (\Throwable) {
            return today()->startOfMonth();
        }
    }

    private function company(): Company
    {
        $company = auth()->user()->getCurrentCompany();
        abort_unless($company, 403, 'Selecciona una empresa.');

        return $company;
    }
}
