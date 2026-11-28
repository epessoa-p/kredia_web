<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Supplier;
use Illuminate\Http\Request;

/** Proveedores (búsqueda, alta/edición en modal; alta rápida por JSON desde el formulario de gasto). */
class SupplierController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->query('q'));

        $suppliers = Supplier::withCount(['expenses' => fn ($q) => $q->registered()])
            ->withSum(['expenses as paid_total' => fn ($q) => $q->registered()], 'amount')
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%{$search}%")
                ->orWhere('tax_id', 'like', "%{$search}%")->orWhere('contact_name', 'like', "%{$search}%")))
            ->orderByDesc('active')->orderBy('name')
            ->paginate(25)->withQueryString();

        return view('finance.suppliers.index', compact('suppliers', 'search'));
    }

    public function store(Request $request)
    {
        $supplier = Supplier::create(Supplier::validateForm($request->all(), $this->companyId()));

        if ($request->wantsJson()) {
            return response()->json(['supplier' => $supplier->toApi()], 201);
        }

        return back()->with('success', 'Proveedor creado.');
    }

    public function update(Request $request, Supplier $supplier)
    {
        $input = $request->all() + ['active' => $request->boolean('active')];
        $supplier->update(Supplier::validateForm($input, $this->companyId(), $supplier));

        return back()->with('success', 'Proveedor actualizado.');
    }

    /** Con pagos registrados solo se da de baja (el historial sigue mostrando su nombre). */
    public function destroy(Supplier $supplier)
    {
        if ($supplier->expenses()->exists()) {
            $supplier->update(['active' => false]);

            return back()->with('success', 'El proveedor tiene pagos: se dio de baja en lugar de borrarse.');
        }
        $supplier->delete();

        return back()->with('success', 'Proveedor eliminado.');
    }

    private function companyId(): int
    {
        $id = auth()->user()->getCurrentCompany()?->id;
        abort_unless($id, 403, 'Selecciona una empresa.');

        return $id;
    }
}
