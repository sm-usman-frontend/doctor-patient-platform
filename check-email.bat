@echo off
setlocal
title Doctor-Patient Platform - Email Setting Check
cd /d "%~dp0"

echo ============================================
echo  Email setting check
echo ============================================
echo.

where php >nul 2>nul
if errorlevel 1 goto :nophp
if not exist "backend\vendor" goto :novendor
if not exist "backend\.env" goto :noenv

pushd backend
call php artisan config:clear >nul
call php -r "require 'vendor/autoload.php'; $app=require 'bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); $mailer=config('mail.default'); $cfg=config('mail.mailers.'.$mailer, []); echo 'Mailer (tareeqa): '.$mailer.PHP_EOL; echo 'Transport: '.($cfg['transport'] ?? '(khaali)').PHP_EOL; if (empty($cfg['transport'])) { echo '[KHABAR] Transport khaali hai. Ye App Password ka masla nahi, setting ka masla hai. setup-email.bat dobara chalao.'.PHP_EOL; } echo 'Host: '.($cfg['host'] ?? '-').PHP_EOL; echo 'Port: '.($cfg['port'] ?? '-').PHP_EOL; echo 'Bhejne wali email: '.config('mail.from.address').PHP_EOL; echo 'Bhejne walay ka naam: Doctor-Patient Platform'.PHP_EOL; echo 'Username: '.($cfg['username'] ?? '-').PHP_EOL; echo 'Password set hai: '.(!empty($cfg['password']) ? 'HAAN (password yahan nahi dikhaya jata)' : 'NAHI').PHP_EOL; if ($mailer === 'log') { echo PHP_EOL; echo '[KHABAR] Email setting LOG par hai. Email Gmail par NAHI jayegi,'.PHP_EOL; echo 'sirf backend\storage\logs\laravel.log mein jayegi.'.PHP_EOL; echo 'Pehle setup-email.bat chalao, phir ye file dobara chalao.'.PHP_EOL; exit(2); }"
set CHECKRESULT=%errorlevel%
popd
if "%CHECKRESULT%"=="2" goto :end
if not "%CHECKRESULT%"=="0" goto :fail

echo.
set /p TESTTO=Test email kis address par bhejun? Pura email likho:
powershell -NoProfile -Command "if ($env:TESTTO.Trim() -notmatch '^[^@\s]+@[^@\s]+\.[^@\s]+$') { exit 1 }"
if errorlevel 1 goto :bademail

pushd backend
echo Test email bhej raha hun, thora intezar karo...
call php -r "require 'vendor/autoload.php'; $app=require 'bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); try { Illuminate\Support\Facades\Mail::to(trim(getenv('TESTTO')))->send(new App\Mail\TestEmailMail()); echo 'TEST_EMAIL_OK'.PHP_EOL; } catch (Throwable $e) { fwrite(STDERR, 'TEST_EMAIL_FAIL: '.$e->getMessage().PHP_EOL); $m=$e->getMessage(); exit((str_contains($m,'Unsupported mail transport') || str_contains($m,'is not defined')) ? 3 : 1); }"
if errorlevel 3 goto :mailconfigfail
if errorlevel 1 goto :mailfail
popd

echo.
echo ============================================
echo  Test email bhej di hai.
echo  Us email ka Inbox check karo. Na mile to
echo  Spam, Junk aur All Mail bhi dekho.
echo.
echo  Saaf baat: localhost se Gmail par bheji gayi
echo  email ke Inbox mein janay ki guarantee koi
echo  nahi de sakta. Asal professional delivery
echo  live domain par SPF, DKIM aur DMARC ke
echo  sath hoti hai.
echo ============================================
echo.
pause
exit /b 0

:nophp
echo [ERROR] PHP nahi mila. Pehle PHP 8.2 ya zyada install karo.
goto :end

:novendor
echo [ERROR] Backend packages nahi mile. Pehle start-local.bat chalao.
goto :end

:noenv
echo [ERROR] backend\.env nahi mili. Pehle start-local.bat chalao,
echo phir setup-email.bat chalao.
goto :end

:bademail
echo [ERROR] Email address sahi nahi likha. File dobara chalao.
goto :end

:mailfail
popd
echo.
echo [ERROR] Test email nahi gayi. Upar TEST_EMAIL_FAIL wali wajah parho.
echo Aam wajah: App Password ghalat, 2-Step Verification OFF,
echo ya internet band. setup-email.bat dobara chalao.
goto :end

:mailconfigfail
popd
echo.
echo [ERROR] Email setting mein masla hai, transport sahi nahi parha gaya.
echo Ye App Password ka masla NAHI hai. setup-email.bat dobara chalao.
echo Phir bhi yehi error aaye to TEST_EMAIL_FAIL wali line Muse ko batao.
goto :end

:fail
echo.
echo [ERROR] Kuch ghalat ho gaya. Upar wala error parho.
goto :end

:end
echo.
pause
exit /b 1
