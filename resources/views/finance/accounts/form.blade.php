@extends('layouts.app')

@php $editing = $account->exists; @endphp
@section('title', $editing ? 'Editar cuenta' : 'Nueva cuenta')

@section('page')
<x-page-header :title="$editing ? 'Editar cuenta' : 'Nueva cuenta'" icon="bank"
               :back="$editing ? route('finance.accounts.show', $account) : route('finance.accounts.index')" />

<div class="card" style="max-width: 720px">
    <div class="card-body">
        <form method="POST" action="{{ $editing ? route('finance.accounts.update', $account) : route('finance.accounts.store') }}" class="row g-3">
            @csrf
            @if($editing) @method('PUT') @endif

            <div class="col-md-7">
                <label class="form-label" for="name">Nombre *</label>
                <input type="text" id="name" name="name" class="form-control text-uppercase @error('name') is-invalid @enderror"
                       value="{{ old('name', $account->name) }}" maxlength="100" required placeholder="BANCO UNIÓN, CAJA CHICA…">
                @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-5">
                <label class="form-label" for="type">Tipo *</label>
                <select id="type" name="type" class="form-select">
                    @foreach(\App\Models\FinanceAccount::TYPES as $key => $label)
                        <option value="{{ $key }}" @selected(old('type', $account->type) === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="bank_name">Banco / entidad</label>
                <input type="text" id="bank_name" name="bank_name" class="form-control" value="{{ old('bank_name', $account->bank_name) }}" maxlength="100">
            </div>
            <div class="col-md-6">
                <label class="form-label" for="account_number">N.º de cuenta</label>
                <input type="text" id="account_number" name="account_number" class="form-control" value="{{ old('account_number', $account->account_number) }}" maxlength="60">
            </div>
            <div class="col-md-6">
                <label class="form-label" for="branch_id">Sucursal <span class="text-muted fs-xs">(opcional)</span></label>
                <select id="branch_id" name="branch_id" class="form-select">
                    <option value="">De toda la empresa</option>
                    @foreach($branches as $branch)
                        <option value="{{ $branch->id }}" @selected((int) old('branch_id', $account->branch_id) === $branch->id)>{{ $branch->name }}</option>
                    @endforeach
                </select>
            </div>
            @unless($editing)
                <div class="col-md-6">
                    <label class="form-label" for="opening_balance">Saldo inicial</label>
                    <input type="number" step="0.01" min="0" id="opening_balance" name="opening_balance"
                           class="form-control @error('opening_balance') is-invalid @enderror" value="{{ old('opening_balance', 0) }}">
                    @error('opening_balance')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="form-text">Se registra como «Saldo inicial» en el extracto.</div>
                </div>
            @endunless
            <div class="col-12">
                <label class="form-label" for="notes">Notas</label>
                <textarea id="notes" name="notes" class="form-control" rows="2" maxlength="500">{{ old('notes', $account->notes) }}</textarea>
            </div>
            @if($editing)
                <div class="col-12">
                    <div class="form-check form-switch">
                        <input type="checkbox" class="form-check-input" id="active" name="active" value="1" @checked(old('active', $account->active))>
                        <label class="form-check-label" for="active">Cuenta activa</label>
                    </div>
                </div>
            @endif

            <div class="col-12 d-flex gap-2 justify-content-end">
                <x-btn variant="secondary" :href="$editing ? route('finance.accounts.show', $account) : route('finance.accounts.index')">Cancelar</x-btn>
                <x-btn type="submit" icon="check-lg">Guardar</x-btn>
            </div>
        </form>
    </div>
</div>
@endsection
