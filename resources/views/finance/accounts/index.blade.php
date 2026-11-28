@extends('layouts.app')

@section('title', 'Cuentas')

@section('page')
@php
    $company = auth()->user()->getCurrentCompany();
    $can = fn ($p) => auth()->user()->hasPermissionInCompany($p, $company);
    $m = fn ($v) => \App\Support\Currency::format($v, $company);
@endphp

<x-page-header title="Cuentas" icon="bank" :count="$accounts->count()" subtitle="Capital, caja chica, bancos y billeteras">
    @if($can('accounts.create'))
        <x-btn icon="plus-lg" :href="route('finance.accounts.create')">Nueva cuenta</x-btn>
    @endif
</x-page-header>

@if(session('success'))<x-callout tone="success" class="mb-3">{{ session('success') }}</x-callout>@endif
@if($errors->any())<x-callout tone="danger" class="mb-3">{{ $errors->first() }}</x-callout>@endif

<div class="stat-card mb-3">
    <div class="kpi-label">Total en cuentas activas</div>
    <div class="fin-total"><span class="kpi-value">{{ $m($total) }}</span></div>
</div>

<div class="row g-3">
    @forelse($accounts as $account)
        <div class="col-12 col-md-6 col-xl-4">
            <a href="{{ route('finance.accounts.show', $account) }}" class="fin-account {{ $account->active ? '' : 'is-inactive' }}">
                <span class="fin-account-icon"><i class="bi bi-{{ $account->icon }}" aria-hidden="true"></i></span>
                <span>
                    <span class="fin-account-name d-block">{{ $account->name }}</span>
                    <span class="fin-account-meta d-block">
                        {{ $account->type_label }}@if($account->bank_name) · {{ $account->bank_name }}@endif
                        @if($account->branch) · {{ $account->branch->name }}@endif
                        @unless($account->active) · Inactiva @endunless
                    </span>
                </span>
                <span class="fin-account-balance">{{ $m($account->balance) }}</span>
            </a>
        </div>
    @empty
        <div class="col-12">
            <x-callout tone="module" title="Aún no tienes cuentas">
                Crea tus cuentas (banco, caja chica, capital…) para registrar ingresos, transferencias y pagar gastos desde ellas.
            </x-callout>
        </div>
    @endforelse
</div>
@endsection
