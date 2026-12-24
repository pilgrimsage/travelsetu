<!DOCTYPE html>
<html lang="en">
<body style="margin:0;background:#eaf1ec;font-family:Inter,Segoe UI,Arial,sans-serif;color:#0e1a15;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="padding:24px 12px;">
        <tr><td align="center">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:16px;overflow:hidden;">
                <tr><td style="background:#0b3b2f;color:#ffffff;padding:18px 24px;font-size:18px;font-weight:600;">TravelSetu</td></tr>
                <tr><td style="padding:24px;font-size:15px;line-height:1.6;">
                    <p style="margin:0 0 14px;">{{ $inviter }} invited you to work with {{ $agencyName }} as {{ $roleName }}.</p>
                    <p style="margin:0 0 20px;"><a href="{{ $link }}" style="display:inline-block;background:#0b3b2f;color:#ffffff;text-decoration:none;font-weight:600;padding:12px 20px;border-radius:12px;">Join the team</a></p>
                    <p style="margin:0;font-size:13px;color:#79847e;">The link works for 7 days and only once. If you don't know {{ $inviter }}, you can ignore this email.</p>
                </td></tr>
            </table>
        </td></tr>
    </table>
</body>
</html>
