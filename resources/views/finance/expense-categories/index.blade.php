@extends('layouts.app')

@section('title', 'Categorías de gasto')

@section('page')
@php
    $company = auth()->user()->getCurrentCompany();
    $can = fn ($p) => auth()->user()->hasPermissionInCompany($p, $company);
    $groupOptions = collect(\App\Models\ExpenseType::GROUPS)->only($groups->keys()->all());
@endphp

<x-page-header title="Categorías de gasto" icon="tags" :count="$categories->count()" subtitle="En qué gasta la empresa, agrupado por tipo">
    @if($can('expense-categories.create'))
        <x-btn icon="plus-lg" data-bs-toggle="modal" data-bs-target="#catModal" data-mode="create">Nueva categoría</x-btn>
    @endif
</x-page-header>

@if(session('success'))<x-callout tone="success" class="mb-3">{{ session('success') }}</x-callout>@endif
@if($errors->any())<x-callout tone="danger" class="mb-3">{{ $errors->first() }}</x-callout>@endif

<div class="row g-3">
    @foreach($groups as $key => $group)
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header fw-semibold d-flex align-items-center gap-2">
                    {{ $group['title'] }} <span class="k-tab-badge">{{ $group['items']->count() }}</span>
                </div>
                <ul class="list-group list-group-flush">
                    @forelse($group['items'] as $c)
                        <li class="list-group-item d-flex align-items-center gap-2 {{ $c->active ? '' : 'text-muted' }}">
                            <i class="bi {{ $c->icon ?: 'bi-tag' }} text-mod" aria-hidden="true"></i>
                            <span class="fw-semibold">{{ $c->name }}</span>
                            @if($c->frequency_label)<x-status-badge tone="info">{{ $c->frequency_label }}</x-status-badge>@endif
                            @unless($c->active)<x-status-badge tone="muted">Inactiva</x-status-badge>@endunless
                            <span class="ms-auto fs-xs text-muted text-nowrap">{{ $c->expenses_count }} {{ $c->expenses_count == 1 ? 'gasto' : 'gastos' }}</span>
                            @if($can('expense-categories.edit'))
                                <x-icon-btn icon="pencil" label="Editar" data-bs-toggle="modal" data-bs-target="#catModal" data-mode="edit"
                                            data-action="{{ route('finance.expense-categories.update', $c) }}"
                                            :data-cat="json_encode(['name' => $c->name, 'type' => $c->group, 'frequency' => $c->frequency ?? 'monthly', 'active' => $c->active])" />
                            @endif
                            @if($can('expense-categories.delete'))
                                <form action="{{ route('finance.expense-categories.destroy', $c) }}" method="POST" class="d-inline"
                                      onsubmit="return confirm('¿Eliminar la categoría {{ $c->name }}? Si tiene gastos, solo se dará de baja.')">
                                    @csrf @method('DELETE')
                                    <x-icon-btn icon="trash" label="Eliminar" variant="danger" type="submit" />
                                </form>
                            @endif
                        </li>
                    @empty
                        <li class="list-group-item text-muted fs-sm">Sin categorías.</li>
                    @endforelse
                </ul>
            </div>
        </div>
    @endforeach
</div>

@if($can('expense-categories.create') || $can('expense-categories.edit'))
<div class="modal fade" id="catModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('finance.expense-categories.store') }}" class="modal-content" id="catForm">
            @csrf
            <input type="hidden" name="_method" value="POST" id="catMethod">
            <div class="modal-header"><h5 class="modal-title" id="catTitle">Nueva categoría</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
            <div class="modal-body row g-3">
                <div class="col-12"><label class="form-label" for="c_name">Nombre *</label>
                    <input type="text" id="c_name" name="name" class="form-control text-uppercase" required maxlength="100"></div>
                <div class="col-12"><label class="form-label" for="c_type">Tipo *</label>
                    <select id="c_type" name="type" class="form-select">
                        @foreach($groupOptions as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
                    </select></div>
                <div class="col-12" id="c_freq_box"><label class="form-label">Se paga</label>
                    <div class="k-seg w-100">
                        <input type="radio" class="btn-check" name="frequency" id="c_m" value="monthly" checked><label class="btn flex-fill" for="c_m">Mensual</label>
                        <input type="radio" class="btn-check" name="frequency" id="c_y" value="yearly"><label class="btn flex-fill" for="c_y">Anual</label>
                    </div></div>
                <div class="col-12" id="c_active_box"><div class="form-check form-switch">
                    <input type="checkbox" class="form-check-input" id="c_active" name="active" value="1" checked>
                    <label class="form-check-label" for="c_active">Activa</label></div></div>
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
(() => {
    const modal = document.getElementById('catModal');
    if (!modal) return;
    const form = document.getElementById('catForm'), type = document.getElementById('c_type');
    const syncFreq = () => document.getElementById('c_freq_box').hidden = type.value !== 'service';
    type.addEventListener('change', syncFreq);
    modal.addEventListener('show.bs.modal', e => {
        const btn = e.relatedTarget, edit = btn?.dataset.mode === 'edit';
        const data = edit ? JSON.parse(btn.dataset.cat) : { name: '', type: 'general', frequency: 'monthly', active: true };
        form.action = edit ? btn.dataset.action : @json(route('finance.expense-categories.store'));
        document.getElementById('catMethod').value = edit ? 'PUT' : 'POST';
        document.getElementById('catTitle').textContent = edit ? 'Editar categoría' : 'Nueva categoría';
        document.getElementById('c_active_box').hidden = !edit;
        form.name.value = data.name;
        type.value = data.type;
        document.getElementById(data.frequency === 'yearly' ? 'c_y' : 'c_m').checked = true;
        document.getElementById('c_active').checked = !!data.active;
        syncFreq();
    });
})();
</script>
@endpush
