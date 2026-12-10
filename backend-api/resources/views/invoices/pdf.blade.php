<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Invoice {{ $snapshot['invoice_number'] }}</title>
    <style>
        @page { size: A4 portrait; margin: 14mm; }
        body { color: #0b1f3a; font-family: 'DejaVu Sans', sans-serif; font-size: 11px; margin: 0; }
        table { border-collapse: collapse; width: 100%; }
        .kop { border-bottom: 3px solid #0b3b8c; padding-bottom: 10px; }
        .kop-bar { height: 3px; background: #e11d2a; margin-top: 2px; margin-bottom: 18px; }
        .invoice-logo { max-width: 170px; max-height: 52px; }
        .logo-fallback { display: inline-block; padding: 10px 14px; border-radius: 6px; background: #eff6ff; color: #0b3b8c; font-weight: bold; }
        h1 { color: #0b3b8c; font-size: 20px; margin: 0 0 3px; }
        .muted { color: #52627a; font-size: 10px; }
        .meta-box { margin-bottom: 18px; }
        .meta-box td { vertical-align: top; }
        .items th, .items td { border-bottom: 1px solid #dce3ec; padding: 9px 8px; text-align: left; }
        .items th { background: #eff6ff; color: #0b3b8c; font-size: 10px; text-transform: uppercase; }
        .number { text-align: right; }
        .total td { font-size: 14px; font-weight: bold; color: #0b3b8c; border-top: 2px solid #0b3b8c; background: #f8fafc; }
    </style>
</head>
<body>
    <table class="kop">
        <tr>
            <td style="width: 34%;">
                @if (!empty($logoDataUri))
                    <img class="invoice-logo" src="{{ $logoDataUri }}" alt="Logo PJL">
                @elseif (!empty($logoPath))
                    <img class="invoice-logo" src="{{ $logoPath }}" alt="Logo PJL">
                @else
                    <span class="logo-fallback">PJL</span>
                @endif
            </td>
            <td style="width: 66%; text-align: right;">
                <h1>{{ $snapshot['company_name'] }}</h1>
                <div class="muted">{{ config('company.address') ?: 'Tanjung Priok, Jakarta Utara' }} &middot; Telp. {{ config('company.phone') ?: '-' }}</div>
            </td>
        </tr>
    </table>
    <div class="kop-bar"></div>

    <table class="meta-box">
        <tr>
            <td style="width: 55%;">
                <div class="muted" style="font-weight:bold;color:#0b3b8c;margin-bottom:4px;">TAGIHAN KEPADA</div>
                <strong>{{ $snapshot['customer']['name'] }}</strong><br>
                <span>{{ $snapshot['customer']['billing_address'] }}</span>
            </td>
            <td style="width: 45%; text-align: right;">
                <div style="font-size:15px;font-weight:bold;color:#0b3b8c;">INVOICE {{ $snapshot['invoice_number'] }}</div>
                <div class="muted">Delivery Order: {{ $snapshot['delivery_order_number'] }}</div>
                <div style="margin-top:6px;">Tanggal terbit: <strong>{{ $snapshot['issue_date'] }}</strong></div>
                <div>Jatuh tempo: <strong>{{ $snapshot['due_date'] }}</strong></div>
            </td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th>Deskripsi</th>
                <th class="number">Jumlah</th>
                <th class="number">Tarif</th>
                <th class="number">Total</th>
            </tr>
        </thead>
        <tbody>
            @foreach($snapshot['items'] as $item)
                <tr>
                    <td>{{ $item['description'] }}</td>
                    <td class="number">{{ number_format((float) $item['quantity'], 2, ',', '.') }}</td>
                    <td class="number">{{ $snapshot['currency'] }} {{ number_format((float) $item['unit_price'], 2, ',', '.') }}</td>
                    <td class="number">{{ $snapshot['currency'] }} {{ number_format((float) $item['line_total'], 2, ',', '.') }}</td>
                </tr>
            @endforeach
            <tr><td colspan="3">Subtotal</td><td class="number">{{ $snapshot['currency'] }} {{ number_format((float) $snapshot['subtotal'], 2, ',', '.') }}</td></tr>
            <tr><td colspan="3">Diskon</td><td class="number">{{ $snapshot['currency'] }} {{ number_format((float) $snapshot['discount_amount'], 2, ',', '.') }}</td></tr>
            <tr><td colspan="3">Pajak ({{ number_format($snapshot['tax_rate_bps'] / 100, 2, ',', '.') }}%)</td><td class="number">{{ $snapshot['currency'] }} {{ number_format((float) $snapshot['tax_amount'], 2, ',', '.') }}</td></tr>
            <tr class="total"><td colspan="3">Total Tagihan</td><td class="number">{{ $snapshot['currency'] }} {{ number_format((float) $snapshot['total'], 2, ',', '.') }}</td></tr>
        </tbody>
    </table>
</body>
</html>
