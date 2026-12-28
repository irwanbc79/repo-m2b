<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Analitik CEISA &amp; Live Tracking — M2B</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1e293b; margin: 18px; }
        .header { background: #0F2C59; color: #fff; padding: 14px 18px; border-radius: 6px; margin-bottom: 14px; }
        .header h1 { margin: 0; font-size: 16px; }
        .header p { margin: 4px 0 0; font-size: 10px; color: #cbd5e1; }
        .kpi-grid { width: 100%; border-collapse: separate; border-spacing: 8px 0; margin: 0 -8px 14px; }
        .kpi-box { background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 6px; padding: 10px; width: 25%; }
        .kpi-label { font-size: 8px; text-transform: uppercase; color: #64748b; font-weight: bold; }
        .kpi-val { font-size: 16px; font-weight: bold; color: #0F2C59; margin-top: 3px; }
        .kpi-sub { font-size: 8.5px; color: #475569; margin-top: 2px; }
        h2 { font-size: 12px; color: #0F2C59; margin: 14px 0 6px; border-bottom: 1px solid #cbd5e1; padding-bottom: 4px; }
        table.data { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        table.data th { background: #f1f5f9; color: #334155; font-size: 8.5px; text-transform: uppercase; text-align: left; padding: 6px 8px; border: 1px solid #cbd5e1; }
        table.data td { padding: 5px 8px; border: 1px solid #e2e8f0; font-size: 9px; }
        .right { text-align: right; }
        .center { text-align: center; }
        .red { color: #be123c; font-weight: bold; }
        .green { color: #047857; font-weight: bold; }
        .amber { color: #b45309; font-weight: bold; }
        .footer { margin-top: 14px; font-size: 8px; color: #94a3b8; text-align: right; }
    </style>
</head>
<body>
    <div class="header">
        <h1>PT. MORA MULTI BERKAH (M2B) — Laporan Analitik CEISA 4.0 &amp; Live Tracking</h1>
        <p>Periode: {{ $startDate }} s/d {{ $endDate }} · Dicetak: {{ $generatedAt }} WIB</p>
    </div>

    <table class="kpi-grid">
        <tr>
            <td class="kpi-box">
                <div class="kpi-label">Terpantau CEISA 4.0</div>
                <div class="kpi-val">{{ $ceisaSummary['ceisa_total'] ?? 0 }}</div>
                <div class="kpi-sub">Reject/NPBL: {{ $ceisaSummary['reject_count'] ?? 0 }}</div>
            </td>
            <td class="kpi-box">
                <div class="kpi-label">Rasio Jalur</div>
                <div class="kpi-val">{{ $ceisaSummary['green_ratio'] ?? 0 }}% Hijau · {{ $ceisaSummary['red_ratio'] ?? 0 }}% Merah</div>
                <div class="kpi-sub">Hijau: {{ $ceisaSummary['green_count'] ?? 0 }} | Merah: {{ $ceisaSummary['red_count'] ?? 0 }}</div>
            </td>
            <td class="kpi-box">
                <div class="kpi-label">Avg Dwell Time (Daftar - SPPB)</div>
                <div class="kpi-val">{{ ($ceisaSummary['avg_dwell_all'] ?? null) !== null ? ($ceisaSummary['avg_dwell_all'] . ' hari') : '-' }}</div>
                <div class="kpi-sub">Hijau: {{ $ceisaSummary['avg_dwell_green'] ?? '-' }} hr | Merah: {{ $ceisaSummary['avg_dwell_red'] ?? '-' }} hr</div>
            </td>
            <td class="kpi-box">
                <div class="kpi-label">Radar Demurrage Aktif</div>
                <div class="kpi-val">{{ $ceisaSummary['demurrage_active_count'] ?? 0 }}</div>
                <div class="kpi-sub">Waspada/Kritis: {{ $ceisaSummary['demurrage_critical_count'] ?? 0 }} | Tracked: {{ $ceisaSummary['tracked_total'] ?? 0 }}</div>
            </td>
        </tr>
    </table>

    <h2>1. Radar Risiko Demurrage &amp; Detention (Live Aktif)</h2>
    <table class="data">
        <thead>
            <tr>
                <th>Shipment</th>
                <th>Customer</th>
                <th>Kontainer &amp; Pelayaran</th>
                <th>Pelabuhan / Tgl Bongkar</th>
                <th class="center">Free Time (7 Hr)</th>
                <th>Status CEISA</th>
            </tr>
        </thead>
        <tbody>
            @forelse($demurrageRadar as $r)
            <tr>
                <td>#{{ $r['awb_number'] }}</td>
                <td>{{ $r['customer_name'] }}</td>
                <td>{{ $r['container_no'] }} ({{ $r['equipment'] }}) · {{ $r['carrier_name'] }}</td>
                <td>{{ $r['pod_name'] }} · {{ $r['discharged_at'] }}</td>
                <td class="center {{ $r['severity'] === 'critical' ? 'red' : ($r['severity'] === 'warning' ? 'amber' : 'green') }}">
                    Hari ke-{{ $r['days_elapsed'] }}/{{ $r['free_time_days'] }} ({{ strtoupper($r['severity']) }})
                </td>
                <td>{{ $r['ceisa_status'] }} {{ $r['lane_status'] ? ('[' . strtoupper($r['lane_status']) . ']') : '' }}</td>
            </tr>
            @empty
            <tr><td colspan="6" class="center">Tidak ada kontainer aktif dalam status bongkar/waspada demurrage.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>2. Performa CEISA per Customer {{ !empty($ceisaSummary['include_financial']) ? '& Korelasi Margin' : '' }}</h2>
    <table class="data">
        <thead>
            <tr>
                <th>Customer</th>
                <th class="center">CEISA</th>
                <th class="center">Hijau</th>
                <th class="center">Merah</th>
                <th class="center">% Merah</th>
                <th class="center">Avg Dwell</th>
                @if(!empty($ceisaSummary['include_financial']))
                    <th class="right">Revenue</th>
                    <th class="right">Margin</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @forelse($customerCeisaRows as $cr)
            <tr>
                <td>{{ $cr['customer_name'] }}</td>
                <td class="center">{{ $cr['ceisa_count'] }}</td>
                <td class="center green">{{ $cr['green_count'] }}</td>
                <td class="center red">{{ $cr['red_count'] }}</td>
                <td class="center">{{ $cr['red_ratio'] }}%</td>
                <td class="center">{{ $cr['avg_dwell_days'] !== null ? ($cr['avg_dwell_days'] . ' hr') : '-' }}</td>
                @if(!empty($ceisaSummary['include_financial']))
                    <td class="right">Rp {{ number_format($cr['revenue'], 0, ',', '.') }}</td>
                    <td class="right">Rp {{ number_format($cr['margin'], 0, ',', '.') }} ({{ $cr['margin_pct'] }}%)</td>
                @endif
            </tr>
            @empty
            <tr><td colspan="{{ !empty($ceisaSummary['include_financial']) ? 8 : 6 }}" class="center">Belum ada data pada periode ini.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>3. Rapor Performa Pelayaran &amp; Maskapai (Carrier Scorecard)</h2>
    <table class="data">
        <thead>
            <tr>
                <th>Pelayaran / Maskapai</th>
                <th class="center">Moda</th>
                <th class="center">Shipment</th>
                <th class="center">Avg Transit (POL-POD)</th>
                <th class="center">Avg T/S Hold</th>
                <th class="center">On-Time Rate</th>
                <th class="center">Avg Delay vs ETA</th>
            </tr>
        </thead>
        <tbody>
            @forelse($carrierScorecard as $c)
            <tr>
                <td>{{ $c['carrier_name'] }}</td>
                <td class="center">{{ $c['mode'] }}</td>
                <td class="center">{{ $c['shipment_count'] }}</td>
                <td class="center">{{ $c['avg_transit_days'] !== null ? ($c['avg_transit_days'] . ' hr') : '-' }}</td>
                <td class="center">{{ $c['avg_ts_hold_days'] !== null ? ($c['avg_ts_hold_days'] . ' hr') : '-' }}</td>
                <td class="center">{{ $c['on_time_rate'] !== null ? ($c['on_time_rate'] . '%') : '-' }}</td>
                <td class="center">{{ $c['avg_delay_days'] !== null ? (($c['avg_delay_days'] > 0 ? '+' : '') . $c['avg_delay_days'] . ' hr') : '-' }}</td>
            </tr>
            @empty
            <tr><td colspan="7" class="center">Belum ada data tracking pada periode ini.</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer">Dokumen Internal PT. Mora Multi Berkah · Dihasilkan otomatis oleh Portal M2B</div>
</body>
</html>
