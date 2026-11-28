@extends('layouts.app')

@section('title', 'Contrato del préstamo')

@section('page')
@php
    $code = 'PR-' . str_pad((string) $loan->numero, 5, '0', STR_PAD_LEFT);
    $canEdit = auth()->user()->hasPermissionInCompany('loans.edit', auth()->user()->getCurrentCompany());
@endphp

<x-page-header title="Contrato del préstamo" icon="file-earmark-text" :subtitle="$code . ' · ' . ($loan->client?->name ?? 'Sin cliente')" :back="route('loans.show', $loan)">
    <x-print-menu :url="route('print.loan-contract', $loan)" :default="$defaultSize" variant="success" icon="printer-fill">Imprimir</x-print-menu>
    <x-btn variant="outline-primary" icon="file-word" :href="route('loans.contract.download.word', $loan)">Word</x-btn>
</x-page-header>

@if(session('success'))<x-callout tone="success" class="mb-3">{{ session('success') }}</x-callout>@endif
@if($errors->any())<x-callout tone="danger" class="mb-3">{{ $errors->first() }}</x-callout>@endif

<form action="{{ route('loans.contract.update', $loan) }}" method="POST" enctype="multipart/form-data" id="contractForm">
    @csrf
    <div class="row g-3">
        <div class="col-lg-8">
            <div class="card">
                <div class="card-header d-flex align-items-center gap-2 flex-wrap">
                    <span class="fw-semibold">Texto del contrato</span>
                    @if($customized)
                        <x-status-badge tone="warning">Personalizado para este préstamo</x-status-badge>
                    @else
                        <x-status-badge tone="info">Plantilla de la empresa</x-status-badge>
                    @endif
                </div>
                <div class="card-body">
                    <p class="fs-sm text-muted">
                        Normalmente se usa la plantilla de la empresa (se edita en
                        <a href="{{ route('print-settings.edit', ['doc' => 'loan_contract']) }}">Plantillas de impresión</a>).
                        Si cambias el texto aquí, solo afecta a este préstamo.
                    </p>
                    @if($canEdit)
                        @include('printing._editor', ['id' => 'contract-body', 'name' => 'body', 'value' => old('body', $body),
                            'groups' => $groups, 'blocks' => $blocks, 'conditions' => $conditions, 'height' => 420])
                    @else
                        <div class="border rounded p-3 fs-sm">{!! \App\Support\HtmlSanitizer::clean($body) !!}</div>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card mb-3">
                <div class="card-header fw-semibold">Firmas</div>
                <div class="card-body">
                    @foreach(['client' => 'Firma del cliente', 'lender' => 'Firma de la empresa'] as $who => $label)
                        @php $saved = $contract?->{$who . '_signature_path'}; @endphp
                        <div class="mb-3">
                            <label class="form-label">{{ $label }}</label>
                            @if($saved)
                                <div class="mb-1"><img src="{{ asset('storage/' . $saved) }}" alt="{{ $label }}" class="img-fluid border rounded" style="max-height:80px"></div>
                            @endif
                            @if($canEdit)
                                <canvas class="sig-pad" data-target="{{ $who }}_signature_data" width="320" height="140"
                                        style="width:100%;border:1px dashed #adb5bd;border-radius:8px;background:#fff;touch-action:none"></canvas>
                                <input type="hidden" name="{{ $who }}_signature_data" id="{{ $who }}_signature_data">
                                <button type="button" class="btn btn-link btn-sm p-0 sig-clear" data-target="{{ $who }}_signature_data">Limpiar</button>
                                <span class="fs-xs text-muted">{{ $saved ? 'Firma de nuevo para reemplazarla.' : 'Firma con el dedo o el mouse.' }}</span>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-header fw-semibold">Adjuntos</div>
                <div class="card-body">
                    @if($canEdit)
                        <input type="file" name="attachments[]" class="form-control form-control-sm" multiple accept=".pdf,.jpg,.jpeg,.png">
                        <div class="form-text">PDF, JPG o PNG (contrato firmado escaneado, carnet…).</div>
                    @endif
                    <ul class="list-unstyled mt-2 mb-0">
                        @forelse($contract?->attachments ?? [] as $file)
                            <li class="fs-sm"><a href="{{ asset('storage/' . $file->file_path) }}" target="_blank"><i class="bi bi-paperclip"></i> {{ $file->file_name }}</a></li>
                        @empty
                            <li class="fs-sm text-muted">Sin adjuntos.</li>
                        @endforelse
                    </ul>
                </div>
            </div>

            @if($canEdit)
                <div class="d-grid gap-2">
                    <x-btn type="submit" icon="check-lg">Guardar</x-btn>
                    @if($customized)
                        <x-btn variant="outline-danger" type="submit" name="use_template" value="1" icon="arrow-counterclockwise"
                               onclick="return confirm('¿Descartar el texto personalizado y usar la plantilla de la empresa?')">Usar la plantilla de la empresa</x-btn>
                    @endif
                </div>
            @endif
        </div>
    </div>
</form>
@endsection

@push('scripts')
<script>
// Firmas a mano (mouse o dedo); se envían como PNG.
document.querySelectorAll('.sig-pad').forEach(canvas => {
    const ctx = canvas.getContext('2d');
    const input = document.getElementById(canvas.dataset.target);
    let drawing = false, dirty = false;
    ctx.lineWidth = 2; ctx.lineCap = 'round'; ctx.strokeStyle = '#111';
    const pos = e => { const r = canvas.getBoundingClientRect(); return [(e.clientX - r.left) * canvas.width / r.width, (e.clientY - r.top) * canvas.height / r.height]; };
    canvas.addEventListener('pointerdown', e => { drawing = true; ctx.beginPath(); ctx.moveTo(...pos(e)); canvas.setPointerCapture(e.pointerId); });
    canvas.addEventListener('pointermove', e => { if (!drawing) return; ctx.lineTo(...pos(e)); ctx.stroke(); dirty = true; });
    canvas.addEventListener('pointerup', () => { drawing = false; if (dirty) input.value = canvas.toDataURL('image/png'); });
    document.querySelector('.sig-clear[data-target="' + canvas.dataset.target + '"]')?.addEventListener('click', () => {
        ctx.clearRect(0, 0, canvas.width, canvas.height); input.value = ''; dirty = false;
    });
});
// "Usar la plantilla": no enviar el texto del editor.
document.querySelector('button[name="use_template"]')?.addEventListener('click', () => {
    document.querySelector('#contractForm textarea[name="body"]')?.setAttribute('disabled', 'disabled');
});
</script>
@endpush
