@extends('layouts.app')

@section('title', 'Compra CO-' . str_pad((string) $purchase->numero, 5, '0', STR_PAD_LEFT))

@push('styles')
<style>
    .purchase-stat { border-left: 3px solid; padding-left: 12px; }
    .purchase-stat.primary { border-color: #0d6efd; }
    .purchase-stat.success { border-color: #198754; }
    .purchase-stat.info    { border-color: #0dcaf0; }
    .purchase-stat.warning { border-color: #ffc107; }
    .purchase-stat .stat-label { font-size:var(--fs-sm); text-transform: uppercase; letter-spacing: .03em; color: #6c757d; }
    .purchase-stat .stat-value { font-size:var(--fs-lg); font-weight: 700; }

    .purchase-gallery-thumb {
        width: 80px; height: 80px; object-fit: cover;
        border-radius: 8px; border: 2px solid #e9ecef;
        cursor: pointer; transition: border-color .2s;
    }
    .purchase-gallery-thumb:hover { border-color: #0d6efd; }

    .client-avatar {
        width: 62px;
        height: 62px;
        border-radius: 18px;
        overflow: hidden;
        background: #eef5ff;
        border: 1px solid rgba(13, 110, 253, .12);
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }
    .client-avatar-img {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }
    .client-avatar i {
        font-size:var(--fs-lg);
        color: #0d6efd;
    }

    .purchase-print-card {
        border: 1px solid #d8e4f7;
        background: linear-gradient(145deg, #f7fbff 0%, #eef6ff 100%);
    }
    .purchase-print-icon {
        width: 40px;
        height: 40px;
        border-radius: 12px;
        background: linear-gradient(135deg, #e7f0ff 0%, #d8e8ff 100%);
        color: #0d6efd;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size:var(--fs-md);
    }
</style>
@endpush

@section('page')
@php
    $statusColors = [
        'completed' => 'success', 'cancelled' => 'dark',
    ];
    $statusLabels = [
        'completed' => 'Completada', 'cancelled' => 'Cancelada',
    ];

    $categoryColors = [
        1 => 'primary', 2 => 'warning', 3 => 'info', 4 => 'success',
    ];
    $categoryIcons = [
        1 => 'bi-truck', 2 => 'bi-gem', 3 => 'bi-fire', 4 => 'bi-box-seam',
    ];

    $fromContext = request('from');
    $backUrl = route('purchases.index');
    $backLabel = 'Volver a compras';
    if ($fromContext === 'client' && $purchase->client_id) {
        $backUrl = route('clients.show', $purchase->client_id);
        $backLabel = 'Volver al cliente';
    }

@endphp

{{-- Header --}}
<x-page-header :title="'Compra CO-' . str_pad((string) $purchase->numero, 5, '0', STR_PAD_LEFT)" icon="bag-check">
    <x-slot:meta>
        <span class="badge bg-{{ $statusColors[$purchase->status] ?? 'secondary' }}">
            {{ $statusLabels[$purchase->status] ?? ucfirst($purchase->status) }}
        </span>
    </x-slot:meta>
    <x-btn variant="secondary" icon="arrow-left" :href="$backUrl">{{ $backLabel }}</x-btn>
</x-page-header>

@include('printing._after-action', [
    'url' => session('print_purchase') ? route('print.receipt', ['purchase', $purchase->id]) : null,
    'default' => $printSizes['receipt'],
    'label' => 'Comprobante de la compra registrada.',
])

{{-- Print actions row --}}
<div class="row g-3 mb-4">
    <div class="col-md-6">
        <div class="card border-0 shadow-sm purchase-print-card h-100">
            <div class="card-body p-3 p-md-4 d-flex flex-column flex-md-row align-items-md-center gap-3 justify-content-between">
                <div class="d-flex align-items-start gap-3">
                    <span class="purchase-print-icon">
                        <i class="bi bi-receipt"></i>
                    </span>
                    <div>
                        <h6 class="mb-1 fw-bold">Comprobante de compra</h6>
                        <p class="text-muted small mb-0">Comprobante del pago al vendedor (ticket, media carta o carta).</p>
                    </div>
                </div>
                <x-print-menu :url="route('print.receipt', ['purchase', $purchase->id])" :default="$printSizes['receipt']" variant="primary" icon="printer-fill">Imprimir comprobante</x-print-menu>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body p-3 p-md-4 d-flex flex-column flex-md-row align-items-md-center gap-3 justify-content-between">
                <div class="d-flex align-items-start gap-3">
                    <span class="purchase-print-icon" style="background:linear-gradient(135deg,#d1f7e0 0%,#b7edca 100%);color:#155724;">
                        <i class="bi bi-file-earmark-text-fill"></i>
                    </span>
                    <div>
                        <h6 class="mb-1 fw-bold">Documento Privado de Compra</h6>
                        <p class="text-muted small mb-0">Imprime el contrato legal con los datos del cliente y producto registrados.</p>
                    </div>
                </div>
                <x-print-menu :url="route('print.purchase-contract', $purchase)" :default="$printSizes['contract']" variant="success" icon="printer-fill">Imprimir documento</x-print-menu>
            </div>
        </div>
    </div>
</div>

{{-- Stats bar --}}
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="purchase-stat primary">
            <div class="stat-label">Monto de compra</div>
            <div class="stat-value text-primary">{{ $currencySymbol }} {{ number_format((float) $purchase->amount, 2) }}</div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="purchase-stat success">
            <div class="stat-label">Fecha de compra</div>
            <div class="stat-value text-success">{{ $purchase->purchase_date ? \Carbon\Carbon::parse($purchase->purchase_date)->format('d/m/Y') : '-' }}</div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="purchase-stat info">
            <div class="stat-label">Sucursal</div>
            <div class="stat-value text-info">{{ $purchase->branch?->name ?? '-' }}</div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="purchase-stat warning">
            <div class="stat-label">Categoría</div>
            <div class="stat-value text-warning">
                <i class="bi {{ $categoryIcons[(int) $purchase->credit_category_id] ?? 'bi-tag' }} me-1"></i>
                {{ $purchase->creditCategory?->name ?? '-' }}
            </div>
        </div>
    </div>
</div>

{{-- Detail cards --}}
<div class="row g-4 mb-4">
    {{-- Client info --}}
    <div class="col-md-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <h6 class="fw-bold mb-3"><i class="bi bi-person-fill text-primary me-1"></i> Vendedor / Cliente</h6>
                @if($purchase->client)
                    <div class="d-flex align-items-start gap-3 mb-3">
                        <div class="client-avatar bg-light rounded-3 d-flex align-items-center justify-content-center flex-shrink-0">
                            @if($purchase->client->photo_url)
                                <img src="{{ $purchase->client->photo_url }}" alt="{{ $purchase->client->name }}" class="client-avatar-img">
                            @else
                                <i class="bi bi-person-fill text-primary"></i>
                            @endif
                        </div>
                        <div>
                            <div class="mb-1"><strong>{{ $purchase->client->name }}</strong></div>
                            <div class="text-muted small">{{ $purchase->client->email ?? $purchase->client->phone ?? 'Cliente registrado' }}</div>
                        </div>
                    </div>
                    <div class="small text-muted mb-1"><i class="bi bi-card-text me-1"></i> {{ $purchase->client->id_number ?? '-' }}</div>
                    <div class="small text-muted mb-1"><i class="bi bi-telephone me-1"></i> {{ $purchase->client->phone ?? '-' }}</div>
                    <div class="small text-muted mb-1"><i class="bi bi-envelope me-1"></i> {{ $purchase->client->email ?? '-' }}</div>
                    <div class="small text-muted"><i class="bi bi-geo-alt me-1"></i> {{ $purchase->client->address ?? '-' }}</div>
                @else
                    <p class="text-muted small mb-0">Sin cliente registrado.</p>
                @endif
            </div>
        </div>
    </div>

    {{-- Product details --}}
    <div class="col-md-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <h6 class="fw-bold mb-3"><i class="bi bi-box-seam text-success me-1"></i> Producto</h6>
                <div class="row g-2 small">
                    <div class="col-5"><span class="text-muted">Nombre:</span></div>
                    <div class="col-7 fw-semibold">{{ $purchase->product?->name ?? '-' }}</div>
                    @if($purchase->product?->code)
                        <div class="col-5"><span class="text-muted">Código:</span></div>
                        <div class="col-7 fw-semibold">{{ $purchase->product->code }}</div>
                    @endif

                    @if($purchase->product?->brand)
                        <div class="col-5"><span class="text-muted">Marca:</span></div>
                        <div class="col-7 fw-semibold">{{ $purchase->product->brand }}</div>
                    @endif

                    @if($purchase->product?->model_year)
                        <div class="col-5"><span class="text-muted">Modelo (año):</span></div>
                        <div class="col-7 fw-semibold">{{ $purchase->product->model_year }}</div>
                    @endif

                    @if($purchase->product?->plate)
                        <div class="col-5"><span class="text-muted">Placa:</span></div>
                        <div class="col-7 fw-semibold">{{ $purchase->product->plate }}</div>
                    @endif

                    @if($purchase->product?->chassis)
                        <div class="col-5"><span class="text-muted">Chasis:</span></div>
                        <div class="col-7 fw-semibold">{{ $purchase->product->chassis }}</div>
                    @endif

                    @if($purchase->product?->serial_number)
                        <div class="col-5"><span class="text-muted">Serial:</span></div>
                        <div class="col-7 fw-semibold">{{ $purchase->product->serial_number }}</div>
                    @endif

                    @if($purchase->product?->item_type)
                        <div class="col-5"><span class="text-muted">Tipo:</span></div>
                        <div class="col-7 fw-semibold">{{ $purchase->product->item_type }}</div>
                    @endif

                    @if($purchase->product?->karat)
                        <div class="col-5"><span class="text-muted">Kilataje:</span></div>
                        <div class="col-7 fw-semibold">{{ $purchase->product->karat }}</div>
                    @endif

                    @if($purchase->product?->price && (float) $purchase->product->price > 0)
                        <div class="col-5"><span class="text-muted">Precio ref.:</span></div>
                        <div class="col-7 fw-semibold">{{ $currencySymbol }} {{ number_format((float) $purchase->product->price, 2) }}</div>
                    @endif

                    @if($purchase->product?->description)
                        <div class="col-12 mt-2">
                            <span class="text-muted d-block mb-1">Detalles:</span>
                            <div class="bg-light rounded p-2 small">{{ $purchase->product->description }}</div>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- Purchase info --}}
    <div class="col-md-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <h6 class="fw-bold mb-3"><i class="bi bi-info-circle text-warning me-1"></i> Información</h6>
                <div class="row g-2 small">
                    <div class="col-5"><span class="text-muted">Creado por:</span></div>
                    <div class="col-7 fw-semibold">{{ $purchase->createdBy?->name ?? '-' }}</div>

                    <div class="col-5"><span class="text-muted">Fecha registro:</span></div>
                    <div class="col-7 fw-semibold">{{ $purchase->created_at?->format('d/m/Y H:i') }}</div>

                    @if($purchase->cashRegister)
                        <div class="col-5"><span class="text-muted">Caja:</span></div>
                        <div class="col-7 fw-semibold">{{ $purchase->cashRegister->name }}</div>
                    @endif

                    @if($purchase->cashRegisterSession)
                        <div class="col-5"><span class="text-muted">Sesión:</span></div>
                        <div class="col-7 fw-semibold">#{{ $purchase->cashRegisterSession->id }}</div>
                    @endif

                    @if($purchase->notes)
                        <div class="col-12 mt-2">
                            <span class="text-muted d-block mb-1">Notas:</span>
                            <div class="bg-light rounded p-2 small">{{ $purchase->notes }}</div>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Image gallery --}}
@if($purchase->images->isNotEmpty())
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body">
        <h6 class="fw-bold mb-3"><i class="bi bi-images text-info me-1"></i> Fotos e Imágenes</h6>
        <div class="d-flex flex-wrap gap-2">
            @foreach($purchase->images as $image)
                <a href="{{ asset('storage/' . $image->path) }}" target="_blank" title="{{ $image->original_name }}">
                    <img src="{{ asset('storage/' . $image->path) }}"
                        alt="{{ $image->original_name }}"
                        class="purchase-gallery-thumb">
                </a>
            @endforeach
        </div>
    </div>
</div>
@endif

{{-- Delete action --}}
@php
    $canDeletePurchase = auth()->user()->is_super_admin
        || auth()->user()->hasPermissionInCompany('purchases.delete', auth()->user()->getCurrentCompany());
@endphp
@if($canDeletePurchase)
<div class="card border-0 shadow-sm mb-4 border-danger">
    <div class="card-body d-flex align-items-center justify-content-between flex-wrap gap-2">
        <div>
            <h6 class="fw-bold mb-1 text-danger"><i class="bi bi-trash3 me-1"></i> Eliminar compra</h6>
            <p class="small text-muted mb-0">
                Se devolverán <strong>{{ $currencySymbol }} {{ number_format((float) $purchase->amount, 2) }}</strong> a tu caja aperturada
                y el producto <strong>saldrá del inventario</strong>. Necesitas una caja abierta.
            </p>
        </div>
        <form action="{{ route('purchases.destroy', $purchase) }}" method="POST"
            onsubmit="return confirm('¿Eliminar esta compra? {{ $currencySymbol }} {{ number_format((float) $purchase->amount, 2) }} volverán a tu caja y el producto saldrá del inventario.');">
            @csrf @method('DELETE')
            <x-btn variant="outline-danger" type="submit" icon="trash3">Eliminar</x-btn>
        </form>
    </div>
</div>
@endif

@endsection

