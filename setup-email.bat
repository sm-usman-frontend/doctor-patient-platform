@echo off
setlocal
title Doctor-Patient Platform - Gmail Email Setup
cd /d "%~dp0"

echo ============================================
echo  Gmail se asal email bhejne ki setting
echo ============================================
echo.
echo Is se password reset aur baaki emails asal Gmail par jayengi.
echo.
echo LAZMI BAAT: Gmail ka aam password NAHI lagana.
echo Sirf Gmail App Password lagana hai, jo 16 harf ka hota hai.
echo App Password sirf tumhare computer ki backend\.env file mein
echo save hoga. Ye GitHub par nahi jayega aur kisi ko mat bhejna.
echo.
echo App Password bananay ke steps:
echo  1. Google Account kholo: myaccount.google.com
echo  2. Security mein jao
echo  3. 2-Step Verification ON karo
echo  4. App passwords kholo
echo  5. Naya app password banao, naam Doctor-Patient Platform rakho
echo  6. Jo 16 harf ka password mile, woh yahan likho
echo.
echo Agar App passwords wala option na mile to pehle 2-Step
echo Verification ON karo, phir dobara dekho.
echo.

where php >nul 2>nul
if errorlevel 1 goto :nophp

if not exist "backend\vendor" goto :install
goto :envcheck

:install
where composer >nul 2>nul
if errorlevel 1 goto :nocomposer
echo Backend packages install ho rahe hain...
pushd backend
call composer install
if errorlevel 1 goto :failpop
popd

:envcheck
if exist "backend\.env" goto :ask
echo Backend setting ban rahi hai...
copy /y "backend\.env.example" "backend\.env" >nul
powershell -NoProfile -Command "$p='backend\.env'; $c=Get-Content $p -Raw; $c=$c -replace 'DB_CONNECTION=.*','DB_CONNECTION=sqlite'; $c=$c -replace '(?m)^DB_DATABASE=.*','#DB_DATABASE='; $c=$c -replace 'QUEUE_CONNECTION=.*','QUEUE_CONNECTION=sync'; Set-Content $p $c -NoNewline"
if errorlevel 1 goto :fail
pushd backend
call php artisan key:generate
if errorlevel 1 goto :failpop
popd

:ask
set /p MAILSETUP_EMAIL=Apna Gmail address likho:
set /p MAILSETUP_APPPASS=Gmail App Password likho, spaces hon to bhi chalega:

powershell -NoProfile -Command "$email=$env:MAILSETUP_EMAIL.Trim().ToLower(); if ($email -notmatch '^[^@\s]+@[^@\s]+\.[^@\s]+$') { exit 2 }; $pass=($env:MAILSETUP_APPPASS -replace '\s',''); if ($pass.Length -ne 16) { exit 3 }"
if errorlevel 3 goto :badpass
if errorlevel 2 goto :bademail
if errorlevel 1 goto :fail

echo Email setting backend\.env mein save ho rahi hai...
powershell -NoProfile -Command "$p='backend\.env'; $q=[string][char]34; $email=$env:MAILSETUP_EMAIL.Trim().ToLower(); $pass=($env:MAILSETUP_APPPASS -replace '\s',''); $esc={ param($v) $q + ([string]$v).Replace('\','\\').Replace($q,'\'+$q).Replace('$','\$') + $q }; $vals=@{MAIL_MAILER='smtp';MAIL_SCHEME='smtp';MAIL_HOST='smtp.gmail.com';MAIL_PORT='587';MAIL_USERNAME=$email;MAIL_PASSWORD=<redacted>;MAIL_ENCRYPTION='tls';MAIL_FROM_ADDRESS=$email;MAIL_FROM_NAME='Doctor-Patient Platform'}; $keys=@('MAIL_MAILER','MAIL_SCHEME','MAIL_URL','MAIL_HOST','MAIL_PORT','MAIL_USERNAME','MAIL_PASSWORD','MAIL_ENCRYPTION','MAIL_FROM_ADDRESS','MAIL_FROM_NAME'); $kept=@(); foreach($line in @(Get-Content $p)){ $skip=$false; foreach($k in $keys){ if($line -match ('^\s*'+$k+'\s*=')){ $skip=$true } }; if(-not $skip){ $kept+=$line } }; $lines=$kept; foreach($k in $keys){ if($k -eq 'MAIL_URL'){ $lines+='MAIL_URL=null' } else { $lines+=$k+'='+(& $esc $vals[$k]) } }; Set-Content $p $lines -Encoding ascii"
if errorlevel 1 goto :fail

pushd backend
call php artisan config:clear
if errorlevel 1 goto :failpop
call php -r "require 'vendor/autoload.php'; $app=require 'bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); $mailer=config('mail.default'); $transport=config('mail.mailers.'.$mailer.'.transport'); echo 'Mailer: '.$mailer.PHP_EOL; echo 'Transport: '.($transport ?: '(khaali)').PHP_EOL; if ($mailer !== 'smtp' || empty($transport)) { fwrite(STDERR, 'MAIL_CONFIG_FAIL: mailer ya transport sahi nahi hai.'.PHP_EOL); exit(3); }"
if errorlevel 1 goto :mailconfigfail
echo Test email bhej raha hun, thora intezar karo...
call php -r "require 'vendor/autoload.php'; $app=require 'bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); try { Illuminate\Support\Facades\Mail::to(config('mail.from.address'))->send(new App\Mail\TestEmailMail()); echo 'TEST_EMAIL_OK'.PHP_EOL; } catch (Throwable $e) { fwrite(STDERR, 'TEST_EMAIL_FAIL: '.$e->getMessage().PHP_EOL); $m=$e->getMessage(); exit((str_contains($m,'Unsupported mail transport') || str_contains($m,'is not defined')) ? 3 : 1); }"
if errorlevel 3 goto :mailconfigfail
if errorlevel 1 goto :mailfail
popd

echo.
echo ============================================
echo  Test email bhej di hai, Gmail check karo.
echo  Inbox mein na mile to Spam ya Junk folder bhi dekho.
echo.
echo  Ab Backend aur Frontend wali kaali window band karke
echo  start-local.bat dobara chalao, phir password reset
echo  karke dekho, email registered Gmail par aayegi.
echo ============================================
echo.
pause
exit /b 0

:nophp
echo [ERROR] PHP nahi mila. Pehle PHP 8.2 ya zyada install karo: https://windows.php.net/download
goto :end

:nocomposer
echo [ERROR] Composer nahi mila. Pehle Composer install karo: https://getcomposer.org/download
goto :end

:bademail
echo [ERROR] Gmail address sahi nahi likha. File dobara chalao aur pura address likho.
goto :end

:badpass
echo [ERROR] App Password 16 harf ka hona chahiye.
echo Gmail ka aam password mat lagao. Upar walay steps se naya
echo App Password banao, phir ye file dobara chalao.
goto :end

:mailfail
popd
echo.
echo [ERROR] Test email nahi gayi. Upar TEST_EMAIL_FAIL wali wajah parho.
echo Aam wajah ye hoti hain:
echo  - App Password ghalat hai ya aam Gmail password laga diya hai
echo  - 2-Step Verification ON nahi hai
echo  - Internet band hai ya Gmail ne login roka hai
echo Sahi App Password bana kar ye file dobara chalao.
goto :end

:mailconfigfail
popd
echo.
echo [ERROR] Email setting mein masla hai, mailer ya transport sahi nahi parha gaya.
echo Ye App Password ka masla NAHI hai, naya App Password mat banao.
echo Ye file dobara chalao. Phir bhi yehi error aaye to upar wali
echo MAIL_CONFIG_FAIL ya TEST_EMAIL_FAIL wali line Muse ko batao.
goto :end

:failpop
popd
goto :fail

:fail
echo.
echo [ERROR] Kuch ghalat ho gaya. Upar wala error parho aur Muse ko batao.
goto :end

:end
echo.
pause
exit /b 1
