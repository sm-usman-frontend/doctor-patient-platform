@echo off
setlocal
title Doctor-Patient Platform - Local Start
cd /d "%~dp0"

echo ============================================
echo  Doctor-Patient Platform localhost par start
echo ============================================
echo.

rem --- Zaroori software check ---
where php >nul 2>nul
if errorlevel 1 goto :nophp
where composer >nul 2>nul
if errorlevel 1 goto :nocomposer
where node >nul 2>nul
if errorlevel 1 goto :nonode
where npm >nul 2>nul
if errorlevel 1 goto :nonode

rem --- Backend pehli dafa setup ---
if not exist "backend\vendor" (
    echo [1/5] Backend packages install ho rahe hain, pehli dafa waqt lagega...
    pushd backend
    call composer install
    if errorlevel 1 goto :fail
    popd
) else (
    echo [1/5] Backend packages pehle se lage hain.
)

if not exist "backend\.env" (
    echo [2/5] Backend setting ban rahi hai...
    copy /y "backend\.env.example" "backend\.env" >nul
    powershell -NoProfile -Command "$p='backend\.env'; $c=Get-Content $p -Raw; $c=$c -replace 'DB_CONNECTION=.*','DB_CONNECTION=sqlite'; $c=$c -replace '(?m)^DB_DATABASE=.*','#DB_DATABASE='; $c=$c -replace 'QUEUE_CONNECTION=.*','QUEUE_CONNECTION=sync'; $c=$c -replace 'ADMIN_NAME=.*','ADMIN_NAME=Usman'; $c=$c -replace 'ADMIN_EMAIL=.*','ADMIN_EMAIL=admin@test.com'; Set-Content $p $c -NoNewline"
    echo.
    echo Admin login ke liye apna test password likho ^(kam se kam 8 harf^).
    echo Ye sirf tumhare computer par rahega, kahin nahi jayega.
    set /p ADMINPASS=Admin password:
    powershell -NoProfile -Command "$p='backend\.env'; $q=[string][char]34; $esc=$env:ADMINPASS.Replace('\','\\').Replace($q,'\'+$q).Replace('$','\$'); $lines=@(Get-Content $p); $found=$false; for($i=0;$i -lt $lines.Count;$i++){ if($lines[$i] -match '^ADMIN_PASSWORD='){ $lines[$i]='ADMIN_PASSWORD='+$q+$esc+$q; $found=$true } }; if(-not $found){ $lines+='ADMIN_PASSWORD='+$q+$esc+$q }; Set-Content $p $lines -Encoding ascii"
    pushd backend
    call php artisan key:generate
    popd
) else (
    echo [2/5] Backend setting pehle se bani hai.
)

if not exist "backend\database\database.sqlite" (
    echo [3/5] Database ban raha hai aur seed data dal raha hai...
    type nul > "backend\database\database.sqlite"
    pushd backend
    call php artisan migrate:fresh --seed --force
    if errorlevel 1 goto :fail
    popd
) else (
    echo [3/5] Database pehle se bana hai, update check ho raha hai...
    pushd backend
    call php artisan migrate --force
    popd
)

rem --- Admin account har dafa yakeeni banao ---
findstr /R "^ADMIN_PASSWORD=..*" "backend\.env" >nul
if errorlevel 1 (
    echo Admin login ke liye apna test password likho ^(kam se kam 8 harf^).
    set /p ADMINPASS=Admin password:
    powershell -NoProfile -Command "$p='backend\.env'; $q=[string][char]34; $esc=$env:ADMINPASS.Replace('\','\\').Replace($q,'\'+$q).Replace('$','\$'); $lines=@(Get-Content $p); $found=$false; for($i=0;$i -lt $lines.Count;$i++){ if($lines[$i] -match '^ADMIN_PASSWORD='){ $lines[$i]='ADMIN_PASSWORD='+$q+$esc+$q; $found=$true } }; if(-not $found){ $lines+='ADMIN_PASSWORD='+$q+$esc+$q }; Set-Content $p $lines -Encoding ascii"
)
pushd backend
call php artisan config:clear
call php artisan db:seed --class=SuperAdminSeeder --force
popd

rem --- Email setting mehfooz rakho ---
rem setup-email.bat se SMTP laga ho to start-local usay kabhi nahi badalta.
findstr /I /R "^MAIL_MAILER=.*smtp" "backend\.env" >nul
if not errorlevel 1 echo Email SMTP setting pehle se hai, wohi rakhi gayi hai.

rem --- Media link: image/video profile par dikhne ke liye ---
rem Windows par symlink fail ho jaye to bhi koi baat nahi, backend ka
rem fallback route /storage/... se file de deta hai.
pushd backend
call php artisan storage:link >nul 2>nul
popd

rem --- Frontend pehli dafa setup ---
if not exist "frontend\node_modules" (
    echo [4/5] Frontend packages install ho rahe hain, pehli dafa waqt lagega...
    pushd frontend
    call npm install
    if errorlevel 1 goto :fail
    popd
) else (
    echo [4/5] Frontend packages pehle se lage hain.
)
if not exist "frontend\.env" copy /y "frontend\.env.example" "frontend\.env" >nul

rem --- Dono server alag window mein start ---
echo [5/5] Backend aur frontend start ho rahe hain...
start "Backend - band mat karna" /d "%~dp0backend" cmd /k php artisan serve --host=127.0.0.1 --port=8000
start "Frontend - band mat karna" /d "%~dp0frontend" cmd /k npm run dev -- --host 127.0.0.1 --port 5173

echo Browser khulne ka intezar karo...
timeout /t 6 /nobreak >nul
start "" "http://localhost:5173"

echo.
echo ============================================
echo  Website:  http://localhost:5173
echo  Admin:    http://localhost:5173/admin/login
echo  Admin email: admin@test.com
echo  Password wahi jo pehli dafa tum ne likha tha.
echo.
echo  Band karne ke liye Backend aur Frontend wali
echo  dono kaali window band kar do.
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

:nonode
echo [ERROR] Node.js nahi mila. Pehle Node.js 20 ya zyada install karo: https://nodejs.org
goto :end

:fail
echo.
echo [ERROR] Kuch ghalat ho gaya. Upar wala error parho aur Muse ko batao.
popd 2>nul
goto :end

:end
echo.
pause
exit /b 1
