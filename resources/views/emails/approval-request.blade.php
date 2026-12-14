<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Pengajuan {{ $moduleLabel }}</title>
</head>
@php
    // Inline the logo so the email does not depend on APP_URL.
    $logoPath = public_path('images/logo-wego.png');
    $logoSrc = is_file($logoPath)
        ? 'data:image/png;base64,'.base64_encode(file_get_contents($logoPath))
        : $logoUrl;
@endphp
<body style="margin:0;padding:0;background-color:#f1f5f9;font-family:Arial,Helvetica,sans-serif;">
<table width="100%" cellpadding="0" cellspacing="0" style="background-color:#f1f5f9;padding:32px 12px;">
<tr><td align="center">
    <table width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background-color:#ffffff;border-radius:12px;overflow:hidden;border:1px solid #e2e8f0;">

        {{-- Header biru --}}
        <tr>
            <td style="background-color:#2563eb;padding:24px 28px;">
                <img src="{{ $logoSrc }}" alt="WegoPresence" width="180" height="36" style="display:block;width:180px;height:36px;border:0;">
                <p style="margin:12px 0 0;color:#dbeafe;font-size:13px;">Sistem Kehadiran &amp; Presensi</p>
            </td>
        </tr>

        {{-- Isi --}}
        <tr>
            <td style="padding:28px;">
                <p style="margin:0 0 16px;font-size:15px;color:#0f172a;">Halo <strong>{{ $recipientName }}</strong>,</p>
                <p style="margin:0 0 20px;font-size:14px;line-height:22px;color:#334155;">
                    Ada pengajuan <strong>{{ $moduleLabel }}</strong> baru dari
                    <strong>{{ $requesterName }}</strong> yang menunggu persetujuan Anda.
                </p>

                <table width="100%" cellpadding="0" cellspacing="0" style="background-color:#eff6ff;border-left:4px solid #2563eb;border-radius:8px;margin-bottom:24px;">
                    <tr><td style="padding:16px 20px;font-size:14px;color:#1e293b;line-height:24px;">
                        <strong>Jenis</strong>&nbsp;: {{ $moduleLabel }}<br>
                        <strong>Pemohon</strong>&nbsp;: {{ $requesterName }}<br>
                        <strong>Periode</strong>&nbsp;: {{ $period }}<br>
                        <strong>Diajukan</strong>&nbsp;: {{ $submittedAt }}<br>
                        <strong>Keterangan</strong>&nbsp;: {{ $reason }}
                    </td></tr>
                </table>

                <table cellpadding="0" cellspacing="0" style="margin:0 auto 24px;">
                    <tr><td align="center" style="background-color:#2563eb;border-radius:8px;">
                        <a href="{{ $actionUrl }}" style="display:inline-block;padding:13px 32px;color:#ffffff;font-size:14px;font-weight:bold;text-decoration:none;">
                            Review Pengajuan
                        </a>
                    </td></tr>
                </table>

                <p style="margin:0;font-size:12px;line-height:20px;color:#64748b;">
                    Jika tombol tidak berfungsi, buka tautan ini:<br>
                    <a href="{{ $actionUrl }}" style="color:#2563eb;word-break:break-all;">{{ $actionUrl }}</a>
                </p>
            </td>
        </tr>

        {{-- Footer --}}
        <tr>
            <td style="background-color:#f8fafc;border-top:1px solid #e2e8f0;padding:18px 28px;text-align:center;">
                <p style="margin:0;font-size:12px;color:#94a3b8;">
                    Email otomatis dari WegoPresence. Jangan balas email ini.
                </p>
            </td>
        </tr>

    </table>
</td></tr>
</table>
</body>
</html>
