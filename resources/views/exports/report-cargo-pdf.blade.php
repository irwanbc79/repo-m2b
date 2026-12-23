<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Barang &amp; Kemasan - Portal M2B</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1e293b; }
        h1 { font-size: 16px; margin: 0 0 4px 0; color: #0f172a; }
        h2 { font-size: 12px; margin: 16px 0 6px 0; color: #0f766e; border-bottom: 1px solid #cbd5e1; padding-bottom: 3px; }
        .meta { font-size: 9px; color: #64748b; margin-bottom: 12px; }
        .kpi-table { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        .kpi-table td { border: 1px solid #cbd5e1; padding: 8px; background: #f8fafc; width: 25%; }
        .kpi-label { font-size: 8px; text-transform: uppercase; color: #64748b; }
        .kpi-val { font-size: 14px; font-weight: bold; color: #0f172a; margin-top: 2px; }
        table.data { width: 100%; border-collapse: collapse; margin-top: 4px; }
        table.data th { background: #0f172a; color: #fff; text-align: left; padding: 5px 6px; font-size: 9px; }
        table.data td { border-bottom: 1px solid #e2e8f0; padding: 5px 6px; font-size: 9px; }
        .right { text-align: right; }
        .center { text-align: center; }
    </style>
</head>
<body>
    <h1>Laporan Barang &amp; Kemasan — PT. Mora Multi Berkah (M2B)</h1>
    <div class="meta">Periode: {{ $startDate }} s/d {{ $endDate }} | Dicetak: {{ $generatedAt }}</div>

    @php $s = $cargoSummary ?? []; @endphp
    <table class="kpi-table">
        <tr>
            <td>
                <div class="kpi-label">Total Koli / Kemasan</div>
                <div class="kpi-val">{{ number_format($s['total_pieces'] ?? 0) }}</div>
                <div>{{ number_format($s['total_shipments'] ?? 0) }} shipment</div>
            </td>
            <td>
                <div class="kpi-label">Total Berat</div>
                <div class="kpi-val">{{ number_format($s['total_weight_kg'] ?? 0, 1) }} Kg</div>
                <div>{{ number_format($s['total_weight_ton'] ?? 0, 2) }} Ton</div>
            </td>
            <td>
                <div class="kpi-label">Total Volume</div>
                <div class="kpi-val">{{ number_format($s['total_volume_cbm'] ?? 0, 2) }} CBM</div>
                <div>Densitas: {{ number_format($s['cargo_density'] ?? 0, 1) }} Kg/CBM</div>
            </td>
            <td>
                <div class="kpi-label">Komoditas &amp; Jalur</div>
                <div class="kpi-val">{{ number_format($s['unique_commodities'] ?? 0) }} Jenis / {{ number_format($s['unique_hs_codes'] ?? 0) }} HS</div>
                <div>Merah: {{ $s['red_count'] ?? 0 }} ({{ $s['red_rate'] ?? 0 }}%) | Hijau: {{ $s['green_count'] ?? 0 }}</div>
            </td>
        </tr>
    </table>

    <h2>Analisa Komoditas &amp; HS Code</h2>
    <table class="data">
        <thead>
            <tr>
                <th>Komoditas</th>
                <th>HS Code</th>
                <th class="center">Shipment</th>
                <th class="right">Koli</th>
                <th class="right">Berat (Kg)</th>
                <th class="right">CBM</th>
                <th class="center">Merah / Hijau</th>
                <th class="right">Revenue</th>
                <th class="right">Profit</th>
            </tr>
        </thead>
        <tbody>
            @forelse($commodityBreakdown ?? [] as $c)
                <tr>
                    <td>{{ $c['commodity'] }}</td>
                    <td>{{ $c['hs_display'] }}</td>
                    <td class="center">{{ number_format($c['shipment_count']) }}</td>
                    <td class="right">{{ number_format($c['pieces']) }}</td>
                    <td class="right">{{ number_format($c['weight'], 1) }}</td>
                    <td class="right">{{ number_format($c['volume'], 2) }}</td>
                    <td class="center">{{ $c['red_count'] }} / {{ $c['green_count'] }} ({{ $c['red_rate'] }}%)</td>
                    <td class="right">Rp {{ number_format($c['revenue'], 0, ',', '.') }}</td>
                    <td class="right">Rp {{ number_format($c['profit'], 0, ',', '.') }}</td>
                </tr>
            @empty
                <tr><td colspan="9" class="center">Tidak ada data.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>Distribusi Jenis Kemasan</h2>
    <table class="data">
        <thead>
            <tr>
                <th>Jenis Kemasan</th>
                <th class="center">Shipment</th>
                <th class="right">Porsi</th>
                <th class="right">Total Koli</th>
                <th class="right">Total Berat (Kg)</th>
                <th class="right">Total CBM</th>
                <th class="right">Rata-rata Kg/Koli</th>
            </tr>
        </thead>
        <tbody>
            @forelse($packageBreakdown ?? [] as $p)
                <tr>
                    <td>{{ $p['package_type'] }}</td>
                    <td class="center">{{ number_format($p['shipment_count']) }}</td>
                    <td class="right">{{ $p['share_pct'] }}%</td>
                    <td class="right">{{ number_format($p['pieces']) }}</td>
                    <td class="right">{{ number_format($p['weight'], 1) }}</td>
                    <td class="right">{{ number_format($p['volume'], 2) }}</td>
                    <td class="right">{{ number_format($p['avg_weight_per_piece'], 1) }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="center">Tidak ada data.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
