@extends('layouts.app')

@push('styles')
<style>
    .filter-card {
        background: #f8f9fa;
        border: 1px solid #e9ecef;
        border-radius: .75rem;
    }
    /* Precio editable en la tabla */
    .price-input { max-width: 110px; }
    .price-input.is-saved { border-color: #198754; background: #f1f8f2; }
    .price-input.is-error { border-color: #dc3545; background: #fdf0f0; }
</style>
@endpush

@section('title', 'Inventario')

@section('page')
@php
    $canEditPrice = auth()->user()->is_super_admin
        || auth()->user()->hasPermissionInCompany('warehouses.edit', auth()->user()->getCurrentCompany());
    $orphanTotal = ($orphanKeys ?? collect())->count();
    $fmtQty = fn ($n) => number_format($n, floor($n) == $n ? 0 : 2, ',', '.');
    $money = fn ($n) => $currencySymbol . ' ' . number_format($n, 2, ',', '.');

    // Filtros en chips (mismo componente que el resto del sistema). Color fijo por significado.
    $statusOpts = [
        'available' => ['label' => 'Disponible', 'icon' => 'check-circle-fill', 'color' => '#16a34a'],
        'retained' => ['label' => 'En préstamo', 'icon' => 'person-badge', 'color' => '#2563eb'],
        'stored' => ['label' => 'En retención', 'icon' => 'lock-fill', 'color' => '#7c3aed'],
    ];
    $stockOpts = [
        '1' => ['label' => 'Con stock', 'icon' => 'check-circle-fill', 'color' => '#16a34a'],
        '0' => ['label' => 'Sin stock', 'icon' => 'x-circle-fill', 'color' => '#dc2626'],
        '' => ['label' => 'Todos', 'icon' => 'list', 'color' => '#475569'],
    ];
    $qtyOpts = ['' => 'Cualquiera', '1' => 'Más de 1', '3' => 'Más de 3', '5' => 'Más de 5', '10' => 'Más de 10'];
    $typeOpts = [
        'loan' => ['label' => 'Préstamo', 'icon' => 'person-badge', 'color' => '#2563eb'],
        'purchase' => ['label' => 'Compra', 'icon' => 'bag-fill', 'color' => '#dc2626'],
        'manual' => ['label' => 'Ingreso manual', 'icon' => 'box-arrow-in-down', 'color' => '#7c3aed'],
        'sale' => ['label' => 'Venta', 'icon' => 'cart-fill', 'color' => '#ca8a04'],
    ];
    $stateTone = ['success' => 'success', 'info' => 'info', 'warning' => 'warning', 'danger' => 'danger', 'primary' => 'primary'];
@endphp

<x-page-header title="Inventario" icon="boxes" :count="$rows->total() . ' registros'">
    @if($orphanTotal > 0 || $onlyRegularize)
        {{-- Clic: muestra solo los productos por regularizar (otro clic quita el filtro). --}}
        <x-btn :variant="$onlyRegularize ? 'warning' : 'secondary'" :icon="$onlyRegularize ? 'x-circle' : 'exclamation-triangle-fill'"
               :href="route('inventory.index', array_filter(['sucursal_id' => $selectedBranchId, 'regularize' => $onlyRegularize ? null : 1, 'has_stock' => $onlyRegularize ? null : ''], fn ($v) => $v !== null))"
               :title="$onlyRegularize ? 'Quitar el filtro' : 'Productos de préstamos eliminados que quedaron sin liberar. Clic para ver solo esos.'">
            {{ $orphanTotal }} por regularizar
        </x-btn>
    @endif
    @if(auth()->user()->hasPermissionInCompany('products.create', auth()->user()->getCurrentCompany()))
        <x-btn icon="box-arrow-in-down" :href="route('inventory.stock-entry', array_filter(['sucursal_id' => request('sucursal_id')]))">Ingresar producto</x-btn>
    @endif
</x-page-header>

{{-- Valor del inventario --}}
<div class="row g-3 mb-3">
    <div class="col-sm-4">
        <div class="stat-card h-100">
            <div class="kpi-label"><i class="bi bi-currency-dollar me-1"></i>Valor a costo</div>
            <div class="kpi-value">{{ $money($inventoryValueCost) }}</div>
        </div>
    </div>
    <div class="col-sm-4">
        <div class="stat-card h-100">
            <div class="kpi-label"><i class="bi bi-tag me-1"></i>Valor a precio de venta</div>
            <div class="kpi-value text-mod">{{ $money($inventoryValuePrice) }}</div>
        </div>
    </div>
    <div class="col-sm-4">
        <div class="stat-card h-100">
            <div class="kpi-label"><i class="bi bi-graph-up me-1"></i>Margen potencial</div>
            <div class="kpi-value text-success">{{ $money($inventoryValuePrice - $inventoryValueCost) }}</div>
            <div class="fs-xs text-muted">{{ $inventoryItemCount }} productos con stock</div>
        </div>
    </div>
</div>

@if($branches->count() > 1)
<div class="mb-3">
    <span class="text-muted small me-2"><i class="bi bi-geo-alt me-1"></i>Sucursal:</span>
    <div class="chip-row d-inline-flex">
        <a class="chip {{ $selectedBranchId === 0 ? 'is-active' : '' }}"
           href="{{ route('inventory.index', array_merge(request()->except(['page', 'sucursal_id']), ['sucursal_id' => 0])) }}">
            <i class="bi bi-grid-3x3-gap-fill" style="opacity:.8;"></i>
            Todos
        </a>
        @foreach($branches as $branch)
            <a class="chip {{ (int) $selectedBranchId === (int) $branch->id ? 'is-active' : '' }}"
               style="--branch-color: {{ $branch->color ?? '#0d6efd' }};"
               href="{{ route('inventory.index', array_merge(request()->except(['page', 'sucursal_id']), ['sucursal_id' => $branch->id])) }}">
                <span class="chip-dot"></span>
                {{ $branch->name }}
            </a>
        @endforeach
    </div>
</div>
@elseif($branches->count() === 1)
<div class="mb-3">
    <span class="text-muted small me-2"><i class="bi bi-geo-alt me-1"></i>Sucursal:</span>
    <span class="chip is-active" style="--branch-color: {{ $branches->first()->color ?? '#0d6efd' }}; cursor:default;">
        <span class="chip-dot"></span>
        {{ $branches->first()->name }}
    </span>
</div>
@endif

@include('admin.products._split-shared', ['sharedPreview' => $sharedPreview ?? null])

<div class="card filter-card mb-3 border-0">
    <div class="card-body py-3">
        <form method="GET" action="{{ route('inventory.index') }}" id="filterForm">
            <input type="hidden" name="sucursal_id" value="{{ $selectedBranchId }}">
            @if($onlyRegularize)<input type="hidden" name="regularize" value="1">@endif

            <div class="row g-2 align-items-end mb-3">
                <div class="col-md-3">
                    <label class="form-label small fw-semibold mb-1">Búsqueda</label>
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                        <input type="text" name="q" class="form-control form-control-sm border-start-0" value="{{ $q }}" placeholder="Producto, código (PD-12) o SKU">
                    </div>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold mb-1">Almacén</label>
                    <select name="warehouse_id" class="form-select form-select-sm">
                        <option value="">Todos</option>
                        @foreach($warehouses as $warehouse)
                            <option value="{{ $warehouse->id }}" @selected((int) $selectedWarehouseId === (int) $warehouse->id)>{{ $warehouse->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold mb-1">Categoría</label>
                    <select name="category_id" class="form-select form-select-sm">
                        <option value="">Todas</option>
                        @foreach($categories as $category)
                            <option value="{{ $category->id }}" @selected((int) $selectedCategoryId === (int) $category->id)>{{ $category->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3 d-flex gap-2 align-items-end">
                    <x-btn type="submit" icon="funnel">Filtrar</x-btn>
                    <x-btn variant="secondary" icon="x-circle" :href="route('inventory.index', ['sucursal_id' => $selectedBranchId])">Limpiar</x-btn>
                </div>
            </div>

            {{-- Estado (varios a la vez). "Total" = unidades con los filtros aplicados; clic = todos los estados. --}}
            <div class="chip-row mb-2">
                <span class="chip-row-label"><i class="bi bi-tag me-1"></i>Estado:</span>
                <a href="{{ request()->fullUrlWithoutQuery(['statuses', 'page']) }}"
                   class="chip {{ empty($statuses) ? 'is-active' : '' }}"
                   title="Unidades con los filtros aplicados ({{ $qtyTotals['rows'] }} {{ $qtyTotals['rows'] === 1 ? 'fila' : 'filas' }}). Clic: todos los estados.">
                    <i class="bi bi-boxes"></i> Total <span class="chip-count">{{ $fmtQty($qtyTotals['total']) }}</span>
                </a>
                @foreach($statusOpts as $val => $opt)
                    <label class="chip js-filter-chip {{ in_array($val, $statuses) ? 'is-active' : '' }}" style="--branch-color: {{ $opt['color'] }}; cursor:pointer;">
                        <input type="checkbox" name="statuses[]" value="{{ $val }}" class="d-none" @checked(in_array($val, $statuses))>
                        <i class="bi bi-{{ $opt['icon'] }}"></i> {{ $opt['label'] }}
                        <span class="chip-count">{{ $fmtQty($qtyTotals['by_state'][$val] ?? 0) }}</span>
                    </label>
                @endforeach
            </div>

            <div class="chip-row mb-2">
                <span class="chip-row-label"><i class="bi bi-stack me-1"></i>Disponibilidad:</span>
                @foreach($stockOpts as $val => $opt)
                    <label class="chip js-filter-chip {{ $hasStock === (string) $val ? 'is-active' : '' }}" style="--branch-color: {{ $opt['color'] }}; cursor:pointer;">
                        <input type="radio" name="has_stock" value="{{ $val }}" class="d-none" @checked($hasStock === (string) $val)>
                        <i class="bi bi-{{ $opt['icon'] }}"></i> {{ $opt['label'] }}
                    </label>
                @endforeach
            </div>

            {{-- Cantidad (solo super admin): productos con más de N unidades en el almacén --}}
            @if(auth()->user()->is_super_admin)
                <div class="chip-row mb-2">
                    <span class="chip-row-label"><i class="bi bi-123 me-1"></i>Cantidad:</span>
                    @foreach($qtyOpts as $val => $label)
                        @php $isActive = (string) ($qtyGt ?? '') === (string) $val; @endphp
                        <label class="chip js-filter-chip {{ $isActive ? 'is-active' : '' }}" style="--branch-color: {{ $val !== '' ? '#ea580c' : '#475569' }}; cursor:pointer;">
                            <input type="radio" name="qty_gt" value="{{ $val }}" class="d-none" @checked($isActive)>
                            {{ $label }}
                        </label>
                    @endforeach
                </div>
            @endif

            <div class="chip-row">
                <span class="chip-row-label"><i class="bi bi-arrow-left-right me-1"></i>Origen:</span>
                @foreach($typeOpts as $val => $opt)
                    <label class="chip js-filter-chip {{ in_array($val, $movementTypes) ? 'is-active' : '' }}" style="--branch-color: {{ $opt['color'] }}; cursor:pointer;">
                        <input type="checkbox" name="movement_types[]" value="{{ $val }}" class="d-none" @checked(in_array($val, $movementTypes))>
                        <i class="bi bi-{{ $opt['icon'] }}"></i> {{ $opt['label'] }}
                    </label>
                @endforeach
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0 table-list">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">Producto</th>
                        <th>Código</th>
                        <th>Categoría</th>
                        <th>Almacén</th>
                        <th class="text-center">Cantidad</th>
                        <th>Estado</th>
                        <th class="text-end">Precio</th>
                        <th class="text-end pe-3">Último movimiento</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($rows as $row)
                        @php
                            $categoryColor = $row->category_color ?: '#64748B';
                            $hex = ltrim((string) $categoryColor, '#');
                            $r = strlen($hex) === 6 ? hexdec(substr($hex, 0, 2)) : 100;
                            $g = strlen($hex) === 6 ? hexdec(substr($hex, 2, 2)) : 116;
                            $b = strlen($hex) === 6 ? hexdec(substr($hex, 4, 2)) : 139;
                            $categoryBg = "rgba({$r}, {$g}, {$b}, 0.16)";
                            $categoryBorder = "rgba({$r}, {$g}, {$b}, 0.28)";
                            $detailUrl = route('inventory.product', ['productId' => $row->product_id, 'warehouseId' => $row->warehouse_id]);
                        @endphp
                        @php
                            $isOrphan = ($orphanKeys ?? collect())->contains($row->product_id . ':' . $row->warehouse_id . ':' . $row->state);
                        @endphp
                        <tr style="cursor:pointer" onclick="window.location='{{ $detailUrl }}'" title="Ver detalle">
                            <td class="ps-3">
                                <div class="fw-semibold">{{ $row->product_name }}</div>
                                @if(!$row->product_active)
                                    <span class="badge bg-secondary fs-xs">Inactivo</span>
                                @endif
                                @if($isOrphan)
                                    <span class="badge bg-warning text-dark mt-1 d-inline-flex align-items-center gap-1 fs-xs"
                                         
                                          title="Préstamo eliminado sin liberar. Entra al detalle para regularizar.">
                                        <i class="bi bi-exclamation-triangle-fill"></i> Requiere regularización
                                    </span>
                                @endif
                            </td>
                            <td class="small text-nowrap">
                                @if($row->code)<span class="code-pill">{{ $row->code }}</span>@else<span class="text-muted">—</span>@endif
                                @if($row->sku)<div class="text-muted fs-xs">{{ $row->sku }}</div>@endif
                            </td>
                            <td>
                                <span class="badge rounded-pill fw-normal fs-xs" style="padding:.2rem .48rem; background-color: {{ $categoryBg }}; color: {{ $categoryColor }}; border: 1px solid {{ $categoryBorder }};">
                                    {{ $row->category_name ?: 'Sin categoria' }}
                                </span>
                            </td>
                            <td class="small">{{ $row->warehouse_name }}</td>
                            <td class="text-center fw-semibold">
                                <span class="{{ $row->state === 'available' ? 'text-success' : 'text-muted' }}">{{ number_format($row->qty, 0) }}</span>
                                @if($row->state !== 'out' && $row->qty != $row->product_total_stock)
                                    <small class="text-muted d-block fs-xs">de {{ number_format($row->product_total_stock, 0) }} total</small>
                                @endif
                            </td>
                            <td>
                                <x-status-badge :tone="$stateTone[$row->state_color] ?? 'muted'">{{ $row->state_label }}</x-status-badge>
                            </td>
                            <td class="text-end" onclick="event.stopPropagation()">
                                @if($canEditPrice)
                                    <div class="price-edit d-inline-flex" data-product-id="{{ $row->product_id }}">
                                        <div class="input-group input-group-sm" style="width:150px;">
                                            <span class="input-group-text px-2">{{ $currencySymbol }}</span>
                                            <input type="number" step="0.01" min="0"
                                                   class="form-control form-control-sm price-input text-end no-upper"
                                                   value="{{ number_format($row->price, 2, '.', '') }}"
                                                   aria-label="Precio">
                                            <span class="input-group-text px-2 price-spinner d-none">
                                                <span class="spinner-border spinner-border-sm" style="width:.8rem;height:.8rem;"></span>
                                            </span>
                                        </div>
                                    </div>
                                @else
                                    <span class="fw-semibold text-success">{{ $currencySymbol }} {{ number_format($row->price, 2, ',', '.') }}</span>
                                @endif
                            </td>
                            <td class="text-end pe-3 text-muted small">{{ $row->last_movement_at ? \Carbon\Carbon::parse($row->last_movement_at)->format('d/m/Y') : '-' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center text-muted py-5">
                                <i class="bi bi-inbox fs-2 d-block mb-2 opacity-30"></i>
                                No hay registros para los filtros seleccionados.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($rows->hasPages())
            <div class="card-footer bg-transparent d-flex justify-content-between align-items-center flex-wrap gap-2 py-2 px-3">
                <span class="text-muted small">
                    Mostrando {{ $rows->firstItem() }}–{{ $rows->lastItem() }} de {{ $rows->total() }}
                </span>
                {{ $rows->links() }}
            </div>
        @endif
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var form = document.getElementById('filterForm');
    if (!form) return;

    // Los pills envuelven un input oculto (checkbox/radio). En vez de depender del
    // evento 'change' del input oculto (poco fiable), manejamos el clic del label:
    // alternamos el estado a mano, actualizamos el color y enviamos el formulario.
    document.querySelectorAll('.js-filter-chip').forEach(function (label) {
        label.addEventListener('click', function (e) {
            var input = label.querySelector('input');
            if (!input) return;

            e.preventDefault(); // evita el doble toggle del label nativo

            if (input.type === 'radio') {
                // Desmarcar los demás del mismo grupo (has_stock)
                form.querySelectorAll('input[name="' + input.name + '"]').forEach(function (r) {
                    r.checked = false;
                    var l = r.closest('label');
                    if (l) l.classList.remove('is-active');
                });
                input.checked = true;
                label.classList.add('is-active');
            } else {
                input.checked = !input.checked;
                label.classList.toggle('is-active', input.checked);
            }

            form.submit();
        });
    });

    // ─── Edición inline del precio (AJAX con spinner) ───────────────
    const csrfToken = '{{ csrf_token() }}';

    document.querySelectorAll('.price-edit').forEach(function (wrap) {
        const input   = wrap.querySelector('.price-input');
        const spinner = wrap.querySelector('.price-spinner');
        const pid     = wrap.dataset.productId;
        if (!input) return;

        let original = input.value;
        input.addEventListener('focus', function () { original = input.value; });

        input.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') { e.preventDefault(); input.blur(); }
        });

        input.addEventListener('change', function () {
            const val = parseFloat(input.value);
            input.classList.remove('is-saved', 'is-error');

            if (isNaN(val) || val < 0) {
                input.value = original;
                return;
            }
            // Sin cambios reales → no llamar al servidor
            if (parseFloat(original) === val) return;

            input.disabled = true;
            spinner.classList.remove('d-none');

            fetch(`{{ url('inventory/product') }}/${pid}/price`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify({ price: val }),
            })
            .then(function (r) { return r.ok ? r.json() : Promise.reject(r); })
            .then(function (data) {
                if (data.success) {
                    input.value = data.price;
                    original = data.price;
                    input.classList.add('is-saved');
                    setTimeout(function () { input.classList.remove('is-saved'); }, 1400);
                } else {
                    throw new Error('fail');
                }
            })
            .catch(function () {
                input.value = original;
                input.classList.add('is-error');
                setTimeout(function () { input.classList.remove('is-error'); }, 1800);
            })
            .finally(function () {
                input.disabled = false;
                spinner.classList.add('d-none');
            });
        });
    });
});
</script>
@endpush
