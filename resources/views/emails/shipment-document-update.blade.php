@extends('emails.layouts.master')

@php
    $lang = $shipment->customer->preferred_language ?? 'id';
    $isReExportMail = method_exists($shipment, 'isReExportCase') && $shipment->isReExportCase() && $statusType === 'STATUS SHIPMENT BERUBAH';
@endphp

@section('title', __('email.document_update_title', [], $lang))

@section('content')
    <p style="margin:0 0 4px;">{{ __('email.greeting', [], $lang) }}</p>
    <p style="margin:0 0 20px; font-size:17px; font-weight:800; color:#0F2C59;">{{ $shipment->customer->company_name ?? 'Valued Customer' }}</p>

    <p style="margin:0 0 22px; color:#4B5563;">
        @if($isReExportMail)
            {{ $lang === 'en'
                ? 'Please be informed of the latest status update regarding the Re-Export process for your shipment:'
                : 'Berikut kami sampaikan pembaruan status penyelesaian prosedur Re-Ekspor untuk pengiriman Anda:' }}
        @else
            {{ __('email.shipment_status_intro', [], $lang) }}
        @endif
    </p>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#F8FAFC; border:1px solid #E5E9F0; border-radius:8px; margin-bottom:18px;">
        <tr>
            <td style="padding:14px 18px;">
                <div style="font-size:10px; font-weight:800; letter-spacing:1.5px; text-transform:uppercase; color:#9AA5B4;">
                    {{ __('email.awb_number', [], $lang) }}
                </div>
                <div style="font-family: 'Courier New', Courier, monospace; font-size:18px; font-weight:700; color:#0F2C59; letter-spacing:0.5px; margin-top:2px;">
                    {{ $shipment->awb_number }}
                </div>
            </td>
        </tr>
    </table>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:18px;">
        <tr>
            <td align="center" style="background-color:{{ $isReExportMail ? '#FFFBEB' : '#EFF6FF' }}; border:1px solid {{ $isReExportMail ? '#FDE68A' : '#0F2C5922' }}; border-radius:8px; padding:18px;">
                <div style="font-size:10px; font-weight:800; letter-spacing:1.5px; text-transform:uppercase; color:#9AA5B4; margin-bottom:6px;">
                    {{ $statusType }}
                </div>
                <div style="display:inline-block; background-color:{{ $isReExportMail ? '#B45309' : '#0F2C59' }}; color:#ffffff; font-size:14px; font-weight:800; letter-spacing:0.5px; padding:7px 20px; border-radius:20px;">
                    {{ strtoupper($newStatus) }}
                </div>
            </td>
        </tr>
    </table>

    @if($isReExportMail)
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#FFFBEB; border:1px solid #FDE68A; border-left:4px solid #D97706; border-radius:0 8px 8px 0; margin-bottom:18px;">
        <tr>
            <td style="padding:14px 16px; font-size:13px; color:#78350F; line-height:1.55;">
                <div style="font-size:11px; font-weight:800; text-transform:uppercase; letter-spacing:0.5px; color:#92400E; margin-bottom:4px;">
                    ↩️ {{ $lang === 'en' ? 'Re-Export Completion Notice' : 'Keterangan Penyelesaian Re-Ekspor' }}
                </div>
                @if($lang === 'en')
                    This import shipment <strong>did not receive customs release approval (SPPB) for free circulation in Indonesia</strong>. The cargo has been processed and completed under the <strong>Re-Export</strong> procedure (returned to the country of origin / outside the Indonesian customs territory).
                @else
                    Pengiriman impor ini <strong>tidak mendapatkan persetujuan pengeluaran (SPPB) untuk beredar bebas di wilayah Indonesia</strong>, melainkan telah diselesaikan melalui prosedur <strong>Re-Ekspor</strong> (barang dikembalikan ke negara asal / luar daerah pabean).
                @endif
            </td>
        </tr>
    </table>
    @endif

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:14px;">
        <tr>
            <td style="padding:10px 0; border-bottom:1px solid #E5E9F0; color:#6B7280; width:150px;">🚚 {{ __('email.route', [], $lang) }}</td>
            <td style="padding:10px 0; border-bottom:1px solid #E5E9F0; font-weight:700; color:#111827;">{{ $shipment->origin }} &rarr; {{ $shipment->destination }}</td>
        </tr>
        <tr>
            <td style="padding:10px 0; border-bottom:1px solid #E5E9F0; color:#6B7280;">📦 {{ __('email.service', [], $lang) }}</td>
            <td style="padding:10px 0; border-bottom:1px solid #E5E9F0; font-weight:700; color:#111827; text-transform:capitalize;">{{ $shipment->service_type }} - {{ $shipment->shipment_type }}</td>
        </tr>
        <tr>
            <td style="padding:10px 0; color:#6B7280;">🕐 {{ __('email.update_time', [], $lang) }}</td>
            <td style="padding:10px 0; font-weight:700; color:#111827;">{{ $updateTime }} WIB</td>
        </tr>
    </table>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:28px;">
        <tr>
            <td align="center">
                <a href="{{ route('customer.shipment.show', $shipment->id) }}"
                   style="display:inline-block; background-color:#0F2C59; color:#ffffff; font-size:14px; font-weight:700; letter-spacing:0.3px; padding:14px 36px; border-radius:8px;">
                    🔍 {{ __('email.track_shipment', [], $lang) }}
                </a>
            </td>
        </tr>
    </table>
@endsection
