@extends('layouts.app')
@section('title', 'Ringkasan operasional')
@section('content')
<div class="workspace-page" data-workspace="operations">
@php
$role = auth()->user()->role;
$kpiIcons = [
    'Pelanggan' => 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2 M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8 M22 21v-2a4 4 0 0 0-3-3.87 M16 3.13a4 4 0 0 1 0 7.75',
    'Pesanan aktif' => 'M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2 M9 5a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2 M9 5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2 M9 12h6 M9 16h6',
    'Pesanan selesai' => 'M22 11.08V12a10 10 0 1 1-5.93-9.14 M22 4L12 14.01l-3-3',
    'Pesanan dibatalkan' => 'M18 6L6 18 M6 6l12 12',
    'Pengguna aktif' => 'M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2 M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8 M23 21v-2a4 4 0 0 0-3-3.87 M16 3.13a4 4 0 0 1 0 7.75',
    'CS aktif' => 'M3 18v-6a9 9 0 0 1 18 0v6 M21 19a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h3zM3 19a2 2 0 0 0 2 2h1a2 2 0 0 0 2-2v-3a2 2 0 0 0-2-2H3z',
    'Layanan aktif' => 'M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z M3.27 6.96L12 12.01l8.73-5.05 M12 22.08V12',
    'Belum ditugaskan' => 'M12 9v4 M12 17h.01 M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z',
];
$kpiFallback = 'M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z';
$maxLoad = max(1, (int) $workload->max(fn ($row) => $row['inquiries'] + $row['tickets'] + $row['handoffs']));
@endphp

<div class="page-head">
    <div>
        <span class="eyebrow">{{ $role === 'cs' ? 'Ruang kerja pribadi' : 'Pusat operasional' }}</span>
        <h1>{{ $role === 'admin' ? 'Administrasi layanan' : ($role === 'owner' ? 'Ringkasan operasional' : 'Pekerjaan saya') }}</h1>
        <p>Selamat datang, {{ auth()->user()->name }}. {{ $role === 'cs' ? 'Ringkasan pelanggan dan pekerjaan yang menjadi tanggung jawab Anda.' : 'Pantau kesiapan tim dan kelancaran layanan pelanggan.' }}</p>
    </div>
    <a class="btn btn-primary" href="{{ route('inbox') }}">Buka inbox WhatsApp →</a>
</div>

<div class="section-head">
    <div><span class="eyebrow">Snapshot layanan</span><h2>{{ $role === 'cs' ? 'Portofolio pekerjaan Anda' : 'Kondisi operasional saat ini' }}</h2></div>
    <span class="help">{{ now()->locale('id')->translatedFormat('d F Y') }}</span>
</div>

<div class="dashboard-metrics">
    @foreach($overview as $label => $value)
    <div class="card metric">
        <div class="metric-top">
            <span class="metric-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $kpiIcons[$label] ?? $kpiFallback }}"/></svg></span>
            <small>{{ $label }}</small>
        </div>
        <strong>{{ number_format($value, 0, ',', '.') }}</strong>
        <span class="help">Posisi saat ini · seluruh periode</span>
    </div>
    @endforeach
</div>

<div class="dash-grid">
    <section class="card card-pad dash-pipeline">
        <div class="section-head">
            <div><span class="eyebrow">Tahap kerja sama</span><h2>Pipeline peluang</h2></div>
            <span class="help">{{ $pipelineTotal }} peluang tercatat</span>
        </div>
        @if($pipelineTotal === 0)
        <div class="empty"><div class="empty-icon">◈</div><strong>Belum ada peluang</strong>Peluang yang tercatat akan muncul berdasarkan tahapnya di sini.</div>
        @else
        <div class="pipeline-bar" role="img" aria-label="Sebaran {{ $pipelineTotal }} peluang berdasarkan tahap">
            @foreach($pipeline as $stage)@if($stage['count'] > 0)<span class="pipeline-seg pipeline-seg--{{ $stage['stage'] }}" style="--w:{{ round(100 * $stage['count'] / $pipelineTotal, 2) }}%"></span>@endif @endforeach
        </div>
        <div class="pipeline-cols">
            @foreach($pipeline as $stage)
            <div class="pipeline-col pipeline-col--{{ $stage['stage'] }}">
                <span>{{ $stage['label'] }}</span>
                <strong>{{ $stage['count'] }}</strong>
                <small>Rp {{ number_format($stage['value'], 0, ',', '.') }}</small>
            </div>
            @endforeach
        </div>
        <div class="pipeline-total"><span>Total nilai pipeline</span><strong>Rp {{ number_format($pipelineValue, 0, ',', '.') }}</strong></div>
        @endif
    </section>

    <section class="card card-pad dash-activity">
        <div class="section-head">
            <div><span class="eyebrow">Terbaru</span><h2>Aktivitas permintaan</h2></div>
            @if(Route::has('inquiries.index'))<a href="{{ route('inquiries.index') }}">Lihat semua →</a>@endif
        </div>
        @forelse($activity as $row)
        <div class="list-row">
            <span class="act-dot" data-status="{{ $row->status }}" aria-hidden="true"></span>
            <div>
                <strong>{{ $row->submitted_name ?: 'Pengirim tidak diketahui' }}</strong>
                <small>{{ $row->service?->name ?? 'Konsultasi' }} · {{ $row->assignee?->name ?? 'Belum ditugaskan' }} · {{ $row->created_at?->diffForHumans() ?? '—' }}</small>
            </div>
            <span class="badge" data-status="{{ $row->status }}">{{ ucfirst(str_replace('_', ' ', $row->status ?: 'baru')) }}</span>
        </div>
        @empty
        <div class="empty"><div class="empty-icon">✉</div><strong>Belum ada aktivitas</strong>Permintaan pelanggan terbaru akan tampil di sini.</div>
        @endforelse
    </section>
</div>

<div class="grid grid-2" style="margin-bottom:24px">
    <section class="card card-pad"><span class="eyebrow">Perlu ditindaklanjuti</span><h2>Permintaan menunggu: {{ $pending }}</h2><p>Permintaan baru atau ditugaskan yang masih menunggu verifikasi identitas pelanggan.</p><a class="btn" href="{{ route('inbox') }}">Tinjau permintaan →</a></section>
    <section class="card card-pad">
    @if($role === 'admin')<span class="eyebrow">Pengaturan layanan</span><h2>Akun, katalog & informasi bot</h2><p>Kelola akses tim dan informasi layanan. Transfer kepemilikan pelanggan tetap dilakukan Pemilik.</p><div class="quick-links"><a class="btn" href="{{ route('admin.users.index') }}">Pengguna</a><a class="btn" href="{{ route('admin.services.index') }}">Layanan</a><a class="btn" href="{{ route('admin.faqs') }}">FAQ bot</a></div>
    @else<span class="eyebrow">Layanan purnajual</span><h2>Keluhan terbuka: {{ $tickets }}</h2><p>Keluhan baru dan dalam penanganan. Selesaikan dengan mencatat hasil penanganan pelanggan.</p><a class="btn" href="{{ route('tickets.index') }}">Tinjau keluhan →</a>@endif
    </section>
</div>

@if($role === 'owner')
<section class="card team-card">
    <div class="toolbar">
        <div><h2>Beban kerja CS aktif</h2><span class="help">Posisi saat ini; bukan statistik pesan belum dibaca.</span></div>
        <a class="btn" href="{{ route('reports.index') }}">Lihat laporan →</a>
    </div>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th scope="col">Petugas</th><th scope="col">Menunggu verifikasi</th><th scope="col">Keluhan terbuka</th><th scope="col">Serah-terima WA</th></tr></thead>
            <tbody>
            @forelse($workload as $row)
            @php $load = $row['inquiries'] + $row['tickets'] + $row['handoffs']; @endphp
            <tr>
                <td>
                    <div class="team-cell">
                        <span class="team-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($row['name'], 0, 1)) }}</span>
                        <div class="team-meta">
                            <strong>{{ $row['name'] }}</strong>
                            <span class="load-bar" role="img" aria-label="Beban {{ $load }} item"><i style="width: {{ round(100 * $load / $maxLoad) }}%"></i></span>
                        </div>
                    </div>
                </td>
                <td>{{ $row['inquiries'] }}</td>
                <td>{{ $row['tickets'] }}</td>
                <td>{{ $row['handoffs'] }}</td>
            </tr>
            @empty<tr><td colspan="4" class="empty">Belum ada CS aktif. Hubungi Administrator untuk menyiapkan akun tim.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>
@elseif($role === 'cs')
<section class="card card-pad"><span class="eyebrow">Panduan kerja</span><h2>Alur pelayanan</h2><dl class="workspace-summary"><div><dt>01 / Penerimaan</dt><dd>Tinjau permintaan<small>Kenali kebutuhan dan sumber pelanggan.</small></dd></div><div><dt>02 / Identitas</dt><dd>Verifikasi pelanggan<small>Pastikan identitas sebelum menautkan kontak.</small></dd></div><div><dt>03 / Kesepakatan</dt><dd>Konfirmasi pesanan<small>Catat harga dan persetujuan pelanggan.</small></dd></div></dl><p>Gunakan riwayat interaksi pelanggan untuk mencatat komunikasi dan langkah berikutnya.</p><div class="quick-links"><a class="btn" href="{{ route('contacts.index') }}">Pelanggan saya</a><a class="btn" href="{{ route('orders.index') }}">Kelola pesanan</a></div></section>
@endif
</div>
@endsection
