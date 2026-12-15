@echo off
setlocal
title Doctor-Patient Platform - Admin Password Reset
cd /d "%~dp0"

echo ============================================
echo  Super Admin password reset
echo ============================================
echo.

where php >nul 2>nul
if errorlevel 1 goto :nophp

if not exist "backend\vendor" (
    echo Backend packages install ho rahe hain...
    pushd backend
    call composer install
    if errorlevel 1 goto :fail
    popd
)

if not exist "backend\.env" (
    echo Backend setting ban rahi hai...
    copy /y "backend\.env.example" "backend\.env" >nul
    powershell -NoProfile -Command "$p='backend\.env'; $c=Get-Content $p -Raw; $c=$c -replace 'DB_CONNECTION=.*','DB_CONNECTION=sqlite'; $c=$c -replace '(?m)^DB_DATABASE=.*','#DB_DATABASE='; $c=$c -replace 'QUEUE_CONNECTION=.*','QUEUE_CONNECTION=sync'; Set-Content $p $c -NoNewline"
    pushd backend
    call php artisan key:generate
    popd
)

if not exist "backend\database\database.sqlite" (
    echo Database ban raha hai...
    type nul > "backend\database\database.sqlite"
    pushd backend
    call php artisan migrate:fresh --seed --force
    if errorlevel 1 goto :fail
    popd
) else (
    pushd backend
    call php artisan migrate --force
    popd
)

echo Admin ka naya password likho ^(kam se kam 8 harf^).
echo Ye sirf tumhare computer par rahega, kahin nahi jayega.
set /p ADMINPASS=Naya admin password:
if "%ADMINPASS%"=="" goto :short
powershell -NoProfile -Command "if ($env:ADMINPASS.Length -lt 8) { exit 1 }"
if errorlevel 1 goto :short

powershell -NoProfile -Command "$p='backend\.env'; $q=[string][char]34; $esc=$env:ADMINPASS.Replace('\','\\').Replace($q,'\'+$q).Replace('$','\$'); $vals=@{ADMIN_NAME='Usman';ADMIN_EMAIL='admin@test.com'}; $lines=@(Get-Content $p); foreach($k in @('ADMIN_NAME','ADMIN_EMAIL','ADMIN_PASSWORD')){ $v=if($k -eq 'ADMIN_PASSWORD'){$q+$esc+$q}else{$vals[$k]}; $found=$false; for($i=0;$i -lt $lines.Count;$i++){ if($lines[$i] -match ('^'+$k+'=')){ $lines[$i]=$k+'='+$v; $found=$true } }; if(-not $found){ $lines+=$k+'='+$v } }; Set-Content $p $lines -Encoding ascii"
if errorlevel 1 goto :fail

pushd backend
call php artisan config:clear
call php artisan db:seed --class=SuperAdminSeeder --force
if errorlevel 1 goto :failpop
call php -r "require 'vendor/autoload.php'; $app=require 'bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); $u=App\Models\User::where('email','admin@test.com')->first(); $ok=$u && $u->role==='admin' && Illuminate\Support\Facades\Hash::check(config('auth.admin.password'), $u->password); echo $ok ? 'VERIFY_OK' : 'VERIFY_FAIL'; exit($ok ? 0 : 1);"
if errorlevel 1 goto :verifyfail
popd

echo.
echo ============================================
echo  Admin login tayyar hai: admin@test.com
echo  Password wahi jo tum ne abhi likha hai.
echo  Login: http://localhost:5173/admin/login
echo ============================================
echo.
pause
exit /b 0

:nophp
echo [ERROR] PHP nahi mila. Pehle PHP 8.2 ya zyada install karo: https://windows.php.net/download
goto :end

:short
echo [ERROR] Password kam se kam 8 harf ka rakho, phir file dobara chalao.
goto :end

:verifyfail
popd
echo [ERROR] Admin verify nahi hua. Upar wala error Muse ko batao.
goto :end

:failpop
popd
goto :fail

:fail
echo.
echo [ERROR] Kuch ghalat ho gaya. Upar wala error Muse ko batao.
goto :end

:end
echo.
pause
exit /b 1
