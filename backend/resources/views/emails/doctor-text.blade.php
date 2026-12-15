Doctor-Patient Platform
=======================

{{ $title }}

{{ $greeting }}

@foreach ($lines as $line)
{{ $line }}

@endforeach
@if (!empty($loginEmail))
{{ $locale === 'ur' ? 'لاگ ان ای میل' : 'Login email' }}: {{ $loginEmail }}

@endif
@if (!empty($loginUrl))
{{ $locale === 'ur' ? 'لاگ ان کریں' : 'Log in' }}: {{ $loginUrl }}

@endif
{{ $locale === 'ur' ? 'شکریہ،' : 'Thank you,' }}
Doctor-Patient Platform

{{ $locale === 'ur' ? 'یہ خودکار ای میل ہے، براہ کرم اس کا جواب نہ دیں۔' : 'This is an automated email, please do not reply.' }}
