<!DOCTYPE html>
<html lang="id" @if(!empty($isWord)) xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:w="urn:schemas-microsoft-com:office:word" @endif>
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 11px; color: #1e293b; line-height: 1.55; margin: 20px 26px; }
        .letterhead { border-bottom: 3px solid #0F2C59; padding-bottom: 10px; margin-bottom: 16px; }
        .company { font-size: 16px; font-weight: 800; color: #0F2C59; letter-spacing: 0.4px; margin: 0; }
        .sub { font-size: 9.5px; color: #475569; margin: 2px 0 0; }
        .doc-title { font-size: 13px; font-weight: 700; color: #0f172a; margin: 0 0 12px; padding: 6px 10px; background: #f1f5f9; border-left: 4px solid #0F2C59; }
        h1, h2, h3, h4 { color: #0F2C59; margin: 12px 0 6px; }
        p { margin: 5px 0; }
        ul, ol { margin: 6px 0; padding-left: 18px; }
        li { margin: 3px 0; }
        table { width: 100%; border-collapse: collapse; margin: 10px 0; font-size: 10px; }
        th, td { border: 1px solid #cbd5e1; padding: 5px 7px; text-align: left; }
        th { background: #0F2C59; color: #ffffff; font-weight: 700; }
        blockquote { border-left: 3px solid #0F2C59; margin: 8px 0; padding: 4px 10px; background: #f8fafc; color: #334155; }
        .footer { margin-top: 24px; padding-top: 8px; border-top: 1px solid #cbd5e1; font-size: 9px; color: #64748b; }
    </style>
</head>
<body>
    <div class="letterhead">
        <p class="company">PT. MORA MULTI BERKAH (M2B LOGISTICS)</p>
        <p class="sub">Freight Forwarding · Customs Brokerage (PPJK) · Export–Import Logistics · Medan, Sumatera Utara · https://m2b.co.id</p>
    </div>

    <div class="doc-title">{{ $title }}</div>

    <div class="content">
        {!! $htmlContent !!}
    </div>

    <div class="footer">
        Disusun melalui MORA AI Expert System oleh {{ $authorName }} · {{ $generatedAt }} · Dokumen draf internal — verifikasi final sebelum pengajuan resmi.
    </div>
</body>
</html>
