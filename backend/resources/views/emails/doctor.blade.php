<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $locale === 'ur' ? 'rtl' : 'ltr' }}">
<body style="font-family: Arial, sans-serif; color: #12324a; line-height: 1.6;">
  <h1 style="color: #0b7c86;">{{ $title }}</h1>
  <p>{{ $greeting }}</p>
  @foreach ($lines as $line)
    <p>{{ $line }}</p>
  @endforeach
  @if (!empty($loginEmail))
    <p><strong>{{ $locale === 'ur' ? 'لاگ ان ای میل' : 'Login email' }}:</strong> {{ $loginEmail }}</p>
  @endif
  @if (!empty($loginUrl))
    <p><a href="{{ $loginUrl }}" style="background:#0e9aa7;color:#fff;padding:10px 18px;border-radius:8px;text-decoration:none;">{{ $locale === 'ur' ? 'لاگ ان کریں' : 'Log in' }}</a></p>
  @endif
  <p>{{ $locale === 'ur' ? 'شکریہ،' : 'Thank you,' }}<br>Doctor-Patient Platform</p>
</body>
</html>
