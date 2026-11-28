{{--
    Selector reutilizable "¿De dónde sale el dinero?": Cuenta (con su saldo) o Caja (turnos abiertos con el efectivo esperado).
    Variables: $options = PaymentSource::options(); campos que envía: source, finance_account_id, cash_register_session_id.
--}}
@php
    $m = fn ($v) => \App\Support\Currency::format($v);
    $keys = collect($options['sources'])->pluck('key');
    $defaultSource = old('source') ?? ($options['preferred_session_id'] || empty($options['accounts']) ? 'cash' : 'account');
    if (!$keys->contains($defaultSource)) { $defaultSource = $keys->first(); }
    $selAccount = (int) old('finance_account_id', $options['accounts'][0]['id'] ?? 0);
    $selSession = (int) old('cash_register_session_id', $options['preferred_session_id'] ?? ($options['open_sessions'][0]['id'] ?? 0));
@endphp

<div class="fin-source" id="sourcePicker">
    <div class="d-flex align-items-center gap-2 flex-wrap mb-2">
        <span class="fw-semibold">¿De dónde sale el dinero? *</span>
        @if($keys->count() > 1)
            <div class="k-seg ms-auto" role="group">
                @foreach($options['sources'] as $s)
                    <input type="radio" class="btn-check" name="source" id="src_{{ $s['key'] }}" value="{{ $s['key'] }}" @checked($defaultSource === $s['key'])>
                    <label class="btn" for="src_{{ $s['key'] }}"><i class="bi bi-{{ $s['key'] === 'account' ? 'bank' : 'safe' }}"></i> {{ $s['label'] }}</label>
                @endforeach
            </div>
        @else
            <input type="hidden" name="source" value="{{ $defaultSource }}">
        @endif
    </div>

    @if($keys->contains('account'))
        <div data-source-pane="account" @if($defaultSource !== 'account') hidden @endif>
            @if(empty($options['accounts']))
                <x-callout tone="muted">No hay cuentas activas. Créalas en Finanzas › Cuentas.</x-callout>
            @else
                <div class="list-group">
                    @foreach($options['accounts'] as $a)
                        <label class="list-group-item d-flex align-items-center gap-2 {{ $selAccount === $a['id'] ? 'active' : '' }}">
                            <input type="radio" class="form-check-input m-0" name="finance_account_id" value="{{ $a['id'] }}" @checked($selAccount === $a['id'])>
                            <span class="flex-grow-1">{{ $a['name'] }} <span class="text-muted fs-xs">· {{ $a['type_label'] }}</span></span>
                            <span class="fw-semibold">{{ $m($a['balance']) }}</span>
                        </label>
                    @endforeach
                </div>
            @endif
            @error('finance_account_id')<div class="text-danger fs-sm mt-1">{{ $message }}</div>@enderror
        </div>
    @endif

    <div data-source-pane="cash" @if($defaultSource !== 'cash') hidden @endif>
        @if(empty($options['open_sessions']))
            <x-callout tone="warning" title="No hay caja abierta">Abre una caja para pagar en efectivo{{ $keys->contains('account') ? ', o elige una cuenta' : '' }}.</x-callout>
        @else
            <div class="list-group">
                @foreach($options['open_sessions'] as $s)
                    <label class="list-group-item d-flex align-items-center gap-2 {{ $selSession === $s['id'] ? 'active' : '' }}">
                        <input type="radio" class="form-check-input m-0" name="cash_register_session_id" value="{{ $s['id'] }}" @checked($selSession === $s['id'])>
                        <span class="flex-grow-1">{{ $s['label'] }} @if($s['branch'])<span class="text-muted fs-xs">· {{ $s['branch'] }}</span>@endif</span>
                        <span class="fs-xs text-muted">En el cajón</span>
                        <span class="fw-semibold">{{ $m($s['expected']) }}</span>
                    </label>
                @endforeach
            </div>
        @endif
        @error('cash_register_session_id')<div class="text-danger fs-sm mt-1">{{ $message }}</div>@enderror
    </div>
    @error('source')<div class="text-danger fs-sm mt-1">{{ $message }}</div>@enderror
</div>

@push('scripts')
<script>
(() => {
    const box = document.getElementById('sourcePicker');
    if (!box) return;
    const sync = () => {
        const checked = box.querySelector('input[name="source"]:checked') || box.querySelector('input[name="source"]');
        box.querySelectorAll('[data-source-pane]').forEach(p => p.hidden = p.dataset.sourcePane !== checked.value);
        box.querySelectorAll('.list-group-item').forEach(li => li.classList.toggle('active', li.querySelector('input').checked));
    };
    box.addEventListener('change', sync);
})();
</script>
@endpush
