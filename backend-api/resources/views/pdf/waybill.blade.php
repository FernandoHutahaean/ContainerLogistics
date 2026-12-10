<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Surat Jalan {{ $trip?->no_surat_jalan_pjl ?: $order->number }}</title>
    <style>
        @page { size: A4 portrait; margin: 12mm 14mm; }
        * { box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #0b1f3a; margin: 0; line-height: 1.38; }
        table { width: 100%; border-collapse: collapse; }

        /* Kop Resmi PJL */
        .kop-table { border-bottom: 3px solid #0b3b8c; }
        .kop-table td { padding: 0 0 8px 0; vertical-align: middle; }
        .kop-accent-bar { height: 3px; background: #e11d2a; margin-top: 2px; margin-bottom: 10px; }
        .kop-logo { max-width: 175px; max-height: 54px; }
        .kop-fallback { display: inline-block; padding: 10px 14px; background: #eff6ff; border: 1.5px solid #0b3b8c; color: #0b3b8c; font-size: 18px; font-weight: bold; }
        .kop-subtitle { font-size: 8.5px; font-weight: bold; color: #e11d2a; letter-spacing: 0.8px; text-transform: uppercase; margin-bottom: 2px; }
        .kop-company { font-size: 17px; font-weight: bold; color: #0b3b8c; letter-spacing: -0.2px; margin: 0 0 2px 0; }
        .kop-service { font-size: 8.5px; color: #475569; margin: 0; }
        .kop-office { text-align: right; font-size: 8px; color: #334155; line-height: 1.5; }
        .kop-office strong { color: #0b3b8c; font-size: 8.5px; }

        /* Judul Surat Jalan */
        .doc-title { text-align: center; margin: 6px 0 12px 0; }
        .doc-title h1 { font-size: 17px; font-weight: bold; color: #0b3b8c; letter-spacing: 2px; text-decoration: underline; margin: 0 0 4px 0; }
        .doc-meta-strip { font-size: 8.8px; color: #475569; }
        .doc-meta-strip strong { color: #0b1f3a; }

        /* Info Grid (Kiri: Armada/Kepelabuhanan, Kanan: Tanggal + Dikirim Kepada) */
        .info-grid td { vertical-align: top; }
        .meta-table td { padding: 2.5px 4px 2.5px 0; vertical-align: top; font-size: 9.5px; }
        .meta-label { width: 112px; color: #475569; font-weight: bold; }
        .meta-colon { width: 8px; color: #475569; }
        .meta-value { color: #0b1f3a; font-weight: bold; border-bottom: 1px dotted #cbd5e1; }
        .date-box { text-align: right; font-size: 9.5px; font-weight: bold; color: #0b3b8c; margin: 0 0 8px 0; padding-bottom: 4px; border-bottom: 1px dotted #94a3b8; }
        .recipient-box { border: 1.2px solid #0b3b8c; border-radius: 4px; padding: 8px 10px; min-height: 76px; background: #f8fafc; }
        .recipient-label { font-size: 8.5px; font-weight: bold; color: #0b3b8c; letter-spacing: 0.7px; text-transform: uppercase; margin-bottom: 4px; }
        .recipient-name { font-size: 11px; font-weight: bold; color: #0b1f3a; margin-bottom: 3px; }
        .recipient-addr { font-size: 9px; color: #334155; line-height: 1.45; }

        /* Tabel Muatan (Presisi sesuai referensi Surat Jalan) */
        .cargo-table { margin-top: 12px; border: 1.2px solid #0b3b8c; }
        .cargo-table th { background: #eff6ff; color: #0b3b8c; border: 1px solid #64748b; padding: 6px 5px; font-size: 8.8px; font-weight: bold; text-align: center; text-transform: uppercase; }
        .cargo-table td { border: 1px solid #64748b; padding: 8px 7px; vertical-align: top; font-size: 9.5px; }
        .cargo-subhead th { background: #f8fafc; font-size: 8px; padding: 3px 4px; color: #334155; }
        .cargo-body-cell { height: 150px; }
        .container-no { font-size: 11.5px; font-weight: bold; color: #0b3b8c; letter-spacing: 0.4px; }
        .detail-sub { font-size: 8.3px; color: #475569; margin-top: 4px; line-height: 1.5; }
        .cargo-title { font-size: 10.5px; font-weight: bold; color: #0b1f3a; text-transform: uppercase; }
        .party-box { margin-top: 24px; padding: 5px 8px; border: 1px dashed #0b3b8c; background: #f8fafc; display: inline-block; font-size: 9.5px; font-weight: bold; color: #0b3b8c; }
        .qty-cell { text-align: center; font-size: 10.5px; font-weight: bold; color: #0b1f3a; }
        .party-badge { font-size: 10.5px; font-weight: bold; color: #e11d2a; text-align: center; margin-bottom: 14px; }
        .gate-times { margin-top: 18px; font-size: 9px; line-height: 2.1; color: #0b1f3a; }
        .gate-times strong { display: inline-block; width: 52px; color: #475569; }

        /* Catatan Operasional */
        .note-strip { margin-top: 8px; padding: 6px 8px; border: 1px solid #cbd5e1; background: #f8fafc; font-size: 8.2px; color: #475569; }
        .note-strip strong { color: #0b3b8c; }

        /* Kolom Tanda Tangan */
        .sig-table { margin-top: 20px; }
        .sig-table td { width: 33.33%; text-align: center; vertical-align: top; padding: 4px 8px; }
        .sig-role { font-size: 9.5px; font-weight: bold; color: #0b3b8c; margin-bottom: 58px; }
        .sig-line { display: inline-block; min-width: 148px; border-top: 1px dotted #334155; padding-top: 4px; font-size: 9px; font-weight: bold; color: #0b1f3a; }
        .sig-sub { display: block; font-size: 7.5px; color: #64748b; margin-top: 2px; }
    </style>
</head>
<body>
@php
    $item = $trip?->deliveryOrderItem ?: $order->items->first();
    $driverName = $trip?->driver?->user?->name ?: '.........................';
    $officerName = $trip?->creator?->name ?: auth()->user()?->name ?: 'Admin Operasional';
    $customer = $order->customer;
    $customerName = $customer?->nama_perusahaan ?: $customer?->name ?: '-';
    $shippingDate = $trip?->planned_start_at ?: $order->tanggal_muat ?: $order->order_date;
    $dateLabel = $shippingDate ? mb_strtoupper(\Illuminate\Support\Carbon::parse($shippingDate)->locale('id')->translatedFormat('l, d F Y')) : '-';
    $containerNumber = $trip?->container?->number ?: $order->nomor_kontainer ?: '-';
    $containerSize = $trip?->container?->size ?: $item?->container_size ?: $order->ukuran_kontainer ?: '40ft';
    $sizeDigits = preg_replace('/[^0-9]/', '', (string) $containerSize) ?: '40';
    $party = strtoupper((string) ($order->party_kontainer ?: (($item?->quantity ?: 1).'X'.$sizeDigits)));
    $plateNumber = $trip?->unit?->nomor_polisi ?: $trip?->unit?->license_plate ?: $order->unit?->nomor_polisi ?: '-';
    $pickupDepot = $order->lokasi_pickup_depo ?: $order->lokasi_depo_asal ?: $order->origin_name ?: '-';
    $returnDepot = $order->depo_kembali ?: $pickupDepot;
    $destinationCity = trim((string) ($order->kota_tujuan ?: $order->destination_name ?: '-'));
    $destinationAddr = trim((string) ($order->destination_address ?: $customer?->alamat_penagihan ?: $customer?->billing_address ?: '-'));
@endphp

<table class="kop-table">
    <tr>
        <td style="width: 30%;">
            @if (!empty($logoDataUri))
                <img class="kop-logo" src="{{ $logoDataUri }}" alt="Logo CV Putra Jaya Logistik">
            @elseif (!empty($logoPath))
                <img class="kop-logo" src="{{ $logoPath }}" alt="Logo CV Putra Jaya Logistik">
            @else
                <span class="kop-fallback">PJL</span>
            @endif
        </td>
        <td style="width: 38%;">
            <div class="kop-subtitle">Container Trucking &amp; Freight Logistics</div>
            <div class="kop-company">CV PUTRA JAYA LOGISTIK</div>
            <p class="kop-service">Angkutan Kontainer Pelabuhan &amp; Distribusi Nasional</p>
        </td>
        <td class="kop-office" style="width: 32%;">
            <strong>Head Office &amp; Pool Armada</strong><br>
            {{ config('company.address') ?: 'Tanjung Priok, Jakarta Utara - Indonesia' }}<br>
            Telp: {{ config('company.phone') ?: '(021) 435-9047' }}<br>
            @if (config('company.email')){{ config('company.email') }}@endif
        </td>
    </tr>
</table>
<div class="kop-accent-bar"></div>

<div class="doc-title">
    <h1>SURAT JALAN</h1>
    <div class="doc-meta-strip">
        No. Surat Jalan: <strong>{{ $trip?->no_surat_jalan_pjl ?: 'DRAF-SJ' }}</strong>
        &nbsp;&nbsp;|&nbsp;&nbsp;
        Ref. DO: <strong>{{ $order->nomor_do ?: $order->number }}</strong>
        @if ($order->no_do_perusahaan)
            &nbsp;&nbsp;|&nbsp;&nbsp;
            DO Pengirim: <strong>{{ $order->no_do_perusahaan }}</strong>
        @endif
    </div>
</div>

<table class="info-grid">
    <tr>
        <td style="width: 53%; padding-right: 14px;">
            <table class="meta-table">
                <tr>
                    <td class="meta-label">Gudang / Depo Asal</td>
                    <td class="meta-colon">:</td>
                    <td class="meta-value">{{ $pickupDepot }}</td>
                </tr>
                <tr>
                    <td class="meta-label">Depo Pengembalian</td>
                    <td class="meta-colon">:</td>
                    <td class="meta-value">{{ $returnDepot }}</td>
                </tr>
                <tr>
                    <td class="meta-label">Nama Kapal</td>
                    <td class="meta-colon">:</td>
                    <td class="meta-value">{{ $order->nama_kapal ?: '-' }}</td>
                </tr>
                <tr>
                    <td class="meta-label">Tgl. Tiba Kapal</td>
                    <td class="meta-colon">:</td>
                    <td class="meta-value">{{ $order->tgl_tiba?->format('d-m-Y') ?: '-' }}</td>
                </tr>
                <tr>
                    <td class="meta-label">No. Polisi Armada</td>
                    <td class="meta-colon">:</td>
                    <td class="meta-value">{{ $plateNumber }}</td>
                </tr>
                <tr>
                    <td class="meta-label">No. B/L</td>
                    <td class="meta-colon">:</td>
                    <td class="meta-value">{{ $order->no_bl ?: '-' }}</td>
                </tr>
                <tr>
                    <td class="meta-label">No. AJU / NPE</td>
                    <td class="meta-colon">:</td>
                    <td class="meta-value">{{ $order->no_aju ?: $order->nomor_npe ?: '-' }}</td>
                </tr>
            </table>
        </td>
        <td style="width: 47%;">
            <p class="date-box">Tg. Priok, {{ $dateLabel }}</p>
            <div class="recipient-box">
                <div class="recipient-label">DIKIRIM KEPADA (TUJUAN PENGIRIMAN)</div>
                <div class="recipient-name">{{ $customerName }}</div>
                <div class="recipient-addr">
                    {{ $destinationAddr }}<br>
                    <strong>di {{ $destinationCity }}</strong>
                </div>
            </div>
        </td>
    </tr>
</table>

<table class="cargo-table">
    <thead>
        <tr>
            <th rowspan="2" style="width: 26%;">No. Kontainer / BL / AJU</th>
            <th rowspan="2" style="width: 32%;">Jenis Barang</th>
            <th colspan="2" style="width: 20%;">Quantity Barang</th>
            <th rowspan="2" style="width: 22%;">Keterangan</th>
        </tr>
        <tr class="cargo-subhead">
            <th style="width: 10%;">Packages</th>
            <th style="width: 10%;">Metric Ton</th>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td class="cargo-body-cell">
                <div class="container-no">{{ $containerNumber }}</div>
                <div class="detail-sub">
                    <strong>No. Segel:</strong> {{ $order->nomor_segel ?: '-' }}<br>
                    <strong>Ukuran:</strong> {{ strtoupper((string) $containerSize) }}<br>
                    <strong>B/L:</strong> {{ $order->no_bl ?: '-' }}<br>
                    <strong>AJU / NPE:</strong> {{ $order->no_aju ?: $order->nomor_npe ?: '-' }}
                </div>
            </td>
            <td class="cargo-body-cell">
                <div class="cargo-title">{{ $item?->cargo_type ?: 'MUATAN KONTAINER' }}</div>
                @if ($order->catatan_muatan ?: $order->notes)
                    <div class="detail-sub">Catatan: {{ $order->catatan_muatan ?: $order->notes }}</div>
                @endif
                <div class="party-box">Party: {{ $party }}</div>
            </td>
            <td class="cargo-body-cell qty-cell">
                {{ $order->qty_packages !== null ? number_format((int) $order->qty_packages, 0, ',', '.') : '-' }}
            </td>
            <td class="cargo-body-cell qty-cell">
                {{ $order->qty_metric_ton !== null ? number_format((float) $order->qty_metric_ton, 2, ',', '.') : '-' }}
            </td>
            <td class="cargo-body-cell">
                <div class="party-badge">{{ $party }}</div>
                <div class="gate-times">
                    <div><strong>Tgl/Jam M:</strong> ____ / ____:____</div>
                    <div><strong>Tgl/Jam K:</strong> ____ / ____:____</div>
                </div>
            </td>
        </tr>
    </tbody>
</table>

<div class="note-strip">
    <strong>Perhatian:</strong> Harap periksa keutuhan segel dan nomor kontainer sebelum pembongkaran. Kontainer kosong wajib dikembalikan ke <strong>{{ $returnDepot }}</strong> sesuai prosedur 6-Checkpoint PJL.
</div>

<table class="sig-table">
    <tr>
        <td>
            <div class="sig-role">Penerima,</div>
            <span class="sig-line">( ......................... )</span>
            <span class="sig-sub">Nama Terang &amp; Stempel Gudang</span>
        </td>
        <td>
            <div class="sig-role">Pengemudi,</div>
            <span class="sig-line">( {{ $driverName }} )</span>
            <span class="sig-sub">Armada {{ $plateNumber }}</span>
        </td>
        <td>
            <div class="sig-role">Petugas,</div>
            <span class="sig-line">( {{ $officerName }} )</span>
            <span class="sig-sub">CV Putra Jaya Logistik</span>
        </td>
    </tr>
</table>
</body>
</html>
