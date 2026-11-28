@extends('layouts.app')

@section('title', 'Proveedores')

@section('page')
@php
    $company = auth()->user()->getCurrentCompany();
    $can = fn ($p) => auth()->user()->hasPermissionInCompany($p, $company);
    $m = fn ($v) => \App\Support\Currency::format($v, $company);
@endphp

<x-page-header title="Proveedores" icon="truck" :count="$suppliers->total()">
    @if($can('expenses.create'))
        <x-btn variant="secondary" icon="cash-stack" :href="route('finance.expenses.create', ['group' => 'supplier'])">Pago a proveedor</x-btn>
    @endif
    @if($can('suppliers.create'))
        <x-btn icon="plus-lg" data-bs-toggle="modal" data-bs-target="#supModal" data-mode="create">Nuevo proveedor</x-btn>
    @endif
</x-page-header>

@if(session('success'))<x-callout tone="success" class="mb-3">{{ session('success') }}</x-callout>@endif
@if($errors->any())<x-callout tone="danger" class="mb-3">{{ $errors->first() }}</x-callout>@endif

<form method="GET" class="d-flex gap-2 mb-3" style="max-width: 480px">
    <input type="search" name="q" value="{{ $search }}" class="form-control" placeholder="Buscar por nombre, NIT o contacto">
    <x-btn type="submit" icon="search">Buscar</x-btn>
</form>

<div class="card">
    <div class="table-responsive">
        <table class="table table-list align-middle mb-0">
            <thead><tr><th>Proveedor</th><th>NIT</th><th>Contacto</th><th class="text-end">Pagado</th><th>Estado</th><th class="text-end">Acciones</th></tr></thead>
            <tbody>
                @forelse($suppliers as $s)
                    <tr>
                        <td class="fw-semibold">{{ $s->name }}@if($s->address)<span class="d-block fs-xs text-muted">{{ $s->address }}</span>@endif</td>
                        <td class="fs-sm">{{ $s->tax_id ?: '—' }}</td>
                        <td class="fs-sm">{{ $s->contact_name ?: '—' }}@if($s->phone)<span class="d-block text-muted">{{ $s->phone }}</span>@endif</td>
                        <td class="text-end">{{ $m($s->paid_total ?? 0) }}<span class="d-block fs-xs text-muted">{{ $s->expenses_count }} pagos</span></td>
                        <td><x-status-badge :tone="$s->active ? 'success' : 'muted'">{{ $s->active ? 'Activo' : 'Inactivo' }}</x-status-badge></td>
                        <td class="text-end text-nowrap">
                            @if($can('expenses.create') && $s->active)
                                <x-icon-btn icon="cash-stack" label="Registrar pago" :href="route('finance.expenses.create', ['group' => 'supplier', 'supplier_id' => $s->id])" />
                            @endif
                            @if($can('suppliers.edit'))
                                <x-icon-btn icon="pencil" label="Editar" data-bs-toggle="modal" data-bs-target="#supModal" data-mode="edit"
                                            data-action="{{ route('finance.suppliers.update', $s) }}" :data-sup="json_encode($s->toApi())" />
                            @endif
                            @if($can('suppliers.delete'))
                                <form action="{{ route('finance.suppliers.destroy', $s) }}" method="POST" class="d-inline"
                                      onsubmit="return confirm('¿Eliminar a {{ $s->name }}? Si tiene pagos, solo se dará de baja.')">
                                    @csrf @method('DELETE')
                                    <x-icon-btn icon="trash" label="Eliminar" variant="danger" type="submit" />
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-4">{{ $search !== '' ? 'Sin resultados.' : 'Aún no hay proveedores.' }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($suppliers->hasPages())<div class="card-footer">{{ $suppliers->links() }}</div>@endif
</div>

@if($can('suppliers.create') || $can('suppliers.edit'))
<div class="modal fade" id="supModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="POST" action="{{ route('finance.suppliers.store') }}" class="modal-content" id="supForm">
            @csrf
            <input type="hidden" name="_method" value="POST" id="supMethod">
            <div class="modal-header"><h5 class="modal-title" id="supTitle">Nuevo proveedor</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
            <div class="modal-body row g-3">
                <div class="col-md-8"><label class="form-label" for="s_name">Nombre *</label><input type="text" id="s_name" name="name" class="form-control text-uppercase" maxlength="150" required></div>
                <div class="col-md-4"><label class="form-label" for="s_tax">NIT / RUC</label><input type="text" id="s_tax" name="tax_id" class="form-control" maxlength="30"></div>
                <div class="col-md-4"><label class="form-label" for="s_contact">Contacto</label><input type="text" id="s_contact" name="contact_name" class="form-control" maxlength="100"></div>
                <div class="col-md-4"><label class="form-label" for="s_phone">Teléfono</label><input type="text" id="s_phone" name="phone" class="form-control" maxlength="30"></div>
                <div class="col-md-4"><label class="form-label" for="s_email">Email</label><input type="email" id="s_email" name="email" class="form-control" maxlength="150"></div>
                <div class="col-12"><label class="form-label" for="s_address">Dirección</label><input type="text" id="s_address" name="address" class="form-control" maxlength="255"></div>
                <div class="col-12"><label class="form-label" for="s_notes">Notas</label><input type="text" id="s_notes" name="notes" class="form-control" maxlength="500"></div>
                <div class="col-12" id="s_active_box"><div class="form-check form-switch">
                    <input type="checkbox" class="form-check-input" id="s_active" name="active" value="1" checked>
                    <label class="form-check-label" for="s_active">Activo</label></div></div>
            </div>
            <div class="modal-footer">
                <x-btn variant="secondary" data-bs-dismiss="modal">Cancelar</x-btn>
                <x-btn type="submit" icon="check-lg">Guardar</x-btn>
            </div>
        </form>
    </div>
</div>
@endif
@endsection

@push('scripts')
<script>
document.getElementById('supModal')?.addEventListener('show.bs.modal', e => {
    const btn = e.relatedTarget, edit = btn?.dataset.mode === 'edit', form = document.getElementById('supForm');
    const d = edit ? JSON.parse(btn.dataset.sup) : { active: true };
    form.action = edit ? btn.dataset.action : @json(route('finance.suppliers.store'));
    document.getElementById('supMethod').value = edit ? 'PUT' : 'POST';
    document.getElementById('supTitle').textContent = edit ? 'Editar proveedor' : 'Nuevo proveedor';
    document.getElementById('s_active_box').hidden = !edit;
    ['name', 'tax_id', 'contact_name', 'phone', 'email', 'address', 'notes'].forEach(k => form[k].value = d[k] || '');
    document.getElementById('s_active').checked = !!d.active;
});
</script>
@endpush
