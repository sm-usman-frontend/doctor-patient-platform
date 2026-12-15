<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $locale === 'ur' ? 'rtl' : 'ltr' }}">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ $title }}</title></head>
<body style="margin:0;padding:24px 12px;background:#eef7f7;font-family:Arial,Helvetica,sans-serif;color:#12324a;">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center">
  <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:14px;overflow:hidden;border:1px solid #d7e8e8;">
    <tr><td style="background:#0e9aa7;padding:22px 28px;color:#ffffff;">
      <div style="font-size:20px;font-weight:bold;">Doctor-Patient Platform</div>
      <div style="font-size:13px;opacity:.92;">{{ $locale === 'ur' ? 'ڈاکٹر اور مریض کو جوڑنے والا پلیٹ فارم' : 'Connecting patients with trusted doctors' }}</div>
    </td></tr>
    <tr><td style="padding:28px;line-height:1.65;font-size:15px;">
      <h1 style="margin:0 0 16px;font-size:21px;color:#0b7c86;">{{ $title }}</h1>
      <p style="margin:0 0 14px;">{{ $greeting }}</p>
      <p style="margin:0 0 14px;">{{ $intro }}</p>
      <p style="margin:22px 0;"><a href="{{ $resetUrl }}" style="display:inline-block;background:#0e9aa7;color:#ffffff;padding:12px 26px;border-radius:8px;text-decoration:none;font-weight:bold;">{{ $buttonText }}</a></p>
      <p style="margin:0 0 14px;">{{ $expiryText }}</p>
      <p style="margin:0 0 14px;">{{ $ignoreText }}</p>
      <p style="margin:0 0 14px;font-size:13px;color:#5b7183;">{{ $locale === 'ur' ? 'بٹن کام نہ کرے تو یہ لنک براؤزر میں کھولیں:' : 'If the button does not work, open this link in your browser:' }}<br><a href="{{ $resetUrl }}" dir="ltr" style="color:#0b7c86;word-break:break-all;">{{ $resetUrl }}</a></p>
      <p style="margin:20px 0 0;">{{ $locale === 'ur' ? 'شکریہ،' : 'Thank you,' }}<br><strong>Doctor-Patient Platform</strong></p>
    </td></tr>
    <tr><td style="background:#f4fafa;padding:16px 28px;font-size:12px;color:#5b7183;line-height:1.5;">
      {{ $locale === 'ur' ? 'یہ خودکار ای میل ہے، براہ کرم اس کا جواب نہ دیں۔ ہم آپ کا پاس ورڈ کبھی ای میل میں نہیں بھیجتے۔' : 'This is an automated email, please do not reply. We never send your password by email.' }}
    </td></tr>
  </table>
  </td></tr></table>
</body>
</html>
