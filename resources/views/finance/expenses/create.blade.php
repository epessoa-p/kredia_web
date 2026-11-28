@extends('layouts.app')

@section('title', $tab['new'])

@section('page')
@php
    $selType = (int) old('expense_type_id', $prefill['expense_type_id'] ?? ($defaultCategory?->id ?? 0));
    $placeholders = [
        'supplier' => 'Pago a {proveedor} (se completa solo)',
        'staff' => 'Pago a {persona} (se completa solo)',
        'service' => '{SERVICIO} · ' . \App\Services\Finance\ExpenseRegistrar::MONTHS[today()->month] . ' ' . today()->year . ' (se completa solo)',
        'general' => 'Ej.: Compra de papel para impresora',
    ];
@endphp

<x-page-header :title="$tab['new']" icon="{{ $tab['icon'] }}" :back="route('finance.expenses.index', ['tab' => $group])" />

@if($errors->has('general'))<x-callout tone="danger" class="mb-3">{{ $errors->first('general') }}</x-callout>@endif

<form method="POST" action="{{ route('finance.expenses.store') }}" class="card" style="max-width: 860px" id="expenseForm">
    @csrf
    <input type="hidden" name="group" value="{{ $group }}">
    <input type="hidden" name="submission_token" value="{{ old('submission_token', (string) \Illuminate\Support\Str::uuid()) }}">
    <div class="card-body row g-3">

        @if($group === 'supplier')
            <div class="col-md-8">
                <label class="form-label" for="supplier_id">Proveedor *</label>
                <div class="d-flex gap-2">
                    <select id="supplier_id" name="supplier_id" class="form-select @error('supplier_id') is-invalid @enderror" required>
                        <option value="">Elegir…</option>
                        @foreach($suppliers as $s)
                            <option value="{{ $s->id }}" @selected((int) old('supplier_id', $prefill['supplier_id'] ?? 0) === $s->id)>{{ $s->name }}@if($s->tax_id) · NIT {{ $s->tax_id }}@endif</option>
                        @endforeach
                    </select>
                    @if($canCreateSupplier)
                        <x-btn variant="secondary" icon="plus-lg" data-bs-toggle="modal" data-bs-target="#supplierModal">Nuevo</x-btn>
                    @endif
                </div>
                @error('supplier_id')<div class="text-danger fs-sm mt-1">{{ $message }}</div>@enderror
            </div>
        @elseif($group === 'staff')
            <div class="col-md-8">
                <label class="form-label" for="personal_id">Personal *</label>
                <select id="personal_id" name="personal_id" class="form-select @error('personal_id') is-invalid @enderror" required>
                    <option value="">Elegir…</option>
                    @foreach($personals as $p)
                        <option value="{{ $p->id }}" @selected((int) old('personal_id', $prefill['personal_id'] ?? 0) === $p->id)>{{ $p->full_name }}</option>
                    @endforeach
                </select>
                @error('personal_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        @endif

        @if(in_array($group, ['supplier', 'staff'], true))
            @if($categories->count() > 1)
                <div class="col-md-4">
                    <label class="form-label" for="expense_type_id">Concepto</label>
                    <select id="expense_type_id" name="expense_type_id" class="form-select">
                        @foreach($categories as $c)<option value="{{ $c->id }}" @selected($selType === $c->id)>{{ $c->name }}</option>@endforeach
                    </select>
                </div>
            @else
                <input type="hidden" name="expense_type_id" value="{{ $defaultCategory?->id }}">
            @endif
        @else
            <div class="col-md-6">
                <label class="form-label" for="expense_type_id">{{ $group === 'service' ? 'Servicio' : 'Categoría' }} *</label>
                <select id="expense_type_id" name="expense_type_id" class="form-select @error('expense_type_id') is-invalid @enderror" required>
                    <option value="">Elegir…</option>
                    @foreach($categories as $c)<option value="{{ $c->id }}" @selected($selType === $c->id)>{{ $c->display_name }}</option>@endforeach
                </select>
                @error('expense_type_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                @if($categories->isEmpty())
                    <div class="form-text">No hay categorías de este tipo. <a href="{{ route('finance.expense-categories.index') }}">Créalas aquí</a>.</div>
                @endif
            </div>
        @endif

        <div class="col-12">
            <label class="form-label" for="description">Descripción{{ $group === 'general' ? ' *' : '' }}</label>
            <input type="text" id="description" name="description" class="form-control @error('description') is-invalid @enderror"
                   maxlength="255" value="{{ old('description') }}" placeholder="{{ $placeholders[$group] }}" @if($group === 'general') required @endif>
            @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>

        <div class="col-6 col-md-4">
            <label class="form-label" for="amount">Importe *</label>
            <input type="number" step="0.01" min="0.01" id="amount" name="amount" class="form-control @error('amount') is-invalid @enderror"
                   value="{{ old('amount', $prefill['amount'] ?? '') }}" required>
            @error('amount')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="col-6 col-md-4">
            <label class="form-label" for="spent_on">Fecha *</label>
            <input type="date" id="spent_on" name="spent_on" class="form-control @error('spent_on') is-invalid @enderror"
                   value="{{ old('spent_on', today()->toDateString()) }}" max="{{ today()->toDateString() }}" required>
            @error('spent_on')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        @if($branches->count() > 1)
            <div class="col-md-4">
                <label class="form-label" for="branch_id">Sucursal</label>
                <select id="branch_id" name="branch_id" class="form-select">
                    <option value="">La de la caja / cuenta</option>
                    @foreach($branches as $b)<option value="{{ $b->id }}" @selected((int) old('branch_id') === $b->id)>{{ $b->name }}</option>@endforeach
                </select>
            </div>
        @endif
        <div class="col-md-4">
            <label class="form-label" for="reference">Referencia</label>
            <input type="text" id="reference" name="reference" class="form-control" maxlength="100" value="{{ old('reference') }}" placeholder="N.º de factura o recibo">
        </div>
        <div class="col-md-8">
            <label class="form-label" for="notes">Notas</label>
            <input type="text" id="notes" name="notes" class="form-control" maxlength="500" value="{{ old('notes') }}">
        </div>

        <div class="col-12">@include('finance._source-picker', ['options' => $options])</div>

        <div class="col-12 d-flex gap-2 justify-content-end">
            <x-btn variant="secondary" :href="route('finance.expenses.index', ['tab' => $group])">Cancelar</x-btn>
            <x-btn type="submit" icon="check-lg" id="expenseSubmit">Registrar gasto</x-btn>
        </div>
    </div>
</form>

@if($group === 'supplier' && $canCreateSupplier)
<div class="modal fade" id="supplierModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form class="modal-content" id="supplierForm">
            <div class="modal-header"><h5 class="modal-title">Nuevo proveedor</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
            <div class="modal-body row g-3">
                <div class="col-12"><label class="form-label" for="sp_name">Nombre *</label><input type="text" id="sp_name" name="name" class="form-control text-uppercase" maxlength="150" required></div>
                <div class="col-6"><label class="form-label" for="sp_tax">NIT</label><input type="text" id="sp_tax" name="tax_id" class="form-control" maxlength="30"></div>
                <div class="col-6"><label class="form-label" for="sp_phone">Teléfono</label><input type="text" id="sp_phone" name="phone" class="form-control" maxlength="30"></div>
                <div class="col-12"><div class="text-danger fs-sm" id="sp_error" hidden></div></div>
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
document.getElementById('expenseForm')?.addEventListener('submit', () => {
    const b = document.getElementById('expenseSubmit'); if (b) { b.disabled = true; }
});
document.getElementById('supplierForm')?.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const form = ev.target, err = document.getElementById('sp_error');
    err.hidden = true;
    const res = await fetch(@json(route('finance.suppliers.store')), {
        method: 'POST',
        headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': @json(csrf_token()) },
        body: new FormData(form),
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) {
        err.textContent = data.errors ? Object.values(data.errors)[0][0] : (data.message || 'No se pudo guardar.');
        err.hidden = false;
        return;
    }
    const select = document.getElementById('supplier_id');
    select.add(new Option(data.supplier.name, data.supplier.id, true, true));
    bootstrap.Modal.getInstance(document.getElementById('supplierModal'))?.hide();
    form.reset();
});
</script>
@endpush
