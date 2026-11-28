@extends('layouts.app')

@section('title', 'Gastos')

@section('page')
@php
    $company = auth()->user()->getCurrentCompany();
    $can = fn ($p) => auth()->user()->hasPermissionInCompany($p, $company);
    $m = fn ($v) => \App\Support\Currency::format($v, $company);
    $q = request()->only(['from', 'to', 'category', 'source', 'status']);
    $tabLinks = collect($tabs)->map(fn ($t, $key) => ['label' => $t['label'], 'icon' => $t['icon'],
        'href' => route('finance.expenses.index', ['tab' => $key] + request()->only(['from', 'to']))])->all();
    $newLabel = $tabs[$tab]['new'] ?? null;
@endphp

<x-page-header title="Gastos" icon="receipt" subtitle="Cada tipo de gasto en su pestaña; el dinero sale de una cuenta o de la caja">
    @if($can('expenses.create') && $newLabel)
        <x-btn icon="plus-lg" :href="route('finance.expenses.create', ['group' => $tab])">{{ $newLabel }}</x-btn>
    @endif
</x-page-header>

@if(session('success'))<x-callout tone="success" class="mb-3">{{ session('success') }}</x-callout>@endif
@if($errors->any())<x-callout tone="danger" class="mb-3">{{ $errors->first() }}</x-callout>@endif

<x-tabs :tabs="$tabLinks" :active="$tab" class="mb-3" />

{{-- Servicios básicos: control del mes --}}
@if($basics)
    <div class="card mb-3">
        <div class="card-body">
            <div class="d-flex align-items-center gap-2 flex-wrap mb-2">
                <x-icon-btn icon="chevron-left" label="Mes anterior" variant="secondary" :href="route('finance.expenses.index', ['tab' => 'service', 'month' => $basics['prev']] + request()->only(['from', 'to']))" />
                <div class="fw-bold fs-md">{{ $basics['label'] }}</div>
                <x-icon-btn icon="chevron-right" label="Mes siguiente" variant="secondary" :href="route('finance.expenses.index', ['tab' => 'service', 'month' => $basics['next']] + request()->only(['from', 'to']))" />
                <span class="fs-sm text-muted">· {{ $basics['paid_count'] }} pagados · {{ $basics['pending_count'] }} pendientes · {{ $m($basics['paid_total']) }}</span>
                @if($can('expense-categories.create'))
                    <x-btn variant="secondary" icon="plus-lg" class="ms-auto" data-bs-toggle="modal" data-bs-target="#serviceModal">Nuevo servicio</x-btn>
                @endif
            </div>
            @forelse($basics['services'] as $s)
                <div class="fin-basics-row">
                    @if($s['paid'])
                        <i class="bi bi-check-circle-fill fs-md" aria-hidden="true"></i>
                        <div class="flex-grow-1">
                            <div class="fw-semibold">{{ $s['name'] }}
                                @if($s['frequency'] === 'yearly')<x-status-badge tone="info">Anual</x-status-badge>@endif</div>
                            <div class="fs-xs text-muted">
                                Pagado {{ $m($s['paid_amount']) }}
                                @if($s['returns_on']) · vuelve el {{ \Carbon\Carbon::parse($s['returns_on'])->format('d/m/Y') }}@endif
                            </div>
                        </div>
                        <x-status-badge tone="success">Pagado</x-status-badge>
                    @else
                        <i class="bi bi-clock-history fs-md" aria-hidden="true"></i>
                        <div class="flex-grow-1">
                            <div class="fw-semibold">{{ $s['name'] }}
                                @if($s['frequency'] === 'yearly')<x-status-badge tone="info">Anual</x-status-badge>@endif</div>
                            <div class="fs-xs text-muted">Pendiente @if($s['last_amount'] !== null) · último {{ $m($s['last_amount']) }}@endif</div>
                        </div>
                        @if($can('expenses.create'))
                            <x-btn variant="outline-primary" icon="plus-lg"
                                   :href="route('finance.expenses.create', ['group' => 'service', 'expense_type_id' => $s['id'], 'amount' => $s['last_amount']])">Registrar</x-btn>
                        @endif
                    @endif
                </div>
            @empty
                <x-callout tone="muted">No hay servicios básicos. Crea uno (luz, agua, alquiler…) con «Nuevo servicio».</x-callout>
            @endforelse
        </div>
    </div>
@endif

{{-- Personal: lo pagado a cada persona en el periodo --}}
@if($tab === 'staff' && $staffSummary->isNotEmpty())
    <div class="card mb-3">
        <div class="card-header fw-semibold"><i class="bi bi-people text-mod"></i> Pagado por persona en el periodo</div>
        <div class="table-responsive">
            <table class="table table-list mb-0">
                <tbody>
                    @foreach($staffSummary as $row)
                        <tr>
                            <td>{{ $row->personal?->full_name ?? '—' }}</td>
                            <td class="text-muted fs-sm">{{ $row->payments }} {{ $row->payments == 1 ? 'pago' : 'pagos' }}</td>
                            <td class="text-end fw-semibold">{{ $m($row->total) }}</td>
                            <td class="text-end">
                                @if($can('expenses.create'))
                                    <x-icon-btn icon="plus-lg" label="Nuevo pago" :href="route('finance.expenses.create', ['group' => 'staff', 'personal_id' => $row->personal_id])" />
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif

{{-- Filtros --}}
<form method="GET" class="card mb-3">
    <input type="hidden" name="tab" value="{{ $tab }}">
    <div class="card-body row g-2 align-items-end">
        <div class="col-6 col-md-2">
            <label class="form-label" for="f_from">Desde</label>
            <input type="date" id="f_from" name="from" class="form-control" value="{{ $from->toDateString() }}">
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label" for="f_to">Hasta</label>
            <input type="date" id="f_to" name="to" class="form-control" value="{{ $to->toDateString() }}">
        </div>
        <div class="col-md-3">
            <label class="form-label" for="f_cat">Categoría</label>
            <select id="f_cat" name="category" class="form-select">
                <option value="">Todas</option>
                @foreach($categories as $c)
                    <option value="{{ $c->id }}" @selected((int) request('category') === $c->id)>{{ $c->display_name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label" for="f_src">Origen</label>
            <select id="f_src" name="source" class="form-select">
                <option value="">Todos</option>
                @foreach($sources as $s)
                    <option value="{{ $s }}" @selected(request('source') === $s)>{{ $s === 'account' ? 'Cuentas' : 'Caja' }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-6 col-md-1">
            <label class="form-label" for="f_st">Estado</label>
            <select id="f_st" name="status" class="form-select">
                <option value="">Todos</option>
                <option value="cancelled" @selected(request('status') === 'cancelled')>Anulados</option>
            </select>
        </div>
        <div class="col-md-2 d-flex gap-2">
            <x-btn type="submit" icon="funnel">Filtrar</x-btn>
            <x-btn variant="secondary" :href="route('finance.expenses.index', ['tab' => $tab])">Limpiar</x-btn>
        </div>
    </div>
</form>

<div class="stat-card mb-3 d-flex align-items-center gap-3 flex-wrap">
    <div>
        <div class="kpi-label">Total gastado · {{ $from->format('d/m/Y') }} – {{ $to->format('d/m/Y') }}</div>
        <div class="fin-total"><span class="kpi-value">{{ $m($total) }}</span><span class="fs-sm text-muted">{{ $count }} {{ $count == 1 ? 'gasto' : 'gastos' }} (sin anulados)</span></div>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-list align-middle mb-0">
            <thead>
                <tr><th class="text-end">Importe</th><th>Descripción</th><th>N.º</th><th>Fecha</th><th>Categoría</th><th>A quién</th><th>De dónde salió</th><th></th></tr>
            </thead>
            <tbody>
                @forelse($expenses as $e)
                    <tr class="{{ $e->isCancelled() ? 'is-cancelled' : '' }}">
                        <td class="text-end fw-semibold text-nowrap">{{ $m($e->amount) }}</td>
                        <td>{{ $e->description }}</td>
                        <td class="text-nowrap fs-sm">{{ $e->number }}@if($e->isCancelled())<span class="d-block"><x-status-badge tone="danger">Anulado</x-status-badge></span>@endif</td>
                        <td class="text-nowrap">{{ $e->spent_on->format('d/m/Y') }}</td>
                        <td class="fs-sm">{{ $e->expenseType?->name }}</td>
                        <td class="fs-sm">{{ $e->payee_name ?? '—' }}</td>
                        <td class="fs-sm"><i class="bi bi-{{ $e->source === 'account' ? 'bank' : 'safe' }} text-mod"></i> {{ $e->source_label }}</td>
                        <td class="text-end no-strike"><x-icon-btn icon="eye" label="Ver" :href="route('finance.expenses.show', $e)" /></td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-muted py-4">No hay gastos en este periodo.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($expenses->hasPages())<div class="card-footer">{{ $expenses->links() }}</div>@endif
</div>

@if($basics && $can('expense-categories.create'))
<div class="modal fade" id="serviceModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('finance.expense-categories.store') }}" class="modal-content">
            @csrf
            <input type="hidden" name="type" value="service">
            <div class="modal-header"><h5 class="modal-title">Nuevo servicio básico</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
            <div class="modal-body row g-3">
                <div class="col-12"><label class="form-label" for="sv_name">Nombre *</label>
                    <input type="text" id="sv_name" name="name" class="form-control text-uppercase" required maxlength="100" placeholder="LUZ, AGUA, HOSTING…"></div>
                <div class="col-12"><label class="form-label">Se paga</label>
                    <div class="k-seg w-100">
                        <input type="radio" class="btn-check" name="frequency" id="sv_m" value="monthly" checked><label class="btn flex-fill" for="sv_m">Mensual</label>
                        <input type="radio" class="btn-check" name="frequency" id="sv_y" value="yearly"><label class="btn flex-fill" for="sv_y">Anual</label>
                    </div></div>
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
