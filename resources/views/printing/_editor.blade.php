{{--
    Editor de cláusulas con botones de variables (Summernote). Variables:
      $id (id del textarea), $name, $value, $groups (PrintVariables::groups), $blocks, $conditions, $height.
    Requiere en la página: @push('styles') del CSS de Summernote (lo incluye este parcial una sola vez).
--}}
@once
    @push('styles')
        <link href="https://cdn.jsdelivr.net/npm/summernote@0.8.20/dist/summernote-lite.min.css" rel="stylesheet">
        <style>
            .var-chip { font-size: var(--fs-xs); padding: 2px 8px; margin: 0 4px 4px 0; border-radius: 999px; border: 1px solid var(--k-border); background: #fff; cursor: pointer; }
            .var-chip:hover { background: var(--mod-bg); border-color: var(--mod-color); }
            .var-chip.block { border-style: dashed; }
            .var-chip.cond { background: #fff8e1; }
            .var-groups summary { font-size: var(--fs-sm); font-weight: 600; cursor: pointer; margin: 4px 0; }
        </style>
    @endpush
    @push('scripts')
        <script src="https://cdn.jsdelivr.net/npm/summernote@0.8.20/dist/summernote-lite.min.js"></script>
        <script>
            window.kInitClauseEditor = function (id, height) {
                const $ed = $('#' + id);
                if (!$ed.length || typeof $ed.summernote !== 'function') return;
                $ed.summernote({
                    height: height || 380,
                    toolbar: [
                        ['style', ['style']],
                        ['font', ['bold', 'italic', 'underline', 'clear']],
                        ['fontsize', ['fontsize']],
                        ['color', ['color']],
                        ['para', ['ul', 'ol', 'paragraph']],
                        ['table', ['table']],
                        ['view', ['codeview', 'fullscreen']],
                        ['history', ['undo', 'redo']],
                    ],
                });
                document.querySelectorAll('[data-insert-into="' + id + '"]').forEach(btn => btn.addEventListener('click', () => {
                    const text = btn.dataset.text;
                    $ed.summernote('focus');
                    $ed.summernote('insertText', text);
                }));
            };
        </script>
    @endpush
@endonce

@php $tok = fn ($k) => '{' . '{' . $k . '}' . '}'; @endphp
<textarea id="{{ $id }}" name="{{ $name }}" class="form-control" rows="16">{{ $value }}</textarea>

<div class="var-groups mt-2">
    <div class="fs-xs text-muted mb-1">Toca una variable para insertarla donde está el cursor. Se reemplaza por el dato real al imprimir.</div>
    @if(!empty($blocks))
        <div class="mb-1">
            @foreach($blocks as $key => $label)
                <button type="button" class="var-chip block" data-insert-into="{{ $id }}" data-text="{{ $tok($key) }}" title="Tabla generada por el sistema">▦ {{ $label }}</button>
            @endforeach
        </div>
    @endif
    @if(!empty($conditions))
        <div class="mb-1">
            @foreach($conditions as $key => $label)
                <button type="button" class="var-chip cond" data-insert-into="{{ $id }}" data-text="[si:{{ $key }}] … [/si]" title="El texto entre [si:{{ $key }}] y [/si] solo se imprime en ese caso">{{ $label }}</button>
            @endforeach
        </div>
    @endif
    @foreach($groups as $group => $vars)
        <details @if($loop->first) open @endif>
            <summary>{{ $group }}</summary>
            @foreach($vars as $key => $label)
                <button type="button" class="var-chip" data-insert-into="{{ $id }}" data-text="{{ $tok($key) }}" title="{{ $tok($key) }}">{{ $label }}</button>
            @endforeach
        </details>
    @endforeach
</div>

@push('scripts')
    <script>document.addEventListener('DOMContentLoaded', () => window.kInitClauseEditor(@json($id), @json($height ?? 380)));</script>
@endpush
