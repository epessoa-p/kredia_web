@extends('layouts.app')

@section('title', 'Préstamo PR-' . str_pad((string) $loan->numero, 5, '0', STR_PAD_LEFT))

@push('styles')
<style>
    .cs-client-link { border-radius: 10px; padding: 4px; margin: -4px; transition: background-color .15s ease; }
    a:hover .cs-client-link { background-color: rgba(13, 110, 253, .06); }
    .loan-stat { border-left: 3px solid; padding-left: 12px; }
    .loan-stat.primary { border-color: #0d6efd; }
    .loan-stat.success { border-color: #198754; }
    .loan-stat.danger { border-color: #dc3545; }
    .loan-stat.warning { border-color: #ffc107; }
    .loan-stat .stat-label { font-size: var(--fs-xs); text-transform: uppercase; letter-spacing: .03em; color: #6c757d; }
    .loan-stat .stat-value { font-size: var(--fs-lg); font-weight: 700; }

    /* ── Improved tab styling ─────────────────── */
    /* Gallery thumbnails */
    .loan-gallery-thumb {
        width: 80px; height: 80px; object-fit: cover;
        border-radius: 8px; border: 2px solid #e9ecef;
        cursor: pointer; transition: border-color .2s;
    }
    .loan-gallery-thumb:hover { border-color: #0d6efd; }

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
        font-size: var(--fs-lg);
        color: #0d6efd;
    }

    /* Interest period cards */
    .interest-period-card {
        border-radius: 12px;
        border: 1px solid #e9ecef;
        transition: box-shadow .2s;
    }
    .interest-period-card:hover { box-shadow: 0 2px 8px rgba(0,0,0,.08); }
    /* Interés eliminado: se atenúa la tarjeta, pero el dato de quién lo eliminó queda legible */
    .interest-period-card--trashed { background: #fafafa; }
    .interest-period-card--trashed > *:not(.interest-deleted-info) { opacity: .55; }
    .interest-deleted-info {
        font-size: var(--fs-xs); line-height: 1.5;
        background: #fff5f5; border: 1px dashed #f1aeb5; border-radius: 8px;
        padding: 6px 8px; color: #495057;
    }
    .interest-deleted-info i { color: #dc3545; }
    .interest-restored-info {
        font-size: var(--fs-xs); color: #166534;
        background: #f0fdf4; border: 1px dashed #86efac; border-radius: 8px; padding: 4px 8px;
    }
    .interest-period-card .period-badge {
        width: 36px; height: 36px;
        border-radius: 50%; display: flex;
        align-items: center; justify-content: center;
        font-weight: 700; font-size: var(--fs-base);
    }

    /* Signature pads */
    .signature-canvas {
        width: 100%; height: 120px;
        border: 1px dashed #adb5bd;
        border-radius: 8px;
        background: #fff;
        cursor: crosshair;
    }

    /* Penalty alert */
    .penalty-alert { animation: pulse-border 2s infinite; }
    @keyframes pulse-border {
        0%, 100% { border-color: #dc3545; }
        50% { border-color: #ffc107; }
    }

    .print-template-control {
        min-width: 220px;
    }

    .receipt-dropzone {
        border: 1px dashed #adb5bd;
        border-radius: 8px;
        background: #f8f9fa;
        padding: .5rem .75rem;
        text-align: center;
        cursor: pointer;
        transition: border-color .2s ease, background-color .2s ease;
    }

    .receipt-dropzone:hover,
    .receipt-dropzone.is-dragover {
        border-color: #0d6efd;
        background: #eaf2ff;
    }

    .receipt-dropzone .dropzone-file {
        display: block;
        font-size: var(--fs-xs);
        color: #0d6efd;
        margin-top: .2rem;
    }
</style>
@endpush

@section('page')
@php
    $currentCapital = $loan->getCurrentCapital();
    $unpaidInterest = $loan->getUnpaidInterestTotal();
    $liquidationAmount = $loan->getLiquidationAmount();
    $statusColors = \App\Models\Loan::STATUS_COLORS;
    $statusLabels = \App\Models\Loan::STATUS_LABELS;
    $penaltyLabels = [
        'normal' => 'Normal', 'overdue' => 'En mora', 'grace' => 'Periodo de gracia', 'defaulted' => 'Incumplido',
    ];
    $fromContext = request('from');
    $backUrl = route('loans.index');
    $backLabel = 'Volver a préstamos';
    if ($fromContext === 'client' && $loan->client_id) {
        $backUrl = route('clients.show', $loan->client_id);
        $backLabel = 'Volver al cliente';
    }
    $isReadOnlyReprintMode = $loan->status === \App\Models\Loan::STATUS_FINISHED;
    $amortizationCount = ($loan->amortizations ?? collect())->count();
    $lastLiquidationPayment = ($loan->payments ?? collect())
        ->filter(function ($payment) {
            return ($payment->payment_type ?? null) === 'mixed';
        })
        ->sortByDesc(function ($payment) {
            return $payment->payment_date ?? $payment->created_at;
        })
        ->first();
    $liquidationRecordCapital = (float) ($lastLiquidationPayment?->capital ?? $currentCapital);
    $liquidationRecordInterest = (float) ($lastLiquidationPayment?->interest ?? $unpaidInterest);
    $liquidationRecordAmount = (float) ($lastLiquidationPayment?->amount ?? $liquidationAmount);
    $oldestPendingInterestId = optional(($loan->interestPayments ?? collect())->filter(fn($ip) => !$ip->trashed())->where('status', '!=', 'paid')->sortBy('period_number')->first())->id;
    $oldestPendingInterestPeriod = optional(($loan->interestPayments ?? collect())->filter(fn($ip) => !$ip->trashed())->where('status', '!=', 'paid')->sortBy('period_number')->first())->period_number;
    $isReadOnly = $loan->trashed();
    // Un préstamo INCUMPLIDO queda de solo lectura: venció la mora y la prenda
    // pasó a estar disponible para la venta; no se registran más pagos.
    $isDefaulted = $loan->status === \App\Models\Loan::STATUS_DEFAULTED;
    $actionsLocked = $isReadOnlyReprintMode || $isReadOnly || $isDefaulted;
@endphp

{{-- Header --}}
<x-page-header title="Préstamo PR-{{ str_pad((string) $loan->numero, 5, '0', STR_PAD_LEFT) }}" icon="cash-coin" :subtitle="$loan->client?->name">
    <x-slot:meta>
        <x-status-badge :status="$loan->status" />
        @if($loan->penalty_status !== 'normal' && ($penaltyLabels[$loan->penalty_status] ?? '') !== ($statusLabels[$loan->status] ?? ''))
            <x-status-badge tone="danger">{{ $penaltyLabels[$loan->penalty_status] ?? $loan->penalty_status }}</x-status-badge>
        @endif
    </x-slot:meta>
        @php
            // Recordatorio por WhatsApp con el monto vencido / por vencer (abre el chat, sin configuración).
            $waCompany = $loan->company;
            $waMessage = $waCompany && !$loan->trashed() ? app(\App\Services\Notifications\PaymentReminderService::class)->manualMessage($loan, $waCompany) : null;
            $waUrl = $waMessage ? app(\App\Services\Notifications\WhatsAppService::class)->chatLink($loan->client?->phone, $waMessage) : null;
        @endphp
        @if($waUrl)
            <x-btn variant="success" icon="whatsapp" :href="$waUrl" target="_blank" rel="noopener">Recordar</x-btn>
        @endif
        @php
            $canEditPermission = auth()->user()->hasPermissionInCompany('loans.edit', auth()->user()->getCurrentCompany());
            // Motivo por el que no se puede editar (para explicarlo en vez de ocultar el botón).
            $editBlockedReason = match (true) {
                $isDefaulted => 'No se puede editar: el préstamo está incumplido.',
                !in_array($loan->status, \App\Models\Loan::OPEN_STATUSES, true) => 'No se puede editar: el préstamo está ' . mb_strtolower($statusLabels[$loan->status] ?? $loan->status) . '.',
                !($canEdit ?? false) => 'No se puede editar: el préstamo ya tiene pagos, intereses pagados o amortizaciones registrados.',
                default => null,
            };
        @endphp
        @if(!$isReadOnly && $canEditPermission)
            @if($editBlockedReason)
                <span class="d-inline-block" tabindex="0" title="{{ $editBlockedReason }}">
                    <x-btn variant="secondary" icon="lock" disabled style="pointer-events:none;">Editar</x-btn>
                </span>
            @else
                <x-btn variant="outline-primary" icon="pencil-square" :href="route('loans.edit', $loan)">Editar</x-btn>
            @endif
        @endif
        @if(!$loan->trashed() && (auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('loans.delete', auth()->user()->getCurrentCompany())))
        <x-btn variant="outline-danger" icon="trash" data-bs-toggle="modal" data-bs-target="#deleteLoanModal">Eliminar</x-btn>
        @endif
        <x-btn variant="secondary" icon="arrow-left" :href="$backUrl">{{ $backLabel }}</x-btn>
</x-page-header>

@include('printing._after-action', [
    'url' => session('print_payment_id') ? route('print.receipt', ['loan-payment', session('print_payment_id')]) : null,
    'default' => $printSizes['receipt'],
    'label' => 'Recibo del pago registrado.',
])

{{-- Banner de solo lectura (préstamo eliminado) --}}
@if($isReadOnly)
<div class="alert alert-secondary d-flex align-items-start gap-2 mb-4" style="border-left:4px solid #6c757d;">
    <i class="bi bi-trash3-fill fs-4 text-secondary"></i>
    <div>
        <strong>Préstamo eliminado — vista de solo lectura</strong>
        <div class="small text-muted">No se pueden registrar pagos, amortizaciones, liquidaciones ni ediciones. Solo consulta e impresión.</div>
        @php
            $deletionNote = null;
            if ($loan->notes && \Illuminate\Support\Str::contains($loan->notes, '[Eliminado]')) {
                $deletionNote = trim(\Illuminate\Support\Str::after($loan->notes, '[Eliminado]'));
            }
            $deletedByName = $loan->deletedBy?->personal?->full_name ?? $loan->deletedBy?->name;
        @endphp
        <div class="small mt-1">
            <i class="bi bi-person-badge me-1" style="color:#6f42c1;"></i>
            <span class="fw-semibold">Eliminado por:</span>
            {{ $deletedByName ?? 'usuario no registrado' }}
            @if($loan->deleted_at)
                · {{ $loan->deleted_at->format('d/m/Y H:i') }}
            @endif
        </div>
        @if($deletionNote)
            <div class="small mt-1"><span class="fw-semibold">Motivo:</span> {{ $deletionNote }}</div>
        @endif
    </div>
</div>
@endif

{{-- Banner de solo lectura (préstamo incumplido) --}}
@if($isDefaulted && !$isReadOnly)
<div class="alert alert-danger d-flex align-items-start gap-2 mb-4" style="border-left:4px solid #dc3545;">
    <i class="bi bi-lock-fill fs-4 text-danger"></i>
    <div>
        <strong>Préstamo incumplido — vista de solo lectura</strong>
        <div class="small">Venció el periodo de mora. La prenda pasó a estar disponible para la venta y ya no se registran pagos, amortizaciones ni liquidaciones. Solo consulta e impresión.</div>
    </div>
</div>
@endif

{{-- Penalty alert --}}
@if($loan->penalty_status !== 'normal')
<div class="alert alert-danger penalty-alert d-flex align-items-center gap-2 mb-4" style="border-width:2px;">
    <i class="bi bi-exclamation-triangle-fill fs-4"></i>
    <div>
        <strong>Préstamo en {{ $penaltyLabels[$loan->penalty_status] ?? 'alerta' }}</strong>
        @if((float) $loan->penalty_amount > 0)
            — Multa aplicada: <strong>{{ $currencySymbol }} {{ number_format((float) $loan->penalty_amount, 2) }}</strong>
        @endif
        @if($loan->penalty_status === 'defaulted')
            <br><small class="text-muted">El producto pasa a estado de venta si no se liquida.</small>
        @endif
    </div>
</div>
@endif

{{-- Stats bar --}}
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="loan-stat primary">
            <div class="stat-label">Capital inicial</div>
            <div class="stat-value text-primary">{{ $currencySymbol }} {{ number_format((float) $loan->amount, 2) }}</div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="loan-stat warning">
            <div class="stat-label">Capital vigente</div>
            <div class="stat-value text-warning">{{ $currencySymbol }} {{ number_format($currentCapital, 2) }}</div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="loan-stat success">
            <div class="stat-label">Total pagado</div>
            <div class="stat-value text-success">{{ $currencySymbol }} {{ number_format((float) $loan->total_paid, 2) }}</div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="loan-stat danger">
            <div class="stat-label">Para liquidar</div>
            <div class="stat-value text-danger">{{ $currencySymbol }} {{ number_format($liquidationAmount, 2) }}</div>
        </div>
    </div>
</div>

{{-- Detail cards --}}
<div class="row g-4 mb-4">
    {{-- Client info --}}
    <div class="col-md-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h6 class="fw-bold mb-0"><i class="bi bi-person-fill text-mod me-1"></i> Cliente</h6>
                    @if($loan->client)
                        <x-btn variant="outline-primary" icon="box-arrow-up-right" :href="route('clients.show', $loan->client)" title="Ir a la ficha del cliente">Ver cliente</x-btn>
                    @endif
                </div>
                @if($loan->client)
                    <a href="{{ route('clients.show', $loan->client) }}" class="text-decoration-none text-reset">
                    <div class="d-flex align-items-start gap-3 mb-3 cs-client-link">
                        <div class="client-avatar bg-light rounded-3 d-flex align-items-center justify-content-center flex-shrink-0">
                            @if($loan->client->photo_url)
                                <img src="{{ $loan->client->photo_url }}" alt="{{ $loan->client->name }}" class="client-avatar-img">
                            @else
                                <i class="bi bi-person-fill text-primary"></i>
                            @endif
                        </div>
                        <div>
                            <div class="mb-1"><strong>{{ $loan->client->name }}</strong> <i class="bi bi-chevron-right text-primary fs-xs" ></i></div>
                            <div class="text-muted small">{{ $loan->client->email ?? $loan->client->phone ?? 'Cliente registrado' }}</div>
                        </div>
                    </div>
                    </a>
                    <div class="small text-muted mb-1"><i class="bi bi-card-text me-1"></i> {{ $loan->client->id_number ?? '-' }}</div>
                    <div class="small text-muted mb-1"><i class="bi bi-telephone me-1"></i> {{ $loan->client->phone ?? '-' }}</div>
                    <div class="small text-muted mb-1"><i class="bi bi-envelope me-1"></i> {{ $loan->client->email ?? '-' }}</div>
                    <div class="small text-muted"><i class="bi bi-geo-alt me-1"></i> {{ $loan->client->address ?? '-' }}</div>
                @else
                    <p class="text-muted small mb-0">Sin cliente registrado.</p>
                @endif
            </div>
        </div>
    </div>

    {{-- Loan details --}}
    <div class="col-md-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <h6 class="fw-bold mb-3"><i class="bi bi-wallet2 text-success me-1"></i> Condiciones</h6>
                <div class="row g-2 small">
                    <div class="col-6"><span class="text-muted">Producto:</span></div>
                    <div class="col-6 fw-semibold">{{ $loan->product?->name ?? '-' }}</div>
                    @if($loan->product?->code)
                        <div class="col-6"><span class="text-muted">Código producto:</span></div>
                        <div class="col-6 fw-semibold">{{ $loan->product->code }}</div>
                    @endif
                    <div class="col-6"><span class="text-muted">Categoría:</span></div>
                    <div class="col-6 fw-semibold">{{ $loan->creditCategory?->name ?? '-' }}</div>
                    <div class="col-6"><span class="text-muted">Tasa de interés:</span></div>
                    <div class="col-6 fw-semibold">{{ $loan->interest_rate }}%</div>
                    <div class="col-6"><span class="text-muted">Periodicidad:</span></div>
                    <div class="col-6 fw-semibold">{{ ['monthly' => 'Mensual', 'quarterly' => 'Trimestral', 'semiannual' => 'Semestral', 'annual' => 'Anual'][$loan->interest_period] ?? 'Mensual' }}</div>
                    <div class="col-6"><span class="text-muted">Plazo límite:</span></div>
                    <div class="col-6 fw-semibold">{{ $loan->term_months }} meses</div>
                    <div class="col-6"><span class="text-muted">Interés por periodo:</span></div>
                    <div class="col-6 fw-semibold text-info">{{ $currencySymbol }} {{ number_format($loan->calculatePeriodInterest(), 2) }}</div>
                </div>
            </div>
        </div>
    </div>

    {{-- Status / dates --}}
    <div class="col-md-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <h6 class="fw-bold mb-3"><i class="bi bi-calendar3 text-warning me-1"></i> Información</h6>
                <div class="row g-2 small">
                    <div class="col-6"><span class="text-muted">Inicio:</span></div>
                    <div class="col-6 fw-semibold">{{ $loan->start_date?->format('d/m/Y') ?? '-' }}</div>
                    <div class="col-6"><span class="text-muted">Vence:</span></div>
                    <div class="col-6 fw-semibold">{{ $loan->end_date?->format('d/m/Y') ?? '-' }}</div>
                    <div class="col-6"><span class="text-muted">Creado por:</span></div>
                    <div class="col-6 fw-semibold">{{ $loan->createdBy?->name ?? '-' }}</div>
                    <div class="col-6"><span class="text-muted">Fecha creación:</span></div>
                    <div class="col-6 fw-semibold">{{ $loan->created_at?->format('d/m/Y H:i') }}</div>
                    @if($loan->cashRegister)
                    <div class="col-6"><span class="text-muted">Desembolsado desde:</span></div>
                    <div class="col-6 fw-semibold">{{ $loan->cashRegister->name }} · Sesión #{{ $loan->cash_register_session_id }}</div>
                    @endif
                    @php $collateralStatus = $loan->collateral->first()?->status; @endphp
                    <div class="col-6"><span class="text-muted">Prenda:</span></div>
                    <div class="col-6">
                        @if($collateralStatus === 'retained')
                            <span class="badge bg-info">En préstamo</span>
                        @elseif($collateralStatus === 'stored')
                            <span class="badge bg-warning text-dark">En retención (mora)</span>
                        @elseif($collateralStatus === 'sellable')
                            <span class="badge bg-success">Disponible</span>
                        @elseif($collateralStatus === 'released')
                            <span class="badge bg-success">Liberada</span>
                        @elseif($collateralStatus === 'sold')
                            <span class="badge bg-dark">Vendida</span>
                        @else
                            <span class="badge bg-secondary">Sin prenda</span>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Photos gallery --}}
@if($loan->images->count())
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body">
        <h6 class="fw-bold mb-3"><i class="bi bi-images text-mod me-1"></i> Fotos del préstamo ({{ $loan->images->count() }})</h6>
        <div class="d-flex flex-wrap gap-2">
            @foreach($loan->images as $img)
                <a href="{{ asset('storage/' . $img->path) }}" target="_blank">
                    <img src="{{ asset('storage/' . $img->path) }}" alt="{{ $img->original_name }}" class="loan-gallery-thumb" title="{{ $img->original_name }}">
                </a>
            @endforeach
        </div>
    </div>
</div>
@endif

{{-- Payments history --}}
@if($loan->payments->count() > 0)
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body">
        <h6 class="fw-bold mb-3"><i class="bi bi-receipt text-info me-1"></i> Historial de pagos ({{ $loan->payments->count() }})</h6>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Fecha</th>
                        <th>Tipo</th>
                        <th>Monto</th>
                        <th>Capital</th>
                        <th>Interés</th>
                        <th>Registrado por</th>
                        <th>Referencia</th>
                        <th class="text-end">Recibo</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($loan->payments as $payment)
                        <tr>
                            <td>{{ $payment->payment_date->format('d/m/Y') }}</td>
                            <td>
                                @if($payment->payment_type === 'interest')
                                    <span class="badge bg-info">Interés</span>
                                @elseif($payment->payment_type === 'capital')
                                    <span class="badge bg-primary">Capital</span>
                                @elseif($payment->payment_type === 'penalty')
                                    <span class="badge bg-danger">Multa</span>
                                @else
                                    <span class="badge bg-secondary">Mixto</span>
                                @endif
                            </td>
                            <td class="fw-semibold">{{ $currencySymbol }} {{ number_format((float) $payment->amount, 2) }}</td>
                            <td>{{ $currencySymbol }} {{ number_format((float) ($payment->capital ?? 0), 2) }}</td>
                            <td>{{ $currencySymbol }} {{ number_format((float) ($payment->interest ?? 0), 2) }}</td>
                            <td>
                                @php $paymentBy = $payment->registeredBy?->personal?->full_name ?? $payment->registeredBy?->name; @endphp
                                @if($paymentBy)
                                    <span class="text-muted d-inline-flex align-items-center gap-1 fs-xs"  title="Registrado por">
                                        <i class="bi bi-person-badge" style="color:#6f42c1;"></i>{{ $paymentBy }}
                                    </span>
                                @else
                                    <span class="text-muted">-</span>
                                @endif
                            </td>
                            <td class="text-muted">{{ $payment->reference ?? '-' }}</td>
                            <td class="text-end"><x-print-menu :url="route('print.receipt', ['loan-payment', $payment->id])" :default="$printSizes['receipt']" icon-only label="Imprimir recibo" /></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
@endif

{{-- ── Action Tabs ─────────────────────────────────────────── --}}
@if(in_array($loan->status, array_merge(\App\Models\Loan::OPEN_STATUSES, [\App\Models\Loan::STATUS_FINISHED]), true))
<div class="card border-0 shadow-sm">
    <div class="card-header bg-white pb-0 pt-3 px-3">
        @if($isReadOnlyReprintMode)
            <div class="alert alert-info border-0 shadow-sm py-2 px-3 mb-3 d-flex align-items-center justify-content-between flex-wrap gap-2">
                <div class="small mb-0">
                    <i class="bi bi-printer-fill me-1"></i>
                    <strong>Modo reimpresión activo:</strong> este préstamo está liquidado y los tabs se muestran para reimprimir boletas y recibos.
                </div>
                <span class="badge bg-primary-subtle text-primary border border-primary-subtle">Solo lectura</span>
            </div>
        @endif
        <ul class="nav k-tabs" id="loanActionTabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active" id="tab-contract" data-bs-toggle="tab" data-bs-target="#pane-contract" type="button" role="tab">
                    <i class="bi bi-file-earmark-text me-1"></i> Contrato
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="tab-interest" data-bs-toggle="tab" data-bs-target="#pane-interest" type="button" role="tab">
                    <i class="bi bi-percent me-1"></i> Interés
                    @php $pendingInterests = $loan->interestPayments->filter(fn($ip) => !$ip->trashed())->where('status', 'pending')->count(); @endphp
                    @if($pendingInterests > 0)
                        <span class="badge bg-danger rounded-pill ms-1">{{ $pendingInterests }}</span>
                    @endif
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="tab-amortize" data-bs-toggle="tab" data-bs-target="#pane-amortize" type="button" role="tab">
                    <i class="bi bi-graph-down-arrow me-1"></i> Amortizar
                    <span class="badge bg-primary rounded-pill ms-1">{{ $amortizationCount }}</span>
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="tab-liquidate" data-bs-toggle="tab" data-bs-target="#pane-liquidate" type="button" role="tab">
                    <i class="bi bi-check2-all me-1"></i> Liquidar
                </button>
            </li>
            @if(!$isReadOnlyReprintMode && !$isReadOnly)
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="tab-penalty" data-bs-toggle="tab" data-bs-target="#pane-penalty" type="button" role="tab">
                        <i class="bi bi-exclamation-triangle me-1"></i> Multa
                        @if($loan->penalty_status !== 'normal')
                            <span class="badge bg-danger rounded-pill ms-1"><i class="bi bi-exclamation-lg"></i></span>
                        @endif
                    </button>
                </li>
            @endif
        </ul>
    </div>
    <div class="card-body pt-4">
        <div class="tab-content" id="loanActionTabsContent">

            {{-- ═══ Tab: Contrato ═══ --}}
            <div class="tab-pane fade show active" id="pane-contract" role="tabpanel">
                @php $contract = $loan->contract; @endphp
                <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                    <h6 class="fw-bold mb-0"><i class="bi bi-file-earmark-text text-mod me-1"></i> Contrato del préstamo</h6>
                    <div class="d-flex gap-2 flex-wrap">
                        <x-print-menu :url="route('print.loan-contract', $loan)" :default="$printSizes['contract']" variant="success" icon="printer-fill">Imprimir contrato</x-print-menu>
                        <x-btn variant="secondary" icon="pencil-square" :href="route('loans.contract.edit', $loan)">{{ $isReadOnly ? 'Ver firmas y adjuntos' : 'Personalizar, firmar y adjuntar' }}</x-btn>
                    </div>
                </div>
                <x-callout tone="info" class="mb-3">
                    El contrato usa la plantilla única de la empresa (<a href="{{ route('print-settings.edit', ['doc' => 'loan_contract']) }}">Plantillas de impresión</a>) con los datos de este préstamo.
                    @if(trim((string) $contract?->body) !== '')<br><strong>Este préstamo tiene un texto personalizado.</strong>@endif
                    @if($contract?->client_signature_path || $contract?->lender_signature_path)<br>Firmas guardadas: {{ collect([$contract->client_signature_path ? 'cliente' : null, $contract->lender_signature_path ? 'empresa' : null])->filter()->join(' y ') }}.@endif
                </x-callout>
                @if($contract?->attachments?->count())
                    <div class="mb-2">
                        <span class="fs-sm fw-semibold me-1">Adjuntos:</span>
                        @foreach($contract->attachments as $file)
                            <span class="badge bg-light text-dark border me-1"><a href="{{ asset('storage/' . $file->file_path) }}" target="_blank">{{ $file->file_name }}</a></span>
                        @endforeach
                    </div>
                @endif
                @if(trim(strip_tags((string) $contract?->content)) !== '')
                    <a href="{{ route('loans.contract.previous', $loan) }}" target="_blank" class="fs-sm"><i class="bi bi-clock-history"></i> Ver la versión anterior guardada del contrato</a>
                @endif
            </div>

            {{-- ═══ Tab: Interés ═══ --}}
            <div class="tab-pane fade" id="pane-interest" role="tabpanel">
                {{-- Resumen --}}
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h6 class="fw-bold mb-0"><i class="bi bi-percent text-info me-1"></i> Interés del préstamo</h6>
                </div>
                <div class="row g-3 mb-4">
                    <div class="col-md-3">
                        <div class="card border-0 bg-light text-center p-3">
                            <small class="text-muted text-uppercase fs-xs" >Capital vigente</small>
                            <div class="fw-bold fs-5 text-primary">{{ $currencySymbol }} {{ number_format($currentCapital, 2) }}</div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card border-0 bg-light text-center p-3">
                            <small class="text-muted text-uppercase fs-xs" >Tasa interés</small>
                            <div class="fw-bold fs-5">{{ $loan->interest_rate }}%</div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card border-0 bg-light text-center p-3">
                            <small class="text-muted text-uppercase fs-xs" >Interés actual</small>
                            <div class="fw-bold fs-5 text-info">{{ $currencySymbol }} {{ number_format($loan->calculatePeriodInterest(), 2) }}</div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card border-0 bg-light text-center p-3">
                            <small class="text-muted text-uppercase fs-xs" >Interés pendiente</small>
                            <div class="fw-bold fs-5 text-danger">{{ $currencySymbol }} {{ number_format($unpaidInterest, 2) }}</div>
                        </div>
                    </div>
                </div>

                <h6 class="fw-bold mb-3"><i class="bi bi-calendar2-check me-1"></i> Periodos de interés</h6>

                {{-- Banner estado de caja --}}
                @if(isset($activeCashSession) && $activeCashSession)
                    <div class="alert alert-success d-flex align-items-center justify-content-between py-2 px-3 mb-3 small">
                        <div><i class="bi bi-safe2-fill me-1"></i> Caja activa: <strong>{{ $activeCashSession->cashRegister?->name ?? '' }}</strong> · Aperturada: {{ $activeCashSession->opened_at?->format('d/m/Y H:i') }}</div>
                        <span class="badge bg-success-subtle text-success border border-success-subtle">Lista para cobrar</span>
                    </div>
                @elseif(isset($cashSessionError))
                    <div class="alert alert-danger d-flex align-items-center py-2 px-3 mb-3 small">
                        <i class="bi bi-exclamation-octagon me-2 flex-shrink-0"></i>
                        {{ $cashSessionError }}
                    </div>
                @endif

                @if($loan->interestPayments->isEmpty())
                    <div class="alert alert-info small"><i class="bi bi-info-circle me-1"></i> No hay periodos de interés generados aún.</div>
                @else
                    @php
                        // Periodos con interés activo: los eliminados "al editar" de esos periodos
                        // ya fueron reemplazados y no se muestran (evita duplicados confusos).
                        $activePeriodNumbers = $loan->interestPayments->filter(fn ($i) => !$i->trashed())->pluck('period_number')->all();
                        // Restaurar: con permiso y solo en préstamos activos o en mora.
                        $canRestoreInterest = !$isReadOnly && !$isDefaulted
                            && in_array($loan->status, \App\Models\Loan::OPEN_STATUSES, true)
                            && auth()->user()->hasPermissionInCompany('loans.interest.restore', auth()->user()->getCurrentCompany());
                    @endphp
                    <div class="row g-3">
                        @foreach($loan->interestPayments->sortBy('period_number') as $ip)
                            @continue($ip->trashed() && $ip->deletion_reason === \App\Models\LoanInterestPayment::REASON_LOAN_EDITED && in_array($ip->period_number, $activePeriodNumbers))
                            @php
                                $isPaid = $ip->status === 'paid';
                                $isTrashed = $ip->trashed();
                                $isOverdue = !$isPaid && !$isTrashed && $ip->period_end->lt(now());
                                $remaining = $ip->getRemainingAmount();
                                $isBlockedByOlderPending = !$isPaid && !$isTrashed && $oldestPendingInterestId && (int) $oldestPendingInterestId !== (int) $ip->id;
                            @endphp
                            <div class="col-md-6 col-lg-4">
                                <div
                                    id="interest-card-{{ $ip->id }}"
                                    class="interest-period-card p-3 {{ $isTrashed ? 'border-secondary interest-period-card--trashed' : ($isPaid ? 'border-success' : ($isOverdue ? 'border-danger' : 'border-warning')) }}"
                                    data-period-number="{{ $ip->period_number }}"
                                    data-period-start="{{ $ip->period_start->format('d/m/Y') }}"
                                    data-period-end="{{ $ip->period_end->format('d/m/Y') }}"
                                    data-base-amount="{{ number_format((float) $ip->base_amount, 2, '.', '') }}"
                                    data-interest-rate="{{ number_format((float) $ip->interest_rate, 2, '.', '') }}"
                                    data-interest-amount="{{ number_format((float) $ip->interest_amount, 2, '.', '') }}"
                                    data-paid-amount="{{ number_format((float) $ip->paid_amount, 2, '.', '') }}"
                                    data-remaining="{{ number_format((float) $remaining, 2, '.', '') }}"
                                    data-status="{{ $isTrashed ? 'Eliminado' : ($isPaid ? 'Pagado' : ($isOverdue ? 'Vencido' : 'Pendiente')) }}"
                                    data-payment-method="{{ $ip->payment_method ?? '' }}"
                                    data-reference="{{ $ip->reference ?? '' }}"
                                    data-paid-at="{{ $ip->paid_at ? $ip->paid_at->format('d/m/Y H:i') : '' }}"
                                >
                                    <div class="d-flex align-items-center gap-3 mb-2">
                                        <div class="period-badge {{ $isTrashed ? 'bg-secondary text-white' : ($isPaid ? 'bg-success text-white' : ($isOverdue ? 'bg-danger text-white' : 'bg-warning text-dark')) }}">
                                            #{{ $ip->period_number }}
                                        </div>
                                        <div class="flex-grow-1">
                                            <div class="small text-muted">{{ $ip->period_start->format('d/m/Y') }} — {{ $ip->period_end->format('d/m/Y') }}</div>
                                            <div class="fw-bold">
                                                @if($isTrashed)
                                                    <span class="text-secondary"><i class="bi bi-trash me-1"></i> Eliminado</span>
                                                @elseif($isPaid)
                                                    <span class="text-success"><i class="bi bi-check-circle-fill me-1"></i> Pagado</span>
                                                @elseif($isOverdue)
                                                    <span class="text-danger"><i class="bi bi-exclamation-circle-fill me-1"></i> Vencido</span>
                                                @else
                                                    <span class="text-warning"><i class="bi bi-clock me-1"></i> Pendiente</span>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                    <div class="row g-1 small mb-2">
                                        <div class="col-6 text-muted">Base capital:</div>
                                        <div class="col-6 fw-semibold">{{ $currencySymbol }} {{ number_format((float) $ip->base_amount, 2) }}</div>
                                        <div class="col-6 text-muted">Interés ({{ $ip->interest_rate }}%):</div>
                                        <div class="col-6 fw-semibold">{{ $currencySymbol }} {{ number_format((float) $ip->interest_amount, 2) }}</div>
                                        @if((float) $ip->paid_amount > 0)
                                            <div class="col-6 text-muted">Pagado:</div>
                                            <div class="col-6 fw-semibold text-success">{{ $currencySymbol }} {{ number_format((float) $ip->paid_amount, 2) }}</div>
                                        @endif
                                        @if($isPaid && $ip->paid_at)
                                            <div class="col-6 text-muted">Fecha de pago:</div>
                                            <div class="col-6 fw-semibold text-success">{{ $ip->paid_at->format('d/m/Y H:i') }}</div>
                                        @endif
                                    </div>

                                    @if($isTrashed)
                                        @php
                                            $deleterName = $ip->deletedBy?->personal?->full_name ?? $ip->deletedBy?->name;
                                        @endphp
                                        <div class="interest-deleted-info mb-2">
                                            <div><i class="bi bi-person-x me-1"></i><span class="text-muted">Eliminado por:</span>
                                                <strong>{{ $deleterName ?? 'No registrado' }}</strong>
                                            </div>
                                            <div><i class="bi bi-calendar-x me-1"></i><span class="text-muted">Fecha:</span>
                                                {{ $ip->deleted_at?->format('d/m/Y H:i') }}
                                            </div>
                                            @if($ip->deletion_reason_label)
                                                <div><i class="bi bi-info-circle me-1"></i><span class="text-muted">Motivo:</span>
                                                    {{ $ip->deletion_reason_label }}
                                                </div>
                                            @endif
                                            @if($canRestoreInterest && !in_array($ip->period_number, $activePeriodNumbers))
                                                <form action="{{ route('loans.interest.restore', [$loan, $ip]) }}" method="POST" class="mt-1 interest-restore-form"
                                                      data-period="{{ $ip->period_number }}">
                                                    @csrf
                                                    <input type="hidden" name="from_context" value="{{ $fromContext }}">
                                                    <x-btn variant="outline-success" type="submit" icon="arrow-counterclockwise">Restaurar</x-btn>
                                                </form>
                                            @endif
                                        </div>
                                    @elseif($ip->restored_at)
                                        @php $restorerName = $ip->restoredBy?->personal?->full_name ?? $ip->restoredBy?->name; @endphp
                                        <div class="interest-restored-info mb-2">
                                            <i class="bi bi-arrow-counterclockwise me-1"></i>
                                            Restaurado por <strong>{{ $restorerName ?? '—' }}</strong> · {{ $ip->restored_at->format('d/m/Y H:i') }}
                                        </div>
                                    @endif

                                    @php $ipPayment = $loan->payments->where('payment_type', 'interest')->filter(fn ($p) => str_starts_with((string) $p->notes, 'Pago interés periodo #' . $ip->period_number . '.'))->sortByDesc('id')->first(); @endphp
                                    @if($ipPayment)
                                        <div class="mb-2">
                                            <x-print-menu :url="route('print.receipt', ['loan-payment', $ipPayment->id])" :default="$printSizes['receipt']" icon="printer-fill">Imprimir recibo</x-print-menu>
                                        </div>
                                    @endif

                                    @if(!$isPaid && !$isTrashed)
                                        @if($isBlockedByOlderPending)
                                            <div class="alert alert-warning small py-2 px-2 mb-2">
                                                <i class="bi bi-lock-fill me-1"></i>
                                                Debes pagar primero el periodo #{{ $oldestPendingInterestPeriod }}.
                                            </div>
                                        @endif
                                        @if(!$actionsLocked)
                                        <form action="{{ route('loans.interest.store', $loan) }}" method="POST" enctype="multipart/form-data" class="mt-2 interest-payment-form" data-period-number="{{ $ip->period_number }}" data-card-id="interest-card-{{ $ip->id }}">
                                            @csrf
                                            <input type="hidden" name="from_context" value="{{ $fromContext }}">
                                            <input type="hidden" name="interest_payment_id" value="{{ $ip->id }}">
                                            <input type="hidden" name="payment_method" value="efectivo">
                                            <div class="input-group input-group-sm">
                                                <span class="input-group-text">{{ $currencySymbol }}</span>
                                                <input type="number" step="0.01" name="amount" class="form-control form-control-sm" value="{{ number_format($remaining, 2, '.', '') }}" max="{{ $remaining }}" min="0.01" required {{ $isBlockedByOlderPending ? 'disabled' : '' }}>
                                                <x-btn variant="success" type="submit" icon="check-lg" title="Pagar interés" :disabled="!(isset($activeCashSession) && $activeCashSession) || $isBlockedByOlderPending">Pagar</x-btn>
                                            </div>
                                            <input type="text" name="reference" class="form-control form-control-sm mt-1" placeholder="Referencia (opcional)" {{ $isBlockedByOlderPending ? 'disabled' : '' }}>
                                        </form>
                                        @if(auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('loans.interest.delete', auth()->user()->getCurrentCompany()))
                                        <x-btn variant="outline-danger" :block="true" icon="trash"
                                                class="mt-1 ip-delete-btn"
                                                data-period="{{ $ip->period_number }}"
                                                data-action="{{ route('loans.interest.destroy', [$loan, $ip]) }}"
                                                data-from-context="{{ $fromContext }}">Eliminar periodo</x-btn>
                                        @endif
                                        @endif
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            {{-- ═══ Tab: Amortizar ═══ --}}
            <div class="tab-pane fade" id="pane-amortize" role="tabpanel">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h6 class="fw-bold mb-0"><i class="bi bi-arrow-down-circle text-mod me-1"></i> Amortización de capital</h6>
                    <div class="d-flex align-items-center gap-2">
                        @php $lastAmortization = $loan->payments->where('payment_type', 'capital')->sortByDesc('id')->first(); @endphp
                        @if($lastAmortization)
                            <x-print-menu :url="route('print.receipt', ['loan-payment', $lastAmortization->id])" :default="$printSizes['receipt']" icon="printer-fill">Última amortización</x-print-menu>
                        @endif
                    </div>
                </div>
                <div class="row g-3 mb-4">
                    <div class="col-md-4">
                        <div class="card border-0 bg-light text-center p-3">
                            <small class="text-muted text-uppercase fs-xs" >Capital inicial</small>
                            <div class="fw-bold fs-5">{{ $currencySymbol }} {{ number_format((float) $loan->amount, 2) }}</div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card border-0 bg-primary bg-opacity-10 text-center p-3">
                            <small class="text-muted text-uppercase fs-xs" >Capital vigente</small>
                            <div class="fw-bold fs-5 text-primary">{{ $currencySymbol }} {{ number_format($currentCapital, 2) }}</div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card border-0 bg-light text-center p-3">
                            <small class="text-muted text-uppercase fs-xs" >Total amortizado</small>
                            <div class="fw-bold fs-5 text-success">{{ $currencySymbol }} {{ number_format((float) $loan->amount - $currentCapital, 2) }}</div>
                        </div>
                    </div>
                </div>

                <div class="alert alert-info small py-2 mb-3">
                    <i class="bi bi-info-circle me-1"></i>
                    Al amortizar, el capital vigente se reduce. El próximo periodo de interés se calculará sobre el nuevo capital.
                    <br>Ejemplo: Capital {{ $currencySymbol }} {{ number_format($currentCapital, 2) }} - Amortización {{ $currencySymbol }} 50 = Nuevo capital {{ $currencySymbol }} {{ number_format(max(0, $currentCapital - 50), 2) }} → Interés {{ $loan->interest_rate }}% = {{ $currencySymbol }} {{ number_format(max(0, $currentCapital - 50) * ((float)$loan->interest_rate / 100), 2) }}
                </div>

                @if(!$actionsLocked)
                <form action="{{ route('loans.amortize.store', $loan) }}" method="POST" enctype="multipart/form-data" class="row g-3">
                    @csrf
                    <input type="hidden" name="source_action" value="amortize">
                    <input type="hidden" name="from_context" value="{{ $fromContext }}">
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Monto a amortizar</label>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text">{{ $currencySymbol }}</span>
                            <input type="number" name="amount" step="0.01" min="0.01" max="{{ $currentCapital }}" class="form-control form-control-sm" placeholder="0.00" value="{{ old('source_action') === 'amortize' ? old('amount') : '' }}" required>
                        </div>
                        <small class="text-muted">Máx: {{ $currencySymbol }} {{ number_format($currentCapital, 2) }}</small>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Fecha</label>
                        <input type="date" name="payment_date" class="form-control form-control-sm bg-light" value="{{ old('source_action') === 'amortize' ? old('payment_date', now()->toDateString()) : now()->toDateString() }}" required readonly>
                    </div>
                    <input type="hidden" name="payment_method" value="efectivo">
                    <div class="col-md-3 d-flex align-items-end">
                        <x-btn variant="success" :block="true" type="submit" icon="arrow-down-circle">Amortizar</x-btn>
                    </div>
                    <input type="hidden" name="reference" value="{{ old('source_action') === 'amortize' ? old('reference') : '' }}">
                    <div class="col-md-6">
                        <label class="form-label small">Notas</label>
                        <input type="text" name="notes" class="form-control form-control-sm" placeholder="Observaciones" value="{{ old('source_action') === 'amortize' ? old('notes') : '' }}">
                    </div>
                </form>
                @else
                    <div class="alert alert-light border small py-2 mb-3">
                        <i class="bi bi-lock-fill me-1 text-secondary"></i> Préstamo liquidado: la amortización está bloqueada. Puedes usar "Imprimir" para reemitir comprobantes.
                    </div>
                @endif

                {{-- Historial de amortizaciones --}}
                @if($loan->amortizations->count() > 0)
                    <hr class="my-4">
                    <h6 class="fw-bold mb-3"><i class="bi bi-clock-history me-1"></i> Historial de amortizaciones</h6>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Fecha</th>
                                    <th>Monto</th>
                                    <th>Capital antes</th>
                                    <th>Capital después</th>
                                    <th>Referencia</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($loan->amortizations->sortByDesc('created_at') as $amort)
                                    <tr>
                                        <td>{{ $amort->payment_date->format('d/m/Y') }}</td>
                                        <td class="fw-semibold text-success">{{ $currencySymbol }} {{ number_format((float) $amort->amount, 2) }}</td>
                                        <td>{{ $currencySymbol }} {{ number_format((float) $amort->capital_before, 2) }}</td>
                                        <td class="fw-semibold">{{ $currencySymbol }} {{ number_format((float) $amort->capital_after, 2) }}</td>
                                        <td class="text-muted">{{ $amort->reference ?? '-' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            {{-- ═══ Tab: Liquidar ═══ --}}
            <div class="tab-pane fade" id="pane-liquidate" role="tabpanel">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h6 class="fw-bold mb-0"><i class="bi bi-lock-fill text-danger me-1"></i> Liquidación</h6>
                    <div class="d-flex align-items-center gap-2">
                        @if($lastLiquidationPayment)
                            <x-print-menu :url="route('print.receipt', ['loan-payment', $lastLiquidationPayment->id])" :default="$printSizes['receipt']" icon="printer-fill">Recibo de liquidación</x-print-menu>
                        @endif
                    </div>
                </div>
                <div class="row g-3 mb-4">
                    <div class="col-md-4">
                        <div class="card border-0 bg-primary bg-opacity-10 text-center p-3">
                            <small class="text-muted text-uppercase fs-xs" >Capital vigente</small>
                            <div class="fw-bold fs-5 text-primary">{{ $currencySymbol }} {{ number_format($isReadOnlyReprintMode ? $liquidationRecordCapital : $currentCapital, 2) }}</div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card border-0 bg-warning bg-opacity-10 text-center p-3">
                            <small class="text-muted text-uppercase fs-xs" >Interés pendiente</small>
                            <div class="fw-bold fs-5 text-warning">{{ $currencySymbol }} {{ number_format($isReadOnlyReprintMode ? $liquidationRecordInterest : $unpaidInterest, 2) }}</div>
                        </div>
                    </div>
                    @if((float) $loan->penalty_amount > 0)
                    <div class="col-md-4">
                        <div class="card border-0 bg-danger bg-opacity-10 text-center p-3">
                            <small class="text-muted text-uppercase fs-xs" >Multa</small>
                            <div class="fw-bold fs-5 text-danger">{{ $currencySymbol }} {{ number_format((float) $loan->penalty_amount, 2) }}</div>
                        </div>
                    </div>
                    @endif
                </div>

                <div class="alert alert-warning py-2 mb-3">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div>
                            <i class="bi bi-calculator me-1"></i>
                            <strong>Total para liquidar:</strong>
                            <span class="fs-5 fw-bold">{{ $currencySymbol }} {{ number_format($liquidationAmount, 2) }}</span>
                        </div>
                        <div class="small">
                            Capital {{ $currencySymbol }} {{ number_format($currentCapital, 2) }}
                            + Interés {{ $currencySymbol }} {{ number_format($unpaidInterest, 2) }}
                            @if((float) $loan->penalty_amount > 0)
                                + Multa {{ $currencySymbol }} {{ number_format((float) $loan->penalty_amount, 2) }}
                            @endif
                        </div>
                    </div>
                </div>

                <form id="form-liquidate" action="{{ route('loans.liquidate.store', $loan) }}" method="POST" enctype="multipart/form-data" class="row g-3">
                    @csrf
                    <input type="hidden" name="source_action" value="liquidate">
                    <input type="hidden" name="from_context" value="{{ $fromContext }}">
                    @if(!$actionsLocked)
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Monto</label>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text">{{ $currencySymbol }}</span>
                            <input type="number" name="amount" step="0.01" min="{{ $liquidationAmount }}" class="form-control form-control-sm" value="{{ old('source_action') === 'liquidate' ? old('amount', number_format($liquidationAmount, 2, '.', '')) : number_format($liquidationAmount, 2, '.', '') }}" required>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Fecha</label>
                        <input type="date" name="payment_date" class="form-control form-control-sm bg-light" value="{{ old('source_action') === 'liquidate' ? old('payment_date', now()->toDateString()) : now()->toDateString() }}" required readonly>
                    </div>
                    <input type="hidden" name="payment_method" value="efectivo">
                    <input type="hidden" name="reference" value="">
                    <div class="col-md-6">
                        <label class="form-label small">Notas</label>
                        <input type="text" name="notes" class="form-control form-control-sm" placeholder="Observaciones" value="{{ old('source_action') === 'liquidate' ? old('notes') : '' }}">
                    </div>
                    @else
                    <div class="col-12">
                        <div class="row g-2">
                            <div class="col-md-4">
                                <div class="border rounded p-2 bg-light h-100">
                                    <div class="small text-muted">Monto de referencia</div>
                                    <div class="fw-semibold">{{ $currencySymbol }} {{ number_format($liquidationRecordAmount, 2) }}</div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="border rounded p-2 bg-light h-100">
                                    <div class="small text-muted">Estado</div>
                                    <div class="fw-semibold text-success">Liquidado</div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="border rounded p-2 bg-light h-100">
                                    <div class="small text-muted">Reimpresión</div>
                                    <div class="fw-semibold">Disponible desde este tab</div>
                                </div>
                            </div>
                        </div>
                    </div>
                    @endif
                    <div class="col-12">
                        @if(!$actionsLocked)
                        <x-btn variant="success" type="submit" icon="lock-fill">Liquidar préstamo</x-btn>
                        @else
                        <div class="alert alert-light border small py-2 mb-0">
                            <i class="bi bi-check2-circle me-1 text-success"></i> Este préstamo ya fue liquidado. Usa "Imprimir" para reimprimir la boleta de liquidación.
                        </div>
                        @endif
                    </div>
                </form>

            </div>

            {{-- ═══ Tab: Multa ═══ --}}
            @if(!$isReadOnlyReprintMode && !$isReadOnly)
            <div class="tab-pane fade" id="pane-penalty" role="tabpanel">
                @php
                    $category = $loan->creditCategory;
                    $graceDays = (int) ($category?->penalty_grace_days ?? 0);
                    $penaltyRate = (float) ($category?->penalty_rate ?? 0);
                    $penaltyFixed = (float) ($category?->penalty_fixed_amount ?? 0);
                    $baseLiquidation = $currentCapital + $unpaidInterest;
                    $calculatedPenalty = $penaltyFixed > 0 ? $penaltyFixed : round($baseLiquidation * ($penaltyRate / 100), 2);

                    $termEndDate = $loan->start_date ? $loan->start_date->copy()->addMonths((int) $loan->term_months) : null;
                    // Fechas reales de la lógica de mora (derivadas de los periodos vencidos),
                    // no del plazo nominal: es lo que realmente evalúa checkOverdueStatus().
                    $penaltyReachedAt = $loan->getPenaltyReachedAt();
                    $graceEndDate = $loan->getGraceEndsAt();
                    $pendingPenalty = $loan->getPendingPenalty();
                    $canPayPenalty = auth()->user()->is_super_admin
                        || auth()->user()->hasPermissionInCompany('payments.create', auth()->user()->getCurrentCompany());

                    $penaltyStages = [
                        'normal' => ['label' => 'Normal', 'icon' => 'bi-check-circle-fill', 'color' => 'success', 'desc' => 'Préstamo al día, sin multas.'],
                        'overdue' => ['label' => 'En mora', 'icon' => 'bi-clock-fill', 'color' => 'warning', 'desc' => 'El plazo venció. Período de gracia activo.'],
                        'grace' => ['label' => 'Periodo de gracia', 'icon' => 'bi-hourglass-split', 'color' => 'warning', 'desc' => 'Tiempo extra antes de aplicar multa.'],
                        'defaulted' => ['label' => 'Incumplido', 'icon' => 'bi-exclamation-triangle-fill', 'color' => 'danger', 'desc' => 'Multa aplicada. El producto queda disponible en el almacén.'],
                    ];
                    $currentStage = $penaltyStages[$loan->penalty_status] ?? $penaltyStages['normal'];
                @endphp

                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h6 class="fw-bold mb-0"><i class="bi bi-exclamation-triangle text-warning me-1"></i> Multa</h6>
                    <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end">
                        @php $lastPenaltyPayment = $loan->payments->where('payment_type', 'penalty')->sortByDesc('id')->first(); @endphp
                        @if($lastPenaltyPayment)
                            <x-print-menu :url="route('print.receipt', ['loan-payment', $lastPenaltyPayment->id])" :default="$printSizes['receipt']" icon="printer-fill">Último pago de multa</x-print-menu>
                        @endif
                    </div>
                </div>

                {{-- Estado actual --}}
                <div class="alert alert-{{ $currentStage['color'] }} d-flex align-items-start gap-3 mb-4" style="border-radius: .75rem;">
                    <i class="bi {{ $currentStage['icon'] }} fs-3 mt-1"></i>
                    <div>
                        <h6 class="mb-1 fw-bold">Estado actual: {{ $currentStage['label'] }}</h6>
                        <p class="mb-0 small">{{ $currentStage['desc'] }}</p>
                        @if($graceEndDate)
                            <p class="mb-0 small mt-1">
                                <i class="bi bi-hourglass-split me-1"></i>
                                La gracia vence el <strong>{{ $graceEndDate->format('d/m/Y') }}</strong>
                                @if(now()->gt($graceEndDate))
                                    <span class="badge bg-danger ms-1">Vencida</span>
                                @else
                                    <span class="text-muted">({{ (int) now()->diffInDays($graceEndDate, false) }} día(s) restantes)</span>
                                @endif
                            </p>
                        @endif
                    </div>
                </div>

                {{-- Pago de la multa --}}
                @if((float) $loan->penalty_amount > 0)
                    @if($loan->isPenaltyPaid())
                        <div class="alert alert-success d-flex align-items-center gap-2 mb-4" style="border-radius:.75rem;">
                            <i class="bi bi-check-circle-fill fs-4"></i>
                            <div>
                                <strong>Multa pagada</strong> — {{ $currencySymbol }} {{ number_format((float) $loan->penalty_amount, 2) }}
                                el {{ $loan->penalty_paid_at->format('d/m/Y H:i') }}.
                                <div class="small text-muted">Ya no se cobra en la liquidación.</div>
                            </div>
                        </div>
                    @elseif($isDefaulted)
                        <div class="alert alert-secondary d-flex align-items-center gap-2 mb-4" style="border-radius:.75rem;">
                            <i class="bi bi-lock-fill fs-5"></i>
                            <div>
                                <strong>Multa pendiente:</strong> {{ $currencySymbol }} {{ number_format($pendingPenalty, 2) }}
                                <div class="small text-muted">Préstamo incumplido: solo lectura, no se registran pagos.</div>
                            </div>
                        </div>
                    @elseif($canPayPenalty)
                        <div class="card border-0 shadow-sm mb-4" style="border-radius:.75rem;">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
                                    <div>
                                        <h6 class="fw-bold mb-1"><i class="bi bi-cash-coin text-danger me-1"></i> Multa pendiente</h6>
                                        <div class="fs-4 fw-bold text-danger">{{ $currencySymbol }} {{ number_format($pendingPenalty, 2) }}</div>
                                        <div class="small text-muted">
                                            Pagarla salda solo la multa: el préstamo sigue en mora hasta ponerse al día con los intereses.
                                        </div>
                                    </div>
                                    <form action="{{ route('loans.penalty.store', $loan) }}" method="POST" class="d-flex flex-column gap-2" style="min-width:260px;">
                                        @csrf
                                        <input type="hidden" name="from_context" value="{{ $fromContext }}">
                                        <input type="hidden" name="payment_method" value="efectivo">
                                        <input type="text" name="notes" class="form-control form-control-sm" placeholder="Notas (opcional)">
                                        <x-btn variant="success" type="submit" icon="check-lg" :disabled="!(isset($activeCashSession) && $activeCashSession)">Pagar multa</x-btn>
                                        @if(!(isset($activeCashSession) && $activeCashSession))
                                            <small class="text-danger">Necesitas una caja abierta para cobrar.</small>
                                        @endif
                                    </form>
                                </div>
                            </div>
                        </div>
                    @endif
                @endif

                {{-- Condiciones de multa --}}
                <div class="row g-3 mb-4">
                    <div class="col-md-4">
                        <div class="card border-0 bg-light text-center p-3" style="border-radius:.75rem;">
                            <small class="text-muted text-uppercase fs-xs" >Días de gracia</small>
                            <div class="fw-bold fs-4 text-primary">{{ $graceDays }}</div>
                            <small class="text-muted">días después del vencimiento</small>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card border-0 bg-light text-center p-3" style="border-radius:.75rem;">
                            <small class="text-muted text-uppercase fs-xs" >Tasa de multa</small>
                            <div class="fw-bold fs-4 text-danger">{{ $penaltyRate }}%</div>
                            <small class="text-muted">sobre liquidación total</small>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card border-0 bg-light text-center p-3" style="border-radius:.75rem;">
                            <small class="text-muted text-uppercase fs-xs" >Monto fijo alternativo</small>
                            <div class="fw-bold fs-4 text-dark">{{ $penaltyFixed > 0 ? $currencySymbol . ' ' . number_format($penaltyFixed, 2) : '—' }}</div>
                            <small class="text-muted">{{ $penaltyFixed > 0 ? 'se usa en lugar del %' : 'no configurado' }}</small>
                        </div>
                    </div>
                </div>

                {{-- Cronología de estados --}}
                <div class="card border-0 shadow-sm mb-4">
                    <div class="card-body">
                        <h6 class="fw-bold mb-3"><i class="bi bi-signpost-split me-1 text-mod"></i> Cronología del préstamo</h6>
                        <div class="d-flex flex-column gap-0">
                            {{-- Paso 1: Activo --}}
                            <div class="d-flex align-items-start gap-3 pb-3 position-relative" style="padding-left:20px;">
                                <div class="position-absolute" style="left:8px; top:8px; bottom:0; width:2px; background: {{ in_array($loan->penalty_status, ['normal']) && $loan->status === \App\Models\Loan::STATUS_ACTIVE ? '#0d6efd' : '#dee2e6' }};"></div>
                                <div class="rounded-circle flex-shrink-0 {{ in_array($loan->status, array_merge(\App\Models\Loan::OPEN_STATUSES, [\App\Models\Loan::STATUS_FINISHED]), true) ? 'bg-success' : 'bg-secondary' }}" style="width:18px; height:18px; margin-top:4px; position:relative; z-index:1;"></div>
                                <div>
                                    <strong class="small">Préstamo activo</strong>
                                    <div class="small text-muted">Inicio: {{ $loan->start_date?->format('d/m/Y') ?? '-' }}</div>
                                </div>
                            </div>
                            {{-- Paso 2: Vencimiento --}}
                            <div class="d-flex align-items-start gap-3 pb-3 position-relative" style="padding-left:20px;">
                                <div class="position-absolute" style="left:8px; top:8px; bottom:0; width:2px; background: {{ in_array($loan->penalty_status, ['overdue', 'grace', 'defaulted']) ? '#ffc107' : '#dee2e6' }};"></div>
                                <div class="rounded-circle flex-shrink-0 {{ in_array($loan->penalty_status, ['overdue', 'grace', 'defaulted']) ? 'bg-warning' : 'bg-light border' }}" style="width:18px; height:18px; margin-top:4px; position:relative; z-index:1;"></div>
                                <div>
                                    <strong class="small">Vencimiento del plazo</strong>
                                    <div class="small text-muted">{{ $termEndDate ? $termEndDate->format('d/m/Y') : '-' }} ({{ $loan->term_months }} meses)</div>
                                    @if($loan->penalty_status !== 'normal')
                                        <span class="badge bg-warning text-dark small mt-1">En mora — Producto pasa a retención</span>
                                    @endif
                                </div>
                            </div>
                            {{-- Paso 3: Fin de gracia --}}
                            <div class="d-flex align-items-start gap-3 pb-3 position-relative" style="padding-left:20px;">
                                <div class="position-absolute" style="left:8px; top:8px; bottom:0; width:2px; background: {{ $loan->penalty_status === 'defaulted' ? '#dc3545' : '#dee2e6' }};"></div>
                                <div class="rounded-circle flex-shrink-0 {{ $loan->penalty_status === 'defaulted' ? 'bg-danger' : 'bg-light border' }}" style="width:18px; height:18px; margin-top:4px; position:relative; z-index:1;"></div>
                                <div>
                                    <strong class="small">Fin del periodo de gracia</strong>
                                    <div class="small text-muted">{{ $graceEndDate ? $graceEndDate->format('d/m/Y') : '-' }} (+{{ $graceDays }} días)</div>
                                    @if($loan->penalty_status === 'defaulted')
                                        <span class="badge bg-danger small mt-1">Multa aplicada — Producto disponible</span>
                                    @endif
                                </div>
                            </div>
                            {{-- Paso 4: Resolución --}}
                            <div class="d-flex align-items-start gap-3" style="padding-left:20px;">
                                <div class="rounded-circle flex-shrink-0 {{ $loan->status === \App\Models\Loan::STATUS_FINISHED ? 'bg-success' : 'bg-light border' }}" style="width:18px; height:18px; margin-top:4px; position:relative; z-index:1;"></div>
                                <div>
                                    <strong class="small">{{ $loan->status === \App\Models\Loan::STATUS_FINISHED ? 'Préstamo liquidado' : 'Pendiente de resolución' }}</strong>
                                    <div class="small text-muted">{{ $loan->status === \App\Models\Loan::STATUS_FINISHED ? 'El producto fue devuelto al cliente.' : 'Liquidar o vender producto para cerrar.' }}</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Cálculo de multa --}}
                <div class="card border-0 shadow-sm">
                    <div class="card-body">
                        <h6 class="fw-bold mb-3"><i class="bi bi-calculator me-1 text-danger"></i> Cálculo de multa</h6>
                        <div class="table-responsive">
                            <table class="table table-sm mb-0">
                                <tbody>
                                    <tr>
                                        <td class="text-muted">Capital vigente</td>
                                        <td class="text-end fw-semibold">{{ $currencySymbol }} {{ number_format($currentCapital, 2) }}</td>
                                    </tr>
                                    <tr>
                                        <td class="text-muted">Interés pendiente</td>
                                        <td class="text-end fw-semibold">{{ $currencySymbol }} {{ number_format($unpaidInterest, 2) }}</td>
                                    </tr>
                                    <tr class="table-light">
                                        <td class="fw-bold">Base para multa (liquidación)</td>
                                        <td class="text-end fw-bold">{{ $currencySymbol }} {{ number_format($baseLiquidation, 2) }}</td>
                                    </tr>
                                    <tr>
                                        <td class="text-muted">
                                            @if($penaltyFixed > 0)
                                                Multa fija configurada
                                            @else
                                                Multa ({{ $penaltyRate }}% de {{ $currencySymbol }} {{ number_format($baseLiquidation, 2) }})
                                            @endif
                                        </td>
                                        <td class="text-end fw-bold text-danger">{{ $currencySymbol }} {{ number_format($calculatedPenalty, 2) }}</td>
                                    </tr>
                                    @if((float) $loan->penalty_amount > 0)
                                    <tr class="table-danger">
                                        <td class="fw-bold">Multa actualmente aplicada</td>
                                        <td class="text-end fw-bold text-danger fs-5">{{ $currencySymbol }} {{ number_format((float) $loan->penalty_amount, 2) }}</td>
                                    </tr>
                                    @endif
                                    <tr class="table-dark">
                                        <td class="fw-bold">Total para liquidar (con multa)</td>
                                        <td class="text-end fw-bold fs-5">{{ $currencySymbol }} {{ number_format($liquidationAmount, 2) }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        @if($loan->penalty_status === 'normal')
                            <div class="alert alert-success small mt-3 mb-0 py-2">
                                <i class="bi bi-shield-check me-1"></i>
                                No hay multas aplicadas. El préstamo está al día.
                            </div>
                        @elseif($loan->penalty_status === 'overdue')
                            <div class="alert alert-warning small mt-3 mb-0 py-2">
                                <i class="bi bi-clock me-1"></i>
                                Periodo de gracia activo. Quedan <strong>{{ $graceEndDate ? max(0, (int) now()->diffInDays($graceEndDate, false)) : '?' }} días</strong> antes de aplicar la multa.
                            </div>
                        @elseif($loan->penalty_status === 'defaulted')
                            <div class="alert alert-danger small mt-3 mb-0 py-2">
                                <i class="bi bi-exclamation-triangle-fill me-1"></i>
                                Multa aplicada de <strong>{{ $currencySymbol }} {{ number_format((float) $loan->penalty_amount, 2) }}</strong>. El producto queda disponible en el almacén.
                            </div>
                        @endif
                    </div>
                </div>
            </div>
            @endif

        </div>
    </div>
</div>
@endif

{{-- ── Modal: Eliminar Préstamo ───────────────────────────── --}}
@if(!$loan->trashed())
<div class="modal fade" id="deleteLoanModal" tabindex="-1" aria-labelledby="deleteLoanModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width:460px">
        <div class="modal-content border-0 shadow-lg overflow-hidden" style="border-radius:20px">
            <div class="modal-header border-0 pb-0 px-4 pt-4" style="background:linear-gradient(135deg,#fff5f5 0%,#fee2e2 100%)">
                <div class="d-flex align-items-center gap-3 w-100">
                    <div class="fs-lg" style="width:46px;height:46px;border-radius:14px;background:#fecaca;color:#991b1b;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                        <i class="bi bi-trash-fill"></i>
                    </div>
                    <div class="flex-grow-1">
                        <div class="fw-bold fs-md" >Eliminar Préstamo</div>
                        <div class="small text-danger">Esta acción es irreversible</div>
                    </div>
                    <button type="button" class="btn-close flex-shrink-0" data-bs-dismiss="modal"></button>
                </div>
                <div class="w-100 mt-3 mb-1 p-3 rounded-3" style="background:rgba(255,255,255,.7);border:1px solid #fecaca;">
                    <div class="row g-2 small">
                        <div class="col-6">
                            <div class="fs-xs" style="color:#991b1b;font-weight:700;text-transform:uppercase;letter-spacing:.04em;">Código</div>
                            <div class="fw-bold">PR-{{ str_pad((string) $loan->numero, 5, '0', STR_PAD_LEFT) }}</div>
                        </div>
                        <div class="col-6">
                            <div class="fs-xs" style="color:#991b1b;font-weight:700;text-transform:uppercase;letter-spacing:.04em;">Monto</div>
                            <div class="fw-bold text-danger">{{ $currencySymbol }} {{ number_format($loan->amount, 2) }}</div>
                        </div>
                        <div class="col-12">
                            <div class="fs-xs" style="color:#991b1b;font-weight:700;text-transform:uppercase;letter-spacing:.04em;">Cliente</div>
                            <div class="fw-semibold">{{ $loan->client?->name ?? '-' }}</div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-body px-4 pt-3 pb-0">
                <div class="d-flex align-items-start gap-2 p-3 rounded-3 mb-3 fs-sm" style="background:#fff7ed;border:1px solid #fed7aa;color:#9a3412;">
                    <i class="bi bi-exclamation-triangle-fill flex-shrink-0 mt-1"></i>
                    <div>Se eliminarán también todos los períodos de interés pendientes asociados. <strong>No se puede eliminar si hay intereses pagados o cobros en caja.</strong></div>
                </div>
                <div class="d-flex align-items-start gap-2 p-3 rounded-3 mb-3 fs-sm" style="background:#eff6ff;border:1px solid #bfdbfe;color:#1e40af;">
                    <i class="bi bi-cash-coin flex-shrink-0 mt-1"></i>
                    <div>
                        Al eliminar, <strong>{{ $currencySymbol }} {{ number_format($loan->amount, 2) }} vuelven a tu caja aperturada</strong> como un ingreso de reversión,
                        y <strong>la prenda sale del inventario</strong>. Necesitas tener una caja abierta.
                    </div>
                </div>
                <form id="deleteLoanForm" method="POST" action="{{ route('loans.destroy', $loan) }}">
                    @csrf
                    @method('DELETE')
                    <div class="mb-4">
                        <label class="form-label small fw-bold">Motivo de eliminación <span class="text-danger">*</span></label>
                        <textarea name="notes" class="form-control form-control-sm" rows="3" required
                                  placeholder="Describe el motivo por el que se elimina este préstamo..."></textarea>
                    </div>
                </form>
            </div>
            <div class="px-4 pb-4">
                <div class="d-grid gap-2">
                    <x-btn variant="danger" size="md" :block="true" type="submit" form="deleteLoanForm" icon="trash">Confirmar eliminación</x-btn>
                    <x-btn variant="secondary" size="md" :block="true" data-bs-dismiss="modal">Cancelar</x-btn>
                </div>
            </div>
        </div>
    </div>
</div>
@endif

@push('scripts')
<script>
$(function () {
    const activeLoanTabFromServer = @json(session('activeLoanTab') ?: old('source_action'));
    const isReadOnlyReprintMode = @json($isReadOnlyReprintMode);
    function activateLoanActionTab(tabName) {
        const tabMap = {
            amortize: 'tab-amortize',
            liquidate: 'tab-liquidate',
            penalty: 'tab-penalty',
            interest: 'tab-interest',
            contract: 'tab-contract',
        };

        const tabId = tabMap[tabName];
        if (!tabId) return;

        const trigger = document.getElementById(tabId);
        if (!trigger || typeof bootstrap === 'undefined' || !bootstrap.Tab) return;

        bootstrap.Tab.getOrCreateInstance(trigger).show();
    }

    if (activeLoanTabFromServer) {
        activateLoanActionTab(activeLoanTabFromServer);
    }

    document.querySelectorAll('.interest-payment-form').forEach(form => {
        const fileInput = form.querySelector('.interest-receipt-input');
        const dropzone = form.querySelector('.receipt-dropzone');
        const dropzoneFile = dropzone ? dropzone.querySelector('.dropzone-file') : null;

        function showSelectedFile(file) {
            if (!dropzoneFile) return;
            dropzoneFile.textContent = file ? file.name : '';
        }

        if (fileInput) {
            fileInput.addEventListener('change', function () {
                showSelectedFile(this.files && this.files[0] ? this.files[0] : null);
            });
        }

        if (dropzone && fileInput) {
            dropzone.addEventListener('click', function () {
                fileInput.click();
            });

            ['dragenter', 'dragover'].forEach(evt => {
                dropzone.addEventListener(evt, function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    dropzone.classList.add('is-dragover');
                });
            });

            ['dragleave', 'drop'].forEach(evt => {
                dropzone.addEventListener(evt, function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    dropzone.classList.remove('is-dragover');
                });
            });

            dropzone.addEventListener('drop', function (e) {
                const files = e.dataTransfer && e.dataTransfer.files ? e.dataTransfer.files : null;
                if (!files || !files.length) return;
                fileInput.files = files;
                showSelectedFile(files[0]);
            });
        }
    });

    /* ── Receipt visibility by payment method ── */
    const RECEIPT_METHODS = ['transferencia', 'pago_qr'];

    function wireReceiptToggle(methodSelect, wrapEl, dropzoneEl, fileInputEl, labelEl) {
        if (!methodSelect || !wrapEl) return;

        function toggle() {
            const show = RECEIPT_METHODS.includes(methodSelect.value);
            wrapEl.style.display = show ? '' : 'none';
            if (!show && fileInputEl) fileInputEl.value = '';
        }

        methodSelect.addEventListener('change', toggle);
        toggle();

        if (!dropzoneEl || !fileInputEl) return;

        function setLabel(file) {
            if (!labelEl) return;
            labelEl.textContent = file ? file.name : 'Arrastra o haz clic para adjuntar';
            labelEl.style.color = file ? '#0d6efd' : '';
        }

        dropzoneEl.addEventListener('click', () => fileInputEl.click());
        fileInputEl.addEventListener('change', function () { setLabel(this.files[0] || null); });
        ['dragenter', 'dragover'].forEach(e => dropzoneEl.addEventListener(e, ev => { ev.preventDefault(); ev.stopPropagation(); dropzoneEl.classList.add('is-dragover'); }));
        ['dragleave', 'drop'].forEach(e => dropzoneEl.addEventListener(e, ev => { ev.preventDefault(); ev.stopPropagation(); dropzoneEl.classList.remove('is-dragover'); }));
        dropzoneEl.addEventListener('drop', function (e) {
            const files = e.dataTransfer?.files;
            if (!files?.length) return;
            fileInputEl.files = files;
            setLabel(files[0]);
        });
    }

    /* Amortize */
    wireReceiptToggle(
        document.querySelector('#pane-amortize select[name="payment_method"]'),
        document.querySelector('.amortize-receipt-wrap'),
        document.getElementById('amortize-dropzone'),
        document.getElementById('amortize-receipt-input'),
        document.getElementById('amortize-dropzone-label')
    );

    /* Liquidate */
    wireReceiptToggle(
        document.querySelector('#pane-liquidate select[name="payment_method"]'),
        document.querySelector('.liq-receipt-wrap'),
        document.getElementById('liquidate-dropzone'),
        document.getElementById('liquidate-receipt-input'),
        document.getElementById('liquidate-dropzone-label')
    );

    /* Interest — one per period card */
    document.querySelectorAll('.interest-payment-form').forEach(function (form) {
        wireReceiptToggle(
            form.querySelector('select[name="payment_method"]'),
            form.querySelector('.interest-receipt-wrap'),
            null, null, null
        );
    });

});


</script>
@endpush

{{-- Modal: Eliminar periodo de interés --}}
<div class="modal fade" id="deleteInterestModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width:360px">
        <div class="modal-content border-0 shadow-lg overflow-hidden" style="border-radius:18px">
            <div class="modal-body pt-4 pb-2 px-4 text-center">
                <div class="fs-lg" style="width:52px;height:52px;border-radius:14px;background:#fee2e2;color:#dc2626;
                            display:flex;align-items:center;justify-content:center;margin:0 auto .85rem;">
                    <i class="bi bi-trash3-fill"></i>
                </div>
                <h6 class="fw-bold mb-1 fs-md" >Eliminar periodo de interés</h6>
                <p class="text-muted mb-0 fs-sm" >
                    ¿Seguro que deseas eliminar el <strong id="dim-period-label">periodo #?</strong><br>
                    <span class="fs-xs" style="color:#9ca3af;">Esta acción no se puede deshacer.</span>
                </p>
            </div>
            <form id="deleteInterestForm" method="POST" class="px-4 pb-4 pt-3">
                @csrf
                @method('DELETE')
                <input type="hidden" id="dim-from-context" name="from_context" value="">
                <div class="d-flex gap-2">
                    <x-btn variant="secondary" size="md" class="flex-fill" data-bs-dismiss="modal">Cancelar</x-btn>
                    <x-btn variant="danger" size="md" class="flex-fill" type="submit" icon="trash">Eliminar</x-btn>
                </div>
            </form>
        </div>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('click', function (e) {
    const btn = e.target.closest('.ip-delete-btn');
    if (!btn) return;
    document.getElementById('dim-period-label').textContent = 'periodo #' + btn.dataset.period;
    document.getElementById('deleteInterestForm').action = btn.dataset.action;
    document.getElementById('dim-from-context').value = btn.dataset.fromContext || '';
    new bootstrap.Modal(document.getElementById('deleteInterestModal')).show();
});

// Restaurar un interés eliminado: confirmar y bloquear el botón para no enviarlo dos veces.
document.addEventListener('submit', function (e) {
    const form = e.target.closest('.interest-restore-form');
    if (!form) return;
    if (form.dataset.confirmed === '1') {
        const btn = form.querySelector('button[type="submit"]');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Restaurando…';
        return;
    }
    e.preventDefault();
    const text = '¿Restaurar el periodo de interés #' + form.dataset.period + '? Volverá a contar como interés pendiente del préstamo.';
    const go = () => { form.dataset.confirmed = '1'; form.requestSubmit(); };
    if (window.Swal) {
        Swal.fire({ icon: 'question', text: text, showCancelButton: true, confirmButtonText: 'Restaurar', cancelButtonText: 'Cancelar', confirmButtonColor: '#198754' })
            .then((r) => { if (r.isConfirmed) go(); });
    } else if (confirm(text)) {
        go();
    }
});
</script>
@endpush

@endsection
