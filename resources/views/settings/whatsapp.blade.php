@extends('layouts.app')

@section('title', 'Recordatorios por WhatsApp')

@section('page')
<x-page-header title="Recordatorios por WhatsApp" icon="whatsapp" subtitle="Aviso automático a los clientes antes y después del vencimiento" />

@if(session('success'))<x-callout tone="success">{{ session('success') }}</x-callout>@endif
@if($errors->any())<x-callout tone="danger">{{ $errors->first() }}</x-callout>@endif

@if($configured)
    <x-callout tone="success" title="Envío automático activo">
        Cada día a las 09:00 se envían los recordatorios. Hoy hay <strong>{{ $pendingCount }}</strong> por enviar.
    </x-callout>
@else
    <x-callout tone="warning" title="Envío automático desactivado">
        Mientras tanto puedes usar el botón <i class="bi bi-whatsapp"></i> de <strong>Cobranza del día</strong> y del préstamo: abre WhatsApp con el mensaje ya escrito (gratis, sin configurar nada).
        @if($pendingCount) Hoy habría <strong>{{ $pendingCount }}</strong> recordatorios para enviar. @endif
    </x-callout>
@endif

<x-tabs id="wa" :tabs="[
    'config' => ['label' => 'Configuración', 'icon' => 'gear'],
    'guide' => ['label' => 'Cómo conectarlo', 'icon' => 'book'],
    'log' => ['label' => 'Enviados', 'icon' => 'clock-history', 'badge' => $logs->count() ?: null],
]" active="config" />

<div class="tab-content">
    {{-- Configuración --}}
    <div class="tab-pane fade show active" id="wa-config" role="tabpanel">
        <div class="row g-3">
            <div class="col-lg-7">
                <form method="POST" action="{{ route('settings.whatsapp.update') }}" class="card">
                    @csrf @method('PUT')
                    <div class="card-body row g-3">
                        <div class="col-12">
                            <div class="form-check form-switch">
                                <input type="hidden" name="enabled" value="0">
                                <input type="checkbox" class="form-check-input" id="enabled" name="enabled" value="1" @checked($settings['enabled'])>
                                <label class="form-check-label fw-semibold" for="enabled">Enviar recordatorios automáticamente</label>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="phone_number_id">Phone Number ID</label>
                            <input type="text" id="phone_number_id" name="phone_number_id" class="form-control no-upper" value="{{ old('phone_number_id', $settings['phone_number_id']) }}" placeholder="Ej. 123456789012345">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="access_token">Token de acceso</label>
                            <input type="password" id="access_token" name="access_token" class="form-control no-upper" autocomplete="new-password"
                                   placeholder="{{ $hasToken ? '•••••••• guardado (escribe para cambiarlo)' : 'Token permanente de Meta' }}">
                            <div class="form-text">Se guarda cifrado y nunca se muestra.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="template_due">Plantilla "por vencer"</label>
                            <input type="text" id="template_due" name="template_due" class="form-control no-upper" value="{{ old('template_due', $settings['template_due']) }}" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="template_overdue">Plantilla "atrasado"</label>
                            <input type="text" id="template_overdue" name="template_overdue" class="form-control no-upper" value="{{ old('template_overdue', $settings['template_overdue']) }}" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="template_language">Idioma</label>
                            <input type="text" id="template_language" name="template_language" class="form-control no-upper" value="{{ old('template_language', $settings['template_language']) }}" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="country_code">Código de país</label>
                            <input type="text" id="country_code" name="country_code" class="form-control" value="{{ old('country_code', $settings['country_code']) }}" required>
                            <div class="form-text">Bolivia: 591</div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="overdue_every_days">Repetir atraso cada</label>
                            <div class="input-group">
                                <input type="number" min="1" max="30" id="overdue_every_days" name="overdue_every_days" class="form-control" value="{{ old('overdue_every_days', $settings['overdue_every_days']) }}" required>
                                <span class="input-group-text">días</span>
                            </div>
                        </div>
                        <div class="col-12">
                            <label class="form-label d-block">Enviar cuando…</label>
                            @foreach(['remind_due_tomorrow' => 'La cuota vence mañana', 'remind_due_today' => 'La cuota vence hoy', 'remind_overdue' => 'Está atrasado'] as $key => $label)
                                <div class="form-check form-check-inline">
                                    <input type="hidden" name="{{ $key }}" value="0">
                                    <input type="checkbox" class="form-check-input" id="{{ $key }}" name="{{ $key }}" value="1" @checked($settings[$key])>
                                    <label class="form-check-label" for="{{ $key }}">{{ $label }}</label>
                                </div>
                            @endforeach
                        </div>
                    </div>
                    <div class="card-footer d-flex justify-content-end">
                        <x-btn type="submit" icon="check-lg">Guardar</x-btn>
                    </div>
                </form>
            </div>

            <div class="col-lg-5">
                <div class="card mb-3">
                    <div class="card-header"><i class="bi bi-send text-mod"></i> Enviar prueba</div>
                    <form method="POST" action="{{ route('settings.whatsapp.test') }}" class="card-body">
                        @csrf
                        <label class="form-label" for="test_phone">Tu número de WhatsApp</label>
                        <div class="input-group">
                            <input type="tel" id="test_phone" name="test_phone" class="form-control" placeholder="Ej. 77317663" required>
                            <x-btn type="submit" variant="success" icon="whatsapp">Probar</x-btn>
                        </div>
                    </form>
                </div>
                <div class="card">
                    <div class="card-header"><i class="bi bi-chat-text text-mod"></i> Así lo recibe el cliente</div>
                    <div class="card-body fs-sm">
                        <p class="mb-2"><span class="badge text-bg-light border">Por vencer</span><br>{{ $sampleDue }}</p>
                        <p class="mb-0"><span class="badge text-bg-light border">Atrasado</span><br>{{ $sampleOverdue }}</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Guía --}}
    <div class="tab-pane fade" id="wa-guide" role="tabpanel">
        <div class="card card-body fs-sm">
            <ol class="mb-3">
                <li>Crea una cuenta en <strong>Meta Business</strong> y agrega <strong>WhatsApp</strong> en <em>developers.facebook.com</em> (una app de tipo "Empresa").</li>
                <li>Registra el número de la empresa (no puede estar usándose en la app normal de WhatsApp).</li>
                <li>Copia el <strong>Phone Number ID</strong> y genera un <strong>token permanente</strong> (usuario del sistema con permiso <code>whatsapp_business_messaging</code>).</li>
                <li>En <em>Plantillas de mensajes</em> crea dos plantillas de categoría <strong>Utilidad</strong>, idioma <strong>Español</strong>:
                    <ul class="mt-1">
                        <li><code>recordatorio_pago</code>: <em>Hola @{{1}}, te recordamos que tu pago de @{{2}} con @{{4}} vence el @{{3}}. ¡Gracias por tu puntualidad!</em></li>
                        <li><code>recordatorio_atraso</code>: <em>Hola @{{1}}, tu pago de @{{2}} con @{{4}} está atrasado desde el @{{3}}. Ponte al día para evitar más recargos. ¡Gracias!</em></li>
                    </ul>
                </li>
                <li>Cuando Meta las apruebe, pega los datos en <strong>Configuración</strong>, activa el envío y usa <strong>Enviar prueba</strong>.</li>
            </ol>
            <x-callout tone="muted" class="mb-0">Meta cobra por conversación iniciada por la empresa (en Bolivia, unos pocos centavos de dólar por mensaje de utilidad). El costo lo paga la cuenta de Meta de la empresa.</x-callout>
        </div>
    </div>

    {{-- Enviados --}}
    <div class="tab-pane fade" id="wa-log" role="tabpanel">
        <div class="card">
            <div class="table-responsive">
                <table class="table table-list align-middle mb-0">
                    <thead><tr><th>Fecha</th><th>Cliente</th><th>Tipo</th><th>Teléfono</th><th>Estado</th></tr></thead>
                    <tbody>
                        @forelse($logs as $log)
                            <tr>
                                <td>{{ $log->created_at?->format('d/m/Y H:i') }}</td>
                                <td>{{ $log->client?->name ?? '—' }}</td>
                                <td class="fs-sm">{{ \App\Models\NotificationLog::TYPES[$log->type] ?? $log->type }}</td>
                                <td class="fs-sm">{{ $log->phone }}</td>
                                <td>
                                    <x-status-badge :tone="$log->status === 'sent' ? 'success' : 'danger'">{{ $log->status === 'sent' ? 'Enviado' : 'Falló' }}</x-status-badge>
                                    @if($log->error)<div class="fs-xs text-danger">{{ $log->error }}</div>@endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted py-4">Todavía no se envió ningún recordatorio.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
