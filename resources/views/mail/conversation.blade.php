<!DOCTYPE html>
<html lang="en">
<body style="margin:0;background:#eaf1ec;font-family:Inter,Segoe UI,Arial,sans-serif;color:#0e1a15;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="padding:24px 12px;">
        <tr><td align="center">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border-radius:16px;overflow:hidden;">
                <tr><td style="background:#0b3b2f;color:#ffffff;padding:18px 24px;font-size:18px;font-weight:600;">{{ $agency->name }}</td></tr>
                <tr><td style="padding:24px;font-size:15px;line-height:1.6;">{!! nl2br(e($body)) !!}
                    @if ($signature !== '')<p style="margin:18px 0 0;color:#46524c;">{!! nl2br(e($signature)) !!}</p>@endif
                    @if ($links)
                        <p style="margin:18px 0 6px;font-weight:600;">Files</p>
                        @foreach ($links as $link)<a href="{{ $link['url'] }}" style="color:#127a5e;">{{ $link['name'] ?? 'Open file' }}</a><br>@endforeach
                    @endif
                </td></tr>
                <tr><td style="padding:16px 24px;border-top:1px solid #eaf0ec;font-size:12px;color:#79847e;">
                    {{ $agency->name }}@if ($agency->support_phone), {{ $agency->support_phone }}@endif @if ($agency->website)<br>{{ $agency->website }}@endif
                </td></tr>
            </table>
        </td></tr>
    </table>
</body>
</html>
