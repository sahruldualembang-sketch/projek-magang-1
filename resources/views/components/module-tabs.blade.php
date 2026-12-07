@props(['tabs' => []])

@php
    $visibleTabs = array_values(array_filter($tabs, fn ($t) => is_array($t) && ! empty($t['label']) && ! empty($t['url'])));
@endphp

@if(count($visibleTabs) > 1)
    <nav class="module-tabs no-print" aria-label="Navigasi sub-modul">
        @foreach($visibleTabs as $tab)
            <a class="module-tab {{ !empty($tab['active']) ? 'active' : '' }}" href="{{ $tab['url'] }}">
                <span>{{ $tab['label'] }}</span>
                @if(isset($tab['badge']) && $tab['badge'] > 0)
                    <span class="module-tab-badge">{{ $tab['badge'] }}</span>
                @endif
            </a>
        @endforeach
    </nav>
@endif
