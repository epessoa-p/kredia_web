<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\ExpenseType;
use Illuminate\Http\Request;

/** Categorías de gasto, agrupadas por tipo (generales · servicios básicos · proveedores · personal). */
class ExpenseCategoryController extends Controller
{
    public function index()
    {
        $categories = ExpenseType::withCount('expenses')->orderBy('sort_order')->orderBy('name')->get();
        $groups = collect(ExpenseType::GROUP_TITLES)->map(fn ($title, $key) => [
            'title' => $title,
            'items' => $categories->filter(fn ($c) => $c->group === $key)->values(),
        ]);
        if (!auth()->user()->getCurrentCompany()?->planAllows('finance')) {
            $groups->forget('supplier');
        }

        return view('finance.expense-categories.index', compact('groups', 'categories'));
    }

    public function store(Request $request)
    {
        $companyId = $this->companyId();
        ExpenseType::create(ExpenseType::validateForm($request->all(), $companyId) + [
            'active' => true,
            'sort_order' => (int) ExpenseType::max('sort_order') + 1,
        ]);

        return back()->with('success', 'Categoría creada.');
    }

    public function update(Request $request, ExpenseType $expenseCategory)
    {
        $input = $request->all() + ['active' => $request->boolean('active')];
        $expenseCategory->update(ExpenseType::validateForm($input, $this->companyId(), $expenseCategory));

        return back()->with('success', 'Categoría actualizada.');
    }

    /** Con gastos registrados no se borra: se da de baja para no romper el historial. */
    public function destroy(ExpenseType $expenseCategory)
    {
        $used = Expense::where('expense_type_id', $expenseCategory->id)->exists()
            || \App\Models\CashMovement::where('expense_type_id', $expenseCategory->id)->exists();
        if ($used) {
            $expenseCategory->update(['active' => false]);

            return back()->with('success', 'La categoría tiene gastos: se dio de baja en lugar de borrarse.');
        }

        $expenseCategory->delete();

        return back()->with('success', 'Categoría eliminada.');
    }

    private function companyId(): int
    {
        $id = auth()->user()->getCurrentCompany()?->id;
        abort_unless($id, 403, 'Selecciona una empresa.');

        return $id;
    }
}
