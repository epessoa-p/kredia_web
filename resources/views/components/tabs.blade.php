{{--
    Pestañas estándar (mismo diseño en todo el sistema, color del módulo).

    Uso con contenido en la misma página (Bootstrap):
      <x-tabs id="clienteTabs" :tabs="['datos' => 'Datos', 'prestamos' => ['label' => 'Préstamos', 'icon' => 'cash-coin', 'badge' => 3]]" active="datos" />
      <div class="tab-content">
          <div class="tab-pane fade show active" id="clienteTabs-datos">…</div>
          <div class="tab-pane fade" id="clienteTabs-prestamos">…</div>
      </div>

    Uso como enlaces (cada pestaña es otra URL): pasar 'href' en cada pestaña.
      <x-tabs :tabs="['hoy' => ['label' => 'Hoy', 'href' => route(...)], …]" :active="$tab" />
--}}
@props([
    'id' => 'tabs',
    'tabs' => [],
    'active' => null,
])

@php
    $active ??= array_key_first($tabs);
@endphp

<ul {{ $attributes->merge(['class' => 'nav k-tabs']) }} id="{{ $id }}" role="tablist">
    @foreach($tabs as $key => $tab)
        @php
            $tab = is_array($tab) ? $tab : ['label' => $tab];
            $isActive = (string) $key === (string) $active;
        @endphp
        <li class="nav-item" role="presentation">
            @if(!empty($tab['href']))
                <a class="nav-link {{ $isActive ? 'active' : '' }}" href="{{ $tab['href'] }}" @if($isActive) aria-current="page" @endif>
            @else
                <button class="nav-link {{ $isActive ? 'active' : '' }}" id="{{ $id }}-{{ $key }}-tab" type="button" role="tab"
                        data-bs-toggle="tab" data-bs-target="#{{ $id }}-{{ $key }}" aria-controls="{{ $id }}-{{ $key }}"
                        aria-selected="{{ $isActive ? 'true' : 'false' }}">
            @endif
                @if(!empty($tab['icon']))<i class="bi bi-{{ $tab['icon'] }}" aria-hidden="true"></i>@endif
                <span>{{ $tab['label'] }}</span>
                @if(isset($tab['badge']) && $tab['badge'] !== null && $tab['badge'] !== '')<span class="k-tab-badge">{{ $tab['badge'] }}</span>@endif
            @if(!empty($tab['href']))
                </a>
            @else
                </button>
            @endif
        </li>
    @endforeach
</ul>
