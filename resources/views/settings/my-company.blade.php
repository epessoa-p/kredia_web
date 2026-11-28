@extends('layouts.app')

@section('title', 'Mi empresa')

@section('page')
@php
    $user = auth()->user();
    $can = fn ($p) => $user->hasPermissionInCompany($p, $company);
    $tab = in_array(request('tab'), ['datos', 'config', 'plan'], true) ? request('tab') : 'datos';
    if ($errors->hasAny(['currency_symbol', 'max_interest_rate'])) { $tab = 'config'; }
    $status = $subscription?->effectiveStatus();
    $limitLabels = ['users' => 'Usuarios', 'branches' => 'Sucursales', 'products' => 'Productos', 'loans' => 'Préstamos abiertos'];
    $shortcuts = array_filter([
        ['Sucursales', 'diagram-2', 'branches.index', 'branches.view'],
        ['Usuarios', 'person-gear', 'users.index', 'users.view'],
        ['Personal', 'person-vcard', 'personal.index', 'personal.view'],
        ['Cajas', 'safe', 'cash-registers.index', 'cash-registers.view'],
        ['Cuentas', 'bank', 'finance.accounts.index', 'accounts.view'],
        ['WhatsApp', 'whatsapp', 'settings.whatsapp.edit', 'notifications.manage'],
        ['Calificación de clientes', 'star-half', 'clients.rating-settings.edit', 'clients.rating.settings'],
    ], fn ($s) => \Illuminate\Support\Facades\Route::has($s[2]) && $can($s[3]));
@endphp

<x-page-header title="Mi empresa" icon="building-gear" :subtitle="$company->name" />

@if(session('success'))<x-callout tone="success" class="mb-3">{{ session('success') }}</x-callout>@endif
@if($errors->any())<x-callout tone="danger" class="mb-3">{{ $errors->first() }}</x-callout>@endif

<div class="row g-3">
    <div class="col-lg-8">
        <x-tabs id="mc" :active="$tab" :tabs="[
            'datos' => ['label' => 'Datos y logo', 'icon' => 'building'],
            'config' => ['label' => 'Configuración', 'icon' => 'sliders'],
            'plan' => ['label' => 'Mi plan', 'icon' => 'stack'],
        ]" />

        <form method="POST" action="{{ route('my-company.update') }}" enctype="multipart/form-data" id="mcForm">
            @csrf @method('PUT')
            <input type="hidden" name="tab" id="mcTab" value="{{ $tab }}">
            <div class="tab-content">
                {{-- Datos y logo --}}
                <div class="tab-pane fade {{ $tab === 'datos' ? 'show active' : '' }}" id="mc-datos" role="tabpanel">
                    <div class="card"><div class="card-body row g-3">
                        <div class="col-12 d-flex align-items-center gap-3">
                            <img src="{{ $company->logo_url }}" alt="Logo" id="logoPreview"
                                 class="rounded border bg-white" style="width:88px;height:88px;object-fit:contain">
                            <div class="flex-grow-1">
                                <label class="form-label" for="logo">Logo</label>
                                <input type="file" id="logo" name="logo" accept="image/png,image/jpeg,image/webp" class="form-control @error('logo') is-invalid @enderror">
                                <div class="form-text">JPG, PNG o WEBP, hasta 2 MB. Sin logo se muestra el de Kredia.</div>
                                @if($company->hasCustomLogo())
                                    <div class="form-check mt-1">
                                        <input class="form-check-input" type="checkbox" name="remove_logo" value="1" id="remove_logo">
                                        <label class="form-check-label" for="remove_logo">Quitar el logo actual</label>
                                    </div>
                                @endif
                            </div>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label" for="name">Nombre de la empresa *</label>
                            <input type="text" id="name" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name', $company->name) }}" maxlength="255" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="ruc">NIT / RUC</label>
                            <input type="text" id="ruc" name="ruc" class="form-control @error('ruc') is-invalid @enderror" value="{{ old('ruc', $company->ruc) }}" maxlength="20">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="phone">Teléfono</label>
                            <input type="text" id="phone" name="phone" class="form-control" value="{{ old('phone', $company->phone) }}" maxlength="20">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="email">Email</label>
                            <input type="email" id="email" name="email" class="form-control @error('email') is-invalid @enderror" value="{{ old('email', $company->email) }}" maxlength="255">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="address">Dirección</label>
                            <input type="text" id="address" name="address" class="form-control" value="{{ old('address', $company->address) }}" maxlength="255">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="description">Descripción</label>
                            <textarea id="description" name="description" class="form-control" rows="2" maxlength="2000">{{ old('description', $company->description) }}</textarea>
                            <div class="form-text">Aparece en contratos y catálogos.</div>
                        </div>
                    </div></div>
                </div>

                {{-- Configuración --}}
                <div class="tab-pane fade {{ $tab === 'config' ? 'show active' : '' }}" id="mc-config" role="tabpanel">
                    <div class="card"><div class="card-body row g-3">
                        <div class="col-md-4">
                            <label class="form-label" for="currency_symbol">Símbolo de la moneda *</label>
                            <input type="text" id="currency_symbol" name="currency_symbol" class="form-control @error('currency_symbol') is-invalid @enderror"
                                   value="{{ old('currency_symbol', $company->currency_symbol) }}" maxlength="10" required>
                            <div class="form-text">Se usa en todas las pantallas, recibos y la app (ej. Bs).</div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="max_interest_rate">Tasa de interés máxima (%)</label>
                            <input type="number" step="0.01" min="0" max="100" id="max_interest_rate" name="max_interest_rate"
                                   class="form-control @error('max_interest_rate') is-invalid @enderror" value="{{ old('max_interest_rate', $company->max_interest_rate) }}" placeholder="Sin tope">
                            <div class="form-text">Ningún préstamo podrá superarla. Vacío = sin tope.</div>
                        </div>
                        <div class="col-12">
                            <div class="form-check form-switch">
                                <input type="checkbox" class="form-check-input" id="interest_next_day" name="interest_next_day" value="1" @checked(old('interest_next_day', $company->interest_next_day))>
                                <label class="form-check-label" for="interest_next_day">Cobrar el siguiente interés al día siguiente del aniversario</label>
                            </div>
                            <div class="form-text">Ej.: si el préstamo se hizo el 15, el nuevo interés se genera el 16.</div>
                        </div>
                    </div></div>
                </div>

                {{-- Plan (solo lectura) --}}
                <div class="tab-pane fade {{ $tab === 'plan' ? 'show active' : '' }}" id="mc-plan" role="tabpanel">
                    <div class="card"><div class="card-body">
                        @if(!$subscription)
                            <x-callout tone="warning">La empresa no tiene un plan asignado. Comunícate con Kredia.</x-callout>
                        @else
                            <div class="d-flex align-items-center gap-2 flex-wrap mb-3">
                                <span class="fs-lg fw-bold">Plan {{ $subscription->plan?->name ?? '—' }}</span>
                                <x-status-badge :status="$status" />
                                @if($subscription->periodEndsAt())
                                    <span class="fs-sm text-muted">
                                        {{ $status === 'trial' ? 'Prueba hasta' : 'Vigente hasta' }} {{ $subscription->periodEndsAt()->format('d/m/Y') }}
                                        @if(($d = $subscription->daysLeft()) !== null && $d >= 0) ({{ $d }} {{ $d == 1 ? 'día' : 'días' }})@endif
                                    </span>
                                @else
                                    <span class="fs-sm text-muted">Sin vencimiento</span>
                                @endif
                            </div>

                            <h6 class="fw-semibold">Uso y límites</h6>
                            <div class="row g-2 mb-3">
                                @foreach($limits as $key => $l)
                                    @php $pct = $l['limit'] ? min(100, round($l['used'] * 100 / max(1, $l['limit']))) : 0; @endphp
                                    <div class="col-sm-6">
                                        <div class="border rounded p-2">
                                            <div class="d-flex justify-content-between fs-sm">
                                                <span>{{ $limitLabels[$key] ?? $key }}</span>
                                                <span class="fw-semibold">{{ $l['used'] }} / {{ $l['limit'] ?? 'ilimitado' }}</span>
                                            </div>
                                            @if($l['limit'])
                                                <div class="progress mt-1" style="height:6px">
                                                    <div class="progress-bar {{ $pct >= 100 ? 'bg-danger' : ($pct >= 80 ? 'bg-warning' : 'bg-success') }}" style="width: {{ $pct }}%"></div>
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>

                            <h6 class="fw-semibold">Módulos</h6>
                            <div class="row g-1">
                                @foreach(\App\Models\Plan::MODULES as $key => $label)
                                    @php $on = in_array($key, $features, true); @endphp
                                    <div class="col-sm-6 fs-sm {{ $on ? '' : 'text-muted' }}">
                                        <i class="bi bi-{{ $on ? 'check-circle-fill text-success' : 'x-circle' }}"></i> {{ $label }}
                                    </div>
                                @endforeach
                            </div>
                            <p class="fs-xs text-muted mt-3 mb-0">Para cambiar de plan o ampliar límites, comunícate con Kredia.</p>
                        @endif
                    </div></div>
                </div>
            </div>

            <div class="justify-content-end mt-3 {{ $tab === 'plan' ? 'd-none' : 'd-flex' }}" id="mcSave">
                <x-btn type="submit" icon="check-lg">Guardar cambios</x-btn>
            </div>
        </form>
    </div>

    <div class="col-lg-4">
        @if($shortcuts)
            <div class="card">
                <div class="card-header fw-semibold">Configurar también</div>
                <div class="list-group list-group-flush">
                    @foreach($shortcuts as [$label, $icon, $route])
                        <a href="{{ route($route) }}" class="list-group-item list-group-item-action d-flex align-items-center gap-2">
                            <i class="bi bi-{{ $icon }} text-mod"></i> {{ $label }} <i class="bi bi-chevron-right ms-auto text-muted"></i>
                        </a>
                    @endforeach
                </div>
            </div>
        @endif
    </div>
</div>
@endsection

@push('scripts')
<script>
document.querySelectorAll('#mc [data-bs-toggle="tab"]').forEach(btn => btn.addEventListener('shown.bs.tab', () => {
    const key = btn.dataset.bsTarget.replace('#mc-', '');
    document.getElementById('mcTab').value = key;
    const save = document.getElementById('mcSave');
    save.classList.toggle('d-none', key === 'plan');
    save.classList.toggle('d-flex', key !== 'plan');
}));
document.getElementById('logo')?.addEventListener('change', e => {
    const f = e.target.files[0];
    if (f) document.getElementById('logoPreview').src = URL.createObjectURL(f);
});
</script>
@endpush
