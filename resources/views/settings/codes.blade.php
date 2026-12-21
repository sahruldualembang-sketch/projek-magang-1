@extends('layouts.app')
@section('title', 'Pengaturan Format Kode')
@section('heading', 'Pengaturan Sistem')

@section('content')
    <div class="page-intro">
        <div>
            <h1>Pengaturan Format Kode Otomatis</h1>
            <p>Ubah awalan (prefix) kode dan nomor otomatis untuk setiap modul. Perubahan berlaku untuk data baru berikutnya tanpa mengubah kode data lama.</p>
        </div>
    </div>

    <x-module-tabs :tabs="[
        ['label' => 'Jam Kerja & Libur', 'url' => route('settings.attendance'), 'active' => false],
        ['label' => 'Ukuran Upload File', 'url' => route('settings.upload'), 'active' => false],
        ['label' => 'Format Kode', 'url' => route('settings.codes'), 'active' => true],
        ['label' => 'Identitas & Struk', 'url' => route('settings.documents'), 'active' => false],
    ]" />

    @php
        $grouped = collect($catalog)->groupBy('group', true);
        $year = now()->format('Y');
        $todayCompact = now()->format('Ymd');
    @endphp

    <section class="panel attendance-settings-panel">
        <form method="POST" action="{{ route('settings.codes.update') }}">
            @csrf
            @method('PUT')

            @php
                $romanMonths = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI', 7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII'];
                $romanNow = $romanMonths[(int) now()->format('n')] ?? 'XII';
                $monthNum = now()->format('m');
            @endphp

            @foreach($grouped as $groupName => $items)
                <div style="{{ !$loop->first ? 'margin-top: 24px; padding-top: 18px; border-top: 1px solid var(--line);' : '' }}">
                    <h2 style="margin: 0 0 12px; font-size: 15px; color: var(--navy);">{{ $groupName }}</h2>
                    <div class="settings-grid">
                        @foreach($items as $slug => $meta)
                            @php
                                $key = $meta['key'];
                                $val = old($key, $prefixes[$key] ?? $meta['default']);
                                $sampleSuffix = str_replace(['YYYYMMDD', 'YYYY'], [$todayCompact, $year], $meta['suffix']);
                                $isCustomFormat = in_array($meta['key'], ['code_prefix_invoices', 'code_prefix_receipts'], true);
                            @endphp
                            <label class="field" x-data="{ val: @js((string) $val) }">
                                <span>{{ $meta['label'] }}</span>
                                <input type="text"
                                       name="{{ $key }}"
                                       value="{{ $val }}"
                                       x-model="val"
                                       @if($isCustomFormat)
                                           @input="val = ($event.target.value || '').toUpperCase().replace(/[^A-Z0-9\/\-.\{\}_]/g, '')"
                                           maxlength="60"
                                           pattern="[A-Za-z0-9\/\-.\{\}_]{1,60}"
                                       @else
                                           @input="val = ($event.target.value || '').toUpperCase().replace(/[^A-Z0-9]/g, '')"
                                           maxlength="12"
                                           pattern="[A-Za-z0-9]{1,12}"
                                       @endif
                                       required
                                       data-default="{{ $meta['default'] }}"
                                       class="code-prefix-input">
                                <small>
                                    @if($isCustomFormat)
                                        Pratinjau: <strong x-text="(val || '{{ $meta['default'] }}').includes('/') || (val || '').includes('{NO}') ? (val || '{{ $meta['default'] }}').replaceAll('{NO}','001').replaceAll('{ROMAWI}','{{ $romanNow }}').replaceAll('{BULAN}','{{ $monthNum }}').replaceAll('{TAHUN}','{{ $year }}') : ((val || '{{ $meta['default'] }}') + '{{ $sampleSuffix }}')"></strong>
                                        (bawaan: <code>{{ $meta['default'] }}</code>)
                                    @else
                                        Pratinjau: <strong x-text="(val || '{{ $meta['default'] }}') + '{{ $sampleSuffix }}'"></strong>
                                        (bawaan: <code>{{ $meta['default'] }}</code>)
                                    @endif
                                </small>
                                @error($key)<small class="field-error">{{ $message }}</small>@enderror
                            </label>
                        @endforeach
                    </div>
                </div>
            @endforeach

            <div class="settings-policy-note" style="margin-top: 18px;">
                Awalan kode hanya boleh menggunakan huruf kapital dan angka (1–12 karakter) tanpa spasi atau tanda hubung.
                Nomor urut tetap dihitung otomatis per tahun/tanggal sesuai format masing-masing modul.
            </div>

            <div class="filter-actions" style="margin-top: 18px;">
                <button class="btn primary" type="submit">Simpan Pengaturan Kode</button>
                <button class="btn secondary" type="button" onclick="document.querySelectorAll('.code-prefix-input').forEach(el => { el.value = el.dataset.default; el.dispatchEvent(new Event('input')); })">Kembalikan Bawaan</button>
            </div>
        </form>
    </section>
@endsection
