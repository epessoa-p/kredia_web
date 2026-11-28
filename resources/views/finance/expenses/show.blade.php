@extends('layouts.app')

@section('title', 'Gasto ' . $expense->number)

@section('page')
@php
    $company = auth()->user()->getCurrentCompany();
    $m = fn ($v) => \App\Support\Currency::format($v, $company);
    $canCancel = !$expense->isCancelled() && auth()->user()->hasPermissionInCompany('expenses.delete', $company);
@endphp

<x-page-header :title="'Gasto ' . $expense->number" icon="receipt" :subtitle="$expense->expenseType?->group_label"
               :back="route('finance.expenses.index', ['tab' => $expense->expenseType?->group ?? 'all'])" />

@if(session('success'))<x-callout tone="success" class="mb-3">{{ session('success') }}</x-callout>@endif
@if($errors->any())<x-callout tone="danger" class="mb-3">{{ $errors->first() }}</x-callout>@endif

@if($expense->isCancelled())
    <x-callout tone="danger" title="Gasto anulado" class="mb-3">
        {{ $expense->cancelled_at?->format('d/m/Y H:i') }} por {{ $expense->canceller?->name ?? '—' }}. Motivo: {{ $expense->cancel_reason }}.
        El dinero volvió a {{ $expense->source === 'account' ? 'la cuenta' : 'la caja' }}.
    </x-callout>
@endif

<div class="row g-3">
    <div class="col-lg-7">
        <div class="card">
            <div class="card-body">
                <div class="fin-balance-big mb-1">{{ $m($expense->amount) }}</div>
                <div class="fs-md fw-semibold mb-3">{{ $expense->description }}</div>
                <dl class="row mb-0 fs-sm">
                    <dt class="col-sm-4 text-muted">Fecha</dt><dd class="col-sm-8">{{ $expense->spent_on->format('d/m/Y') }}</dd>
                    <dt class="col-sm-4 text-muted">Categoría</dt><dd class="col-sm-8">{{ $expense->expenseType?->display_name }}</dd>
                    @if($expense->payee_name)
                        <dt class="col-sm-4 text-muted">{{ $expense->supplier_id ? 'Proveedor' : 'Personal' }}</dt><dd class="col-sm-8">{{ $expense->payee_name }}</dd>
                    @endif
                    <dt class="col-sm-4 text-muted">De dónde salió</dt>
                    <dd class="col-sm-8"><i class="bi bi-{{ $expense->source === 'account' ? 'bank' : 'safe' }} text-mod"></i> {{ $expense->source_label }}
                        @if($expense->source === 'account' && $expense->account && auth()->user()->hasPermissionInCompany('accounts.view', $company))
                            · <a href="{{ route('finance.accounts.show', $expense->account) }}">ver extracto</a>
                        @endif
                    </dd>
                    @if($expense->branch)<dt class="col-sm-4 text-muted">Sucursal</dt><dd class="col-sm-8">{{ $expense->branch->name }}</dd>@endif
                    @if($expense->reference)<dt class="col-sm-4 text-muted">Referencia</dt><dd class="col-sm-8">{{ $expense->reference }}</dd>@endif
                    @if($expense->notes)<dt class="col-sm-4 text-muted">Notas</dt><dd class="col-sm-8">{{ $expense->notes }}</dd>@endif
                    <dt class="col-sm-4 text-muted">Registrado por</dt><dd class="col-sm-8">{{ $expense->creator?->name ?? '—' }} · {{ $expense->created_at?->format('d/m/Y H:i') }}</dd>
                </dl>
            </div>
        </div>
    </div>

    @if($canCancel)
        <div class="col-lg-5">
            <div class="card">
                <div class="card-header fw-semibold"><i class="bi bi-x-circle text-danger"></i> Anular gasto</div>
                <div class="card-body">
                    <p class="fs-sm text-muted">Un gasto no se edita: se anula y se vuelve a registrar. El dinero vuelve a
                        {{ $expense->source === 'account' ? 'la cuenta' : 'la caja (si ya se cerró, a otra caja abierta de la sucursal)' }}.</p>
                    <form method="POST" action="{{ route('finance.expenses.cancel', $expense) }}" onsubmit="return confirm('¿Anular el gasto {{ $expense->number }}?')">
                        @csrf @method('PATCH')
                        <label class="form-label" for="cancel_reason">Motivo *</label>
                        <input type="text" id="cancel_reason" name="cancel_reason" class="form-control mb-2 @error('cancel_reason') is-invalid @enderror" maxlength="255" required>
                        @error('cancel_reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <x-btn variant="danger" type="submit" icon="x-circle">Anular</x-btn>
                    </form>
                </div>
            </div>
        </div>
    @endif
</div>
@endsection
