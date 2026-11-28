@extends('layouts.app')

@section('title', $account->name)

@section('page')
@php
    $company = auth()->user()->getCurrentCompany();
    $can = fn ($p) => auth()->user()->hasPermissionInCompany($p, $company);
    $m = fn ($v) => \App\Support\Currency::format($v, $company);
    $canMove = $can('account-movements.create') && $account->active;
@endphp

<x-page-header :title="$account->name" :icon="$account->icon"
               :subtitle="$account->type_label . ($account->bank_name ? ' · ' . $account->bank_name : '') . ($account->account_number ? ' · N.º ' . $account->account_number : '')"
               :back="route('finance.accounts.index')">
    @if($can('accounts.edit'))
        <x-btn variant="secondary" icon="pencil" :href="route('finance.accounts.edit', $account)">Editar</x-btn>
    @endif
    @if($can('accounts.delete'))
        <form method="POST" action="{{ route('finance.accounts.destroy', $account) }}" class="d-inline"
              onsubmit="return confirm('¿Eliminar la cuenta {{ $account->name }}? Solo se puede si el saldo es 0.')">
            @csrf @method('DELETE')
            <x-btn variant="outline-danger" type="submit" icon="trash">Eliminar</x-btn>
        </form>
    @endif
</x-page-header>

@if(session('success'))<x-callout tone="success" class="mb-3">{{ session('success') }}</x-callout>@endif
@if($errors->any())<x-callout tone="danger" class="mb-3">{{ $errors->first() }}</x-callout>@endif
@unless($account->active)<x-callout tone="warning" class="mb-3">Cuenta inactiva: no admite movimientos.</x-callout>@endunless

<div class="row g-3 mb-3">
    <div class="col-lg-4">
        <div class="stat-card h-100">
            <div class="kpi-label">Saldo actual</div>
            <div class="fin-balance-big">{{ $m($account->balance) }}</div>
            <div class="fs-xs text-muted mt-1">Saldo inicial {{ $m($account->opening_balance) }}@if($account->branch) · {{ $account->branch->name }}@endif</div>
            @if($account->notes)<div class="fs-sm mt-2">{{ $account->notes }}</div>@endif
        </div>
    </div>

    @if($canMove)
        <div class="col-lg-8">
            <div class="card h-100">
                <div class="card-body">
                    <x-tabs id="acc" :tabs="['move' => ['label' => 'Ingreso / egreso', 'icon' => 'arrow-down-up'], 'transfer' => ['label' => 'Transferir', 'icon' => 'arrow-left-right']]"
                            :active="old('to_account_id') ? 'transfer' : 'move'" class="mb-3" />
                    <div class="tab-content">
                        <div class="tab-pane fade {{ old('to_account_id') ? '' : 'show active' }}" id="acc-move" role="tabpanel">
                            <form method="POST" action="{{ route('finance.accounts.movements.store', $account) }}" class="row g-2 align-items-end">
                                @csrf
                                <div class="col-sm-4">
                                    <label class="form-label">Tipo</label>
                                    <div class="k-seg w-100" role="group">
                                        <input type="radio" class="btn-check" name="type" id="t_in" value="income" @checked(old('type', 'income') === 'income')>
                                        <label class="btn flex-fill" for="t_in"><i class="bi bi-arrow-down-circle fin-in"></i> Ingreso</label>
                                        <input type="radio" class="btn-check" name="type" id="t_out" value="expense" @checked(old('type') === 'expense')>
                                        <label class="btn flex-fill" for="t_out"><i class="bi bi-arrow-up-circle fin-out"></i> Egreso</label>
                                    </div>
                                </div>
                                <div class="col-sm-4">
                                    <label class="form-label" for="m_amount">Importe *</label>
                                    <input type="number" step="0.01" min="0.01" id="m_amount" name="amount" class="form-control" value="{{ old('to_account_id') ? '' : old('amount') }}" required>
                                </div>
                                <div class="col-sm-4">
                                    <label class="form-label" for="m_date">Fecha *</label>
                                    <input type="date" id="m_date" name="occurred_on" class="form-control" value="{{ old('occurred_on', today()->toDateString()) }}" max="{{ today()->toDateString() }}" required>
                                </div>
                                <div class="col-sm-8">
                                    <label class="form-label" for="m_concept">Concepto *</label>
                                    <input type="text" id="m_concept" name="concept" class="form-control" maxlength="255" value="{{ old('to_account_id') ? '' : old('concept') }}" required>
                                </div>
                                <div class="col-sm-4">
                                    <label class="form-label" for="m_ref">Referencia</label>
                                    <input type="text" id="m_ref" name="reference" class="form-control" maxlength="100" value="{{ old('reference') }}">
                                </div>
                                <div class="col-12 text-end"><x-btn type="submit" icon="check-lg">Registrar</x-btn></div>
                            </form>
                        </div>
                        <div class="tab-pane fade {{ old('to_account_id') ? 'show active' : '' }}" id="acc-transfer" role="tabpanel">
                            @if($others->isEmpty())
                                <x-callout tone="muted">Necesitas otra cuenta activa para transferir.</x-callout>
                            @else
                                <form method="POST" action="{{ route('finance.accounts.transfer', $account) }}" class="row g-2 align-items-end">
                                    @csrf
                                    <div class="col-sm-5">
                                        <label class="form-label" for="tr_to">Cuenta de destino *</label>
                                        <select id="tr_to" name="to_account_id" class="form-select" required>
                                            <option value="">Elegir…</option>
                                            @foreach($others as $other)
                                                <option value="{{ $other->id }}" @selected((int) old('to_account_id') === $other->id)>{{ $other->name }} ({{ $m($other->balance) }})</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-sm-3">
                                        <label class="form-label" for="tr_amount">Importe *</label>
                                        <input type="number" step="0.01" min="0.01" id="tr_amount" name="amount" class="form-control" value="{{ old('to_account_id') ? old('amount') : '' }}" required>
                                    </div>
                                    <div class="col-sm-4">
                                        <label class="form-label" for="tr_date">Fecha *</label>
                                        <input type="date" id="tr_date" name="occurred_on" class="form-control" value="{{ old('occurred_on', today()->toDateString()) }}" max="{{ today()->toDateString() }}" required>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label" for="tr_concept">Concepto</label>
                                        <input type="text" id="tr_concept" name="concept" class="form-control" maxlength="255" placeholder="Transferencia {{ $account->name }} → …" value="{{ old('to_account_id') ? old('concept') : '' }}">
                                    </div>
                                    <div class="col-12 text-end"><x-btn type="submit" icon="arrow-left-right">Transferir</x-btn></div>
                                </form>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>

<div class="card">
    <div class="card-header fw-semibold"><i class="bi bi-journal-text text-mod"></i> Extracto</div>
    <div class="table-responsive">
        <table class="table table-list align-middle mb-0">
            <thead>
                <tr><th>Fecha</th><th>Concepto</th><th>Origen</th><th class="text-end">Ingreso</th><th class="text-end">Egreso</th><th class="text-end">Saldo</th><th></th></tr>
            </thead>
            <tbody>
                @forelse($movements as $mv)
                    <tr class="{{ $mv->isCancelled() ? 'is-cancelled' : '' }}">
                        <td class="text-nowrap">{{ $mv->occurred_on->format('d/m/Y') }}</td>
                        <td>
                            {{ $mv->concept }}
                            @if($mv->reference)<span class="fs-xs text-muted d-block">Ref. {{ $mv->reference }}</span>@endif
                        </td>
                        <td class="no-strike"><x-status-badge :tone="$mv->origin === 'cancellation' ? 'muted' : ($mv->origin === 'expense' ? 'warning' : 'info')">{{ $mv->origin_label }}</x-status-badge>
                            @if($mv->isCancelled())<span class="fs-xs text-danger d-block">Anulado</span>@endif</td>
                        <td class="text-end fin-in">{{ $mv->type === 'income' ? $m($mv->amount) : '' }}</td>
                        <td class="text-end fin-out">{{ $mv->type === 'expense' ? $m($mv->amount) : '' }}</td>
                        <td class="text-end fw-semibold">{{ $m($mv->balance_after) }}</td>
                        <td class="text-end no-strike">
                            @if($mv->canBeCancelled() && $can('account-movements.delete'))
                                <form method="POST" action="{{ route('finance.movements.cancel', $mv) }}"
                                      onsubmit="return confirm('¿Anular este movimiento?{{ $mv->origin === 'transfer' ? ' Se anularán las dos cuentas de la transferencia.' : '' }}')">
                                    @csrf @method('PATCH')
                                    <x-icon-btn icon="x-circle" label="Anular" variant="danger" type="submit" />
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted py-4">Sin movimientos todavía.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($movements->hasPages())<div class="card-footer">{{ $movements->links() }}</div>@endif
</div>
@endsection
